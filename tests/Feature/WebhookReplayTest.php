<?php

namespace Tests\Feature;

use App\Enums\DeliveryStatus;
use App\Enums\WebhookEventStatus;
use App\Jobs\DeliverWebhook;
use App\Models\Delivery;
use App\Models\Endpoint;
use App\Models\Source;
use App\Models\User;
use App\Models\WebhookEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class WebhookReplayTest extends TestCase
{
    use RefreshDatabase;

    public function test_replaying_an_event_resets_failed_deliveries_and_requeues_them(): void
    {
        Queue::fake();

        $source = Source::factory()->create();
        $endpoint = Endpoint::factory()->create(['event_types' => ['order.created']]);
        $event = WebhookEvent::factory()->create([
            'source_id' => $source->id,
            'event_type' => 'order.created',
            'status' => WebhookEventStatus::Failed,
        ]);
        $delivery = Delivery::factory()->failed()->create([
            'webhook_event_id' => $event->id,
            'endpoint_id' => $endpoint->id,
        ]);

        $response = $this->actingAs(User::factory()->create())
            ->post(route('events.replay', $event));

        $response->assertRedirect();

        $delivery->refresh();
        $event->refresh();

        $this->assertSame(DeliveryStatus::Pending, $delivery->status);
        $this->assertSame(0, $delivery->attempt_count);
        $this->assertSame(1, $delivery->replay_count);
        $this->assertSame(WebhookEventStatus::Processing, $event->status);
        $this->assertSame(1, $event->replay_count);
        $this->assertNotNull($event->last_replayed_at);

        Queue::assertPushed(DeliverWebhook::class, 1);
    }

    public function test_replaying_an_event_without_deliveries_creates_new_fan_out(): void
    {
        Queue::fake();

        $endpoint = Endpoint::factory()->create(['event_types' => null]);
        $event = WebhookEvent::factory()->create([
            'source_id' => null,
            'event_type' => 'order.created',
        ]);

        $this->assertDatabaseCount('deliveries', 0);

        $this->actingAs(User::factory()->create())
            ->post(route('events.replay', $event))
            ->assertRedirect();

        $this->assertDatabaseCount('deliveries', 1);
        $this->assertDatabaseHas('deliveries', [
            'webhook_event_id' => $event->id,
            'endpoint_id' => $endpoint->id,
            'status' => DeliveryStatus::Pending->value,
        ]);

        Queue::assertPushed(DeliverWebhook::class, 1);
    }
}
