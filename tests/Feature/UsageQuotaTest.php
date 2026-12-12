<?php

namespace Tests\Feature;

use App\Enums\OrganizationRole;
use App\Models\Delivery;
use App\Models\Endpoint;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Source;
use App\Models\User;
use App\Services\SignatureService;
use App\Services\UsageQuotaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class UsageQuotaTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_event_quota_blocks_further_ingest_with_429(): void
    {
        Queue::fake();

        [$user, $organization, $project] = $this->owner(['monthly_event_quota' => 1]);
        $source = Source::factory()->create(['project_id' => $project->id]);
        Endpoint::factory()->create(['project_id' => $project->id, 'event_types' => null]);

        $this->sendSigned($source, ['id' => 'evt_q1', 'type' => 'order.created'])->assertStatus(202);

        $this->sendSigned($source, ['id' => 'evt_q2', 'type' => 'order.created'])
            ->assertStatus(429)
            ->assertJson(['quota' => 'events']);

        $this->assertSame(1, Delivery::query()->count());
        $this->assertSame(1, app(UsageQuotaService::class)->organizationUsage($organization)['events_count']);
        $this->assertSame($organization->id, $user->organizations()->first()->id);
        $this->assertSame($project->id, $project->id);
    }

    public function test_the_delivery_quota_limits_fan_out(): void
    {
        Queue::fake();

        [, , $project] = $this->owner(['monthly_delivery_quota' => 1]);
        $source = Source::factory()->create(['project_id' => $project->id]);
        Endpoint::factory()->create(['project_id' => $project->id, 'event_types' => null]);
        Endpoint::factory()->create(['project_id' => $project->id, 'event_types' => null]);

        $this->sendSigned($source, ['id' => 'evt_fanout', 'type' => 'order.created'])
            ->assertStatus(202)
            ->assertJson(['deliveries_queued' => 1]);

        $this->assertSame(1, Delivery::query()->count());
    }

    public function test_usage_summary_reports_percentages_and_state(): void
    {
        [, $organization] = $this->owner([
            'monthly_event_quota' => 10,
            'max_members' => 2,
        ]);

        Source::factory()->create(['project_id' => $organization->projects()->first()->id]);

        $summary = app(UsageQuotaService::class)->summary($organization);

        $this->assertSame('ok', $summary['events']['state']);
        $this->assertSame(0, $summary['events']['used']);
        $this->assertSame(2, $summary['members']['quota']);
    }

    public function test_the_endpoint_limit_blocks_creation(): void
    {
        [$user, , $project] = $this->owner(['max_endpoints' => 1]);
        Endpoint::factory()->create(['project_id' => $project->id]);

        $response = $this->actingAs($user)->post(route('endpoints.store'), $this->endpointPayload());

        $response->assertSessionHasErrors('name');
        $this->assertSame(1, Endpoint::query()->count());
    }

    public function test_the_organization_page_shows_usage(): void
    {
        [$user] = $this->owner(['monthly_event_quota' => 100]);

        $this->actingAs($user)->get(route('organization.show'))
            ->assertOk()
            ->assertSee('Usage this month')
            ->assertSee('Save quotas');
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array{0: User, 1: Organization, 2: Project}
     */
    private function owner(array $attributes = []): array
    {
        $organization = Organization::factory()->create($attributes);
        $project = Project::factory()->create(['organization_id' => $organization->id]);

        $user = User::factory()->create();
        $organization->members()->attach($user->id, ['role' => OrganizationRole::Owner->value]);

        return [$user, $organization, $project];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function sendSigned(Source $source, array $payload): TestResponse
    {
        $body = (string) json_encode($payload);
        $signature = app(SignatureService::class)->sign($body, $source->secret);

        return $this->call('POST', route('webhooks.inbound', $source), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => $signature,
        ], $body);
    }

    /**
     * @return array<string, mixed>
     */
    private function endpointPayload(): array
    {
        return [
            'name' => 'Limited Receiver',
            'url' => 'https://receiver.test/limited',
            'max_attempts' => 5,
            'timeout_seconds' => 10,
            'queue_priority' => 'normal',
            'max_requests_per_second' => 10,
            'max_concurrent_requests' => 10,
            'circuit_failure_threshold' => 5,
            'circuit_cooldown_seconds' => 60,
            'ordering_key_path' => 'data.order_id',
            'is_active' => '1',
        ];
    }
}
