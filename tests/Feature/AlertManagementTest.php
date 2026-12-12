<?php

namespace Tests\Feature;

use App\Enums\DeliveryStatus;
use App\Enums\OrganizationRole;
use App\Models\AlertRule;
use App\Models\Delivery;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use App\Services\AlertService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AlertManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_breached_rule_dispatches_a_log_notification_and_respects_cooldown(): void
    {
        [$user, $organization, $project] = $this->owner();

        $organization->alertChannels()->create([
            'project_id' => null,
            'name' => 'Ops log',
            'type' => 'log',
            'config' => null,
            'is_active' => true,
        ]);

        $organization->alertRules()->create([
            'project_id' => null,
            'name' => 'High failure rate',
            'metric' => 'failure_rate',
            'comparison' => 'gte',
            'threshold' => 50,
            'window' => '24h',
            'severity' => 'critical',
            'cooldown_minutes' => 30,
            'is_active' => true,
        ]);

        Delivery::factory()->count(2)->create([
            'project_id' => $project->id,
            'status' => DeliveryStatus::Failed,
        ]);

        $alerts = app(AlertService::class);

        $this->assertSame(1, $alerts->evaluateAll());
        $this->assertDatabaseCount('alert_notifications', 1);
        $this->assertNotNull(AlertRule::query()->first()->last_triggered_at);
        $this->assertSame($organization->id, $user->organizations()->first()->id);

        $this->assertSame(0, $alerts->evaluateAll(), 'Cooldown should suppress a second alert.');
        $this->assertDatabaseCount('alert_notifications', 1);
    }

    public function test_a_webhook_channel_posts_the_alert_payload(): void
    {
        [, $organization, $project] = $this->owner();

        Http::fake(['https://alerts.test/*' => Http::response(['ok' => true], 200)]);

        $organization->alertChannels()->create([
            'project_id' => null,
            'name' => 'Ops webhook',
            'type' => 'webhook',
            'config' => ['url' => 'https://alerts.test/hook'],
            'is_active' => true,
        ]);

        $organization->alertRules()->create([
            'project_id' => null,
            'name' => 'Any failure',
            'metric' => 'failed_deliveries',
            'comparison' => 'gte',
            'threshold' => 1,
            'severity' => 'warning',
            'cooldown_minutes' => 30,
            'is_active' => true,
        ]);

        Delivery::factory()->create([
            'project_id' => $project->id,
            'status' => DeliveryStatus::Failed,
        ]);

        app(AlertService::class)->evaluateAll();

        Http::assertSent(fn ($request): bool => $request->url() === 'https://alerts.test/hook'
            && $request['severity'] === 'warning'
            && $request['title'] === 'Any failure');

        $this->assertDatabaseHas('alert_notifications', ['status' => 'sent']);
    }

    public function test_the_alerts_page_and_rbac_behave_correctly(): void
    {
        [$owner, $organization] = $this->owner();

        $this->actingAs($owner)->get(route('alerts.index'))
            ->assertOk()
            ->assertSee('Alert management');

        $this->actingAs($owner)->post(route('alerts.rules.store'), [
            'name' => 'Latency watch',
            'metric' => 'p95_latency_ms',
            'comparison' => 'gt',
            'threshold' => 2000,
            'severity' => 'warning',
            'cooldown_minutes' => 15,
        ])->assertRedirect(route('alerts.index'));

        $this->assertSame(1, $organization->alertRules()->count());

        [$viewer] = $this->owner(OrganizationRole::Viewer);

        $this->actingAs($viewer)->get(route('alerts.index'))->assertOk();
        $this->actingAs($viewer)->post(route('alerts.rules.store'), [
            'name' => 'Blocked',
            'metric' => 'failed_deliveries',
            'comparison' => 'gt',
            'threshold' => 1,
            'severity' => 'info',
            'cooldown_minutes' => 10,
        ])->assertForbidden();
    }

    /**
     * @return array{0: User, 1: Organization, 2: Project}
     */
    private function owner(OrganizationRole $role = OrganizationRole::Owner): array
    {
        $organization = Organization::factory()->create();
        $project = Project::factory()->create(['organization_id' => $organization->id]);

        $user = User::factory()->create();
        $organization->members()->attach($user->id, ['role' => $role->value]);

        return [$user, $organization, $project];
    }
}
