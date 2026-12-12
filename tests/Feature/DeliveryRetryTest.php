<?php

namespace Tests\Feature;

use App\Enums\DeliveryStatus;
use App\Jobs\DeliverWebhook;
use App\Models\Delivery;
use App\Models\Endpoint;
use App\Models\User;
use App\Models\WebhookEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class DeliveryRetryTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_failed_delivery_can_be_retried_from_the_dashboard(): void
    {
        Queue::fake();

        $endpoint = Endpoint::factory()->create();
        $event = WebhookEvent::factory()->create();
        $delivery = Delivery::factory()->failed()->create([
            'webhook_event_id' => $event->id,
            'endpoint_id' => $endpoint->id,
        ]);

        $this->actingAs(User::factory()->create())
            ->post(route('deliveries.retry', $delivery))
            ->assertRedirect();

        $delivery->refresh();

        $this->assertSame(DeliveryStatus::Pending, $delivery->status);
        $this->assertSame(0, $delivery->attempt_count);
        $this->assertSame(1, $delivery->replay_count);
        Queue::assertPushed(DeliverWebhook::class, 1);
    }

    public function test_an_in_flight_delivery_cannot_be_queued_twice(): void
    {
        Queue::fake();

        $delivery = Delivery::factory()->create([
            'status' => DeliveryStatus::Pending,
            'attempt_count' => 0,
        ]);

        $this->actingAs(User::factory()->create())
            ->post(route('deliveries.retry', $delivery))
            ->assertSessionHasErrors('delivery');

        $delivery->refresh();

        $this->assertSame(DeliveryStatus::Pending, $delivery->status);
        $this->assertSame(0, $delivery->replay_count);
        Queue::assertNothingPushed();
    }
}
