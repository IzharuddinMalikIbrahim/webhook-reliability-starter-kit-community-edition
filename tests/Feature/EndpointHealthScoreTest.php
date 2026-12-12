<?php

namespace Tests\Feature;

use App\Enums\CircuitState;
use App\Enums\DeadLetterErrorType;
use App\Enums\DeliveryStatus;
use App\Enums\OrganizationRole;
use App\Models\DeadLetterEntry;
use App\Models\Delivery;
use App\Models\DeliveryAttempt;
use App\Models\Endpoint;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Source;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Services\EndpointHealthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class EndpointHealthScoreTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_healthy_endpoint_scores_high(): void
    {
        [, $endpoint] = $this->endpoint();

        foreach (range(1, 5) as $index) {
            $delivery = Delivery::factory()->create([
                'project_id' => $endpoint->project_id,
                'endpoint_id' => $endpoint->id,
                'status' => DeliveryStatus::Succeeded,
                'attempt_count' => 1,
            ]);

            DeliveryAttempt::factory()->create([
                'project_id' => $endpoint->project_id,
                'delivery_id' => $delivery->id,
                'duration_ms' => 120,
                'successful' => true,
                'attempted_at' => now(),
            ]);
        }

        $health = app(EndpointHealthService::class)->score($endpoint);

        $this->assertSame(100, $health['score']);
        $this->assertSame('healthy', $health['grade']);
        $this->assertSame('success_rate', array_key_first($health['factors']));
    }

    public function test_failures_dead_letters_and_an_open_circuit_lower_the_score(): void
    {
        [, $endpoint] = $this->endpoint([
            'circuit_state' => CircuitState::Open,
            'consecutive_failures' => 6,
        ]);

        $event = WebhookEvent::factory()->create(['project_id' => $endpoint->project_id]);
        $source = Source::factory()->create(['project_id' => $endpoint->project_id]);

        foreach (range(1, 5) as $index) {
            $delivery = Delivery::factory()->create([
                'project_id' => $endpoint->project_id,
                'endpoint_id' => $endpoint->id,
                'status' => DeliveryStatus::Failed,
                'attempt_count' => 3,
            ]);

            DeliveryAttempt::factory()->create([
                'project_id' => $endpoint->project_id,
                'delivery_id' => $delivery->id,
                'duration_ms' => 4200,
                'successful' => false,
                'attempted_at' => now(),
            ]);

            if ($index <= 3) {
                DeadLetterEntry::query()->create([
                    'project_id' => $endpoint->project_id,
                    'uuid' => (string) Str::uuid(),
                    'delivery_id' => $delivery->id,
                    'webhook_event_id' => $event->id,
                    'source_id' => $source->id,
                    'endpoint_id' => $endpoint->id,
                    'event_type' => 'order.created',
                    'error_type' => DeadLetterErrorType::ServerError,
                    'payload' => ['id' => 'evt_dlq', 'type' => 'order.created'],
                    'headers' => ['content-type' => 'application/json'],
                    'attempt_count' => 3,
                    'failed_at' => now(),
                ]);
            }
        }

        $health = app(EndpointHealthService::class)->score($endpoint);

        $this->assertLessThan(75, $health['score']);
        $this->assertContains($health['grade'], ['degraded', 'critical']);
        $this->assertSame(3, $health['open_dead_letters']);
    }

    public function test_the_scoring_command_persists_scores_and_the_pages_render_them(): void
    {
        [$user, $endpoint] = $this->endpoint();

        $this->artisan('webhooks:score-endpoints')->assertSuccessful();

        $endpoint->refresh();

        $this->assertNotNull($endpoint->health_score);
        $this->assertNotNull($endpoint->health_grade);
        $this->assertNotNull($endpoint->health_scored_at);

        $this->actingAs($user)->get(route('endpoints.show', $endpoint))
            ->assertOk()
            ->assertSee('Endpoint health score');

        $this->actingAs($user)->get(route('endpoints.index'))
            ->assertOk()
            ->assertSee('Health');
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array{0: User, 1: Endpoint}
     */
    private function endpoint(array $attributes = []): array
    {
        $organization = Organization::factory()->create();
        $project = Project::factory()->create(['organization_id' => $organization->id]);

        $user = User::factory()->create();
        $organization->members()->attach($user->id, ['role' => OrganizationRole::Owner->value]);

        $endpoint = Endpoint::factory()->create(array_merge([
            'project_id' => $project->id,
        ], $attributes));

        return [$user, $endpoint];
    }
}
