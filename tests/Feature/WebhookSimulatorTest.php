<?php

namespace Tests\Feature;

use App\Models\Delivery;
use App\Models\Endpoint;
use App\Models\Source;
use App\Models\User;
use App\Models\WebhookEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class WebhookSimulatorTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_simulated_event_is_ingested_and_fanned_out(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $source = Source::factory()->create();
        $endpoint = Endpoint::factory()->create(['event_types' => null]);

        $response = $this->actingAs($user)->post(route('simulator.store'), [
            'source_id' => $source->id,
            'event_type' => 'payment.success',
            'payload' => json_encode([
                'event' => 'payment.success',
                'data' => [
                    'transaction_id' => 'TRX-1001',
                    'amount' => 150000,
                ],
            ]),
        ]);

        $event = WebhookEvent::query()->latest('id')->firstOrFail();

        $response->assertRedirect(route('events.show', $event));
        $response->assertSessionHas('status');

        $this->assertTrue($event->is_simulated);
        $this->assertSame('payment.success', $event->event_type);
        $this->assertSame('TRX-1001', $event->payload['data']['transaction_id']);
        $this->assertSame(1, $event->deliveries()->count());
        $this->assertSame($endpoint->id, Delivery::query()->firstOrFail()->endpoint_id);
        $this->assertDatabaseHas('webhook_events', [
            'id' => $event->id,
            'is_simulated' => true,
        ]);
    }

    public function test_reusing_an_idempotency_key_returns_the_original_event(): void
    {
        Queue::fake();

        $source = Source::factory()->create();
        Endpoint::factory()->create(['event_types' => null]);

        $payload = [
            'source_id' => $source->id,
            'event_type' => 'order.created',
            'idempotency_key' => 'evt_fixed_key',
            'payload' => json_encode(['event' => 'order.created', 'data' => ['order_id' => 'ord_1']]),
        ];

        $this->actingAs(User::factory()->create())->post(route('simulator.store'), $payload);
        $first = WebhookEvent::query()->firstOrFail();

        $response = $this->actingAs(User::factory()->create())->post(route('simulator.store'), $payload);

        $response->assertRedirect(route('events.show', $first));
        $response->assertSessionHas('status', fn (string $status): bool => str_contains($status, 'Duplicate'));
        $this->assertSame(1, WebhookEvent::query()->count());
        $this->assertSame(1, $first->fresh()->duplicate_attempts);
    }

    public function test_the_simulator_rejects_invalid_json_payloads(): void
    {
        $source = Source::factory()->create();

        $response = $this->actingAs(User::factory()->create())->post(route('simulator.store'), [
            'source_id' => $source->id,
            'event_type' => 'order.created',
            'payload' => '{not-json',
        ]);

        $response->assertSessionHasErrors('payload');
        $this->assertDatabaseCount('webhook_events', 0);
    }

    public function test_the_simulator_page_runs_the_example_payload(): void
    {
        $source = Source::factory()->create();

        $response = $this->actingAs(User::factory()->create())->get(route('simulator.index'));

        $response->assertOk();
        $response->assertSee('payment.success');
        $response->assertSee('TRX-1001');
        $response->assertSee('Send simulated event');
    }
}
