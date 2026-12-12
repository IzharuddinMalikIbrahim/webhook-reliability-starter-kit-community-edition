<?php

namespace Tests\Feature;

use App\Enums\CircuitState;
use App\Enums\DeliveryStatus;
use App\Models\Delivery;
use App\Models\Endpoint;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Services\WebhookDeliveryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class EndpointCircuitBreakerTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_circuit_opens_after_the_configured_number_of_failures(): void
    {
        Queue::fake();
        Http::fake(['*' => Http::response('down', 503)]);

        $endpoint = Endpoint::factory()->create([
            'circuit_failure_threshold' => 2,
            'circuit_cooldown_seconds' => 120,
        ]);

        $first = $this->makeDelivery($endpoint);
        $second = $this->makeDelivery($endpoint);

        app(WebhookDeliveryService::class)->attempt($first);

        $this->assertSame(1, $endpoint->refresh()->consecutive_failures);
        $this->assertSame(CircuitState::Closed, $endpoint->circuit_state);

        app(WebhookDeliveryService::class)->attempt($second);

        $endpoint->refresh();

        $this->assertSame(2, $endpoint->consecutive_failures);
        $this->assertSame(CircuitState::Open, $endpoint->circuit_state);
        $this->assertNotNull($endpoint->circuit_opened_at);
        $this->assertNotNull($endpoint->cooldown_until);
        $this->assertTrue($endpoint->isCoolingDown());
    }

    public function test_an_open_circuit_defers_new_deliveries_without_calling_the_endpoint(): void
    {
        Queue::fake();
        Http::fake();

        $endpoint = Endpoint::factory()->create([
            'circuit_state' => CircuitState::Open,
            'circuit_opened_at' => now()->subMinute(),
            'cooldown_until' => now()->addMinutes(2),
        ]);

        $delivery = $this->makeDelivery($endpoint);

        app(WebhookDeliveryService::class)->attempt($delivery);

        $delivery->refresh();

        $this->assertSame(DeliveryStatus::Pending, $delivery->status);
        $this->assertSame(0, $delivery->attempt_count);
        $this->assertSame(1, $delivery->deferral_count);
        $this->assertNotNull($delivery->next_attempt_at);
        Http::assertNothingSent();
    }

    public function test_a_half_open_probe_success_closes_the_circuit(): void
    {
        Queue::fake();
        Http::fake(['*' => Http::response(['ok' => true], 200)]);

        $endpoint = Endpoint::factory()->create([
            'circuit_state' => CircuitState::Open,
            'consecutive_failures' => 5,
            'cooldown_until' => now()->subMinute(),
        ]);

        $delivery = $this->makeDelivery($endpoint);

        app(WebhookDeliveryService::class)->attempt($delivery);

        $endpoint->refresh();

        $this->assertSame(CircuitState::Closed, $endpoint->circuit_state);
        $this->assertSame(0, $endpoint->consecutive_failures);
        $this->assertNull($endpoint->cooldown_until);
    }

    public function test_the_circuit_can_be_reset_from_the_endpoint_page(): void
    {
        $endpoint = Endpoint::factory()->create([
            'circuit_state' => CircuitState::Open,
            'consecutive_failures' => 9,
            'cooldown_until' => now()->addHour(),
        ]);

        $this->actingAs(User::factory()->create())
            ->post(route('endpoints.circuit.reset', $endpoint))
            ->assertRedirect();

        $endpoint->refresh();

        $this->assertSame(CircuitState::Closed, $endpoint->circuit_state);
        $this->assertSame(0, $endpoint->consecutive_failures);
        $this->assertNull($endpoint->circuit_opened_at);
        $this->assertNull($endpoint->cooldown_until);
    }

    private function makeDelivery(Endpoint $endpoint): Delivery
    {
        $event = WebhookEvent::factory()->create(['event_type' => 'order.created']);

        return Delivery::factory()->create([
            'webhook_event_id' => $event->id,
            'endpoint_id' => $endpoint->id,
            'status' => DeliveryStatus::Pending,
            'attempt_count' => 0,
            'max_attempts' => 1,
        ]);
    }
}
