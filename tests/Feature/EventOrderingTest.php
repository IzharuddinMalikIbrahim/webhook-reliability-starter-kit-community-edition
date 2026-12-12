<?php

namespace Tests\Feature;

use App\Enums\DeliveryStatus;
use App\Jobs\DeliverWebhook;
use App\Models\Delivery;
use App\Models\Endpoint;
use App\Models\Source;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Services\WebhookDeliveryService;
use App\Services\WebhookIngestService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class EventOrderingTest extends TestCase
{
    use RefreshDatabase;

    public function test_events_for_the_same_order_key_are_delivered_in_order(): void
    {
        Queue::fake();

        $source = Source::factory()->create();
        $endpoint = Endpoint::factory()->create([
            'event_types' => null,
            'ordering_enabled' => true,
            'ordering_key_path' => 'data.order_id',
        ]);

        $this->ingest($source, ['id' => 'evt_1', 'type' => 'order.created', 'data' => ['order_id' => 'ord_1']]);
        $this->ingest($source, ['id' => 'evt_2', 'type' => 'payment.succeeded', 'data' => ['order_id' => 'ord_1']]);

        $deliveries = Delivery::query()->orderBy('id')->get();

        $this->assertCount(2, $deliveries);
        $this->assertSame('ord_1', $deliveries[0]->order_key);
        $this->assertNull($deliveries[0]->waiting_on_delivery_id);
        $this->assertSame($deliveries[0]->id, $deliveries[1]->waiting_on_delivery_id);
        $this->assertNull($deliveries[1]->next_attempt_at);
        $this->assertTrue($deliveries[1]->isOrderBlocked());

        Queue::assertPushed(DeliverWebhook::class, 1);
    }

    public function test_a_successful_delivery_releases_the_next_event_in_the_chain(): void
    {
        Queue::fake();
        Http::fake(['*' => Http::response(['ok' => true], 200)]);

        $source = Source::factory()->create();
        $endpoint = Endpoint::factory()->create([
            'event_types' => null,
            'ordering_enabled' => true,
        ]);

        $this->ingest($source, ['id' => 'evt_1', 'type' => 'order.created', 'data' => ['order_id' => 'ord_1']]);
        $this->ingest($source, ['id' => 'evt_2', 'type' => 'order.paid', 'data' => ['order_id' => 'ord_1']]);

        $first = Delivery::query()->orderBy('id')->firstOrFail();
        $second = Delivery::query()->orderByDesc('id')->firstOrFail();

        app(WebhookDeliveryService::class)->attempt($first);

        $second->refresh();

        $this->assertNull($second->waiting_on_delivery_id);
        $this->assertNotNull($second->next_attempt_at);
        $this->assertFalse($second->isOrderBlocked());
        Queue::assertPushed(DeliverWebhook::class, 2);
    }

    public function test_deliveries_for_different_order_keys_are_not_blocked(): void
    {
        Queue::fake();

        $source = Source::factory()->create();
        Endpoint::factory()->create([
            'event_types' => null,
            'ordering_enabled' => true,
        ]);

        $this->ingest($source, ['id' => 'evt_1', 'type' => 'order.created', 'data' => ['order_id' => 'ord_1']]);
        $this->ingest($source, ['id' => 'evt_2', 'type' => 'order.created', 'data' => ['order_id' => 'ord_2']]);

        $deliveries = Delivery::query()->orderBy('id')->get();

        $this->assertNull($deliveries[1]->waiting_on_delivery_id);
        $this->assertFalse($deliveries[1]->isOrderBlocked());
        Queue::assertPushed(DeliverWebhook::class, 2);
    }

    public function test_a_blocked_delivery_can_be_force_released(): void
    {
        Queue::fake();

        $endpoint = Endpoint::factory()->create(['ordering_enabled' => true]);

        $first = Delivery::factory()->create([
            'webhook_event_id' => WebhookEvent::factory()->create(['event_type' => 'order.created'])->id,
            'endpoint_id' => $endpoint->id,
            'order_key' => 'ord_1',
            'status' => DeliveryStatus::Pending,
        ]);
        $second = Delivery::factory()->create([
            'webhook_event_id' => WebhookEvent::factory()->create(['event_type' => 'payment.succeeded'])->id,
            'endpoint_id' => $endpoint->id,
            'order_key' => 'ord_1',
            'waiting_on_delivery_id' => $first->id,
            'next_attempt_at' => null,
            'status' => DeliveryStatus::Pending,
        ]);

        $this->actingAs(User::factory()->create())
            ->post(route('deliveries.release', $second))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $second->refresh();

        $this->assertNull($second->waiting_on_delivery_id);
        $this->assertNotNull($second->next_attempt_at);
        Queue::assertPushed(DeliverWebhook::class, 1);
    }

    public function test_the_delivery_page_surfaces_ordering_state(): void
    {
        $endpoint = Endpoint::factory()->create(['ordering_enabled' => true]);

        $first = Delivery::factory()->create([
            'webhook_event_id' => WebhookEvent::factory()->create(['event_type' => 'order.created'])->id,
            'endpoint_id' => $endpoint->id,
            'order_key' => 'ord_1',
        ]);
        $second = Delivery::factory()->create([
            'webhook_event_id' => WebhookEvent::factory()->create(['event_type' => 'payment.succeeded'])->id,
            'endpoint_id' => $endpoint->id,
            'order_key' => 'ord_1',
            'waiting_on_delivery_id' => $first->id,
            'next_attempt_at' => null,
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('deliveries.show', $second))
            ->assertOk()
            ->assertSee('Held by event ordering')
            ->assertSee('ord_1');
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function ingest(Source $source, array $payload): void
    {
        app(WebhookIngestService::class)->ingest(
            $source,
            (string) json_encode($payload),
            ['content-type' => 'application/json'],
        );
    }
}
