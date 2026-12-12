<?php

namespace Tests\Feature;

use App\Enums\DeliveryStatus;
use App\Models\Delivery;
use App\Models\DeliveryAttempt;
use App\Models\Endpoint;
use App\Models\User;
use App\Models\WebhookEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HealthDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_health_dashboard_renders_delivery_and_latency_metrics(): void
    {
        $endpoint = Endpoint::factory()->create(['name' => 'Health Receiver']);

        $succeeded = Delivery::factory()->succeeded()->create([
            'webhook_event_id' => WebhookEvent::factory()->create(['event_type' => 'order.created'])->id,
            'endpoint_id' => $endpoint->id,
        ]);
        $failed = Delivery::factory()->failed()->create([
            'webhook_event_id' => WebhookEvent::factory()->create(['event_type' => 'payment.succeeded'])->id,
            'endpoint_id' => $endpoint->id,
        ]);
        Delivery::factory()->create([
            'webhook_event_id' => WebhookEvent::factory()->create(['event_type' => 'customer.created'])->id,
            'endpoint_id' => $endpoint->id,
            'status' => DeliveryStatus::Pending,
        ]);

        DeliveryAttempt::factory()->create([
            'delivery_id' => $succeeded->id,
            'duration_ms' => 100,
            'successful' => true,
        ]);
        DeliveryAttempt::factory()->failed()->create([
            'delivery_id' => $failed->id,
            'duration_ms' => 300,
            'successful' => false,
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('health.index'))
            ->assertOk()
            ->assertSee('Webhook health dashboard')
            ->assertSee('Delivery success rate')
            ->assertSee('Health Receiver')
            ->assertViewHas('metrics', function (array $metrics): bool {
                return $metrics['succeeded'] === 1
                    && $metrics['failed'] === 1
                    && $metrics['pending'] === 1
                    && $metrics['success_rate'] === 50.0
                    && $metrics['p95_latency_ms'] >= 290
                    && $metrics['total_attempts'] === 2;
            });
    }

    public function test_the_health_dashboard_supports_window_filters(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('health.index', ['window' => '7d']))
            ->assertOk()
            ->assertViewHas('window', '7d')
            ->assertSee('Last 7 days');
    }

    public function test_the_health_dashboard_handles_an_empty_database(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('health.index'))
            ->assertOk()
            ->assertSee('No endpoints configured');
    }
}
