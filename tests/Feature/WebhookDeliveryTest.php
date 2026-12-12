<?php

namespace Tests\Feature;

use App\Enums\DeliveryStatus;
use App\Enums\WebhookEventStatus;
use App\Jobs\DeliverWebhook;
use App\Models\Delivery;
use App\Models\Endpoint;
use App\Models\Source;
use App\Models\WebhookEvent;
use App\Services\WebhookDeliveryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class WebhookDeliveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_successful_attempt_signs_the_request_and_records_the_result(): void
    {
        Queue::fake();
        Http::fake(['*' => Http::response(['ok' => true], 200)]);

        [$event, $delivery] = $this->makeDelivery();

        app(WebhookDeliveryService::class)->attempt($delivery);

        $delivery->refresh();
        $event->refresh();

        $this->assertSame(DeliveryStatus::Succeeded, $delivery->status);
        $this->assertSame(1, $delivery->attempt_count);
        $this->assertSame(200, $delivery->response_status);
        $this->assertNotNull($delivery->succeeded_at);
        $this->assertSame(WebhookEventStatus::Delivered, $event->status);

        $this->assertDatabaseHas('delivery_attempts', [
            'delivery_id' => $delivery->id,
            'successful' => true,
            'response_status' => 200,
        ]);

        Http::assertSent(function ($request): bool {
            return $request->hasHeader('X-Webhook-Signature')
                && $request->hasHeader('X-Webhook-Idempotency-Key')
                && $request->hasHeader('X-Webhook-Event', 'order.created');
        });
    }

    public function test_a_failed_attempt_schedules_the_next_retry(): void
    {
        Queue::fake();
        Http::fake(['*' => Http::response('down', 503)]);

        [$event, $delivery] = $this->makeDelivery();

        app(WebhookDeliveryService::class)->attempt($delivery);

        $delivery->refresh();

        $this->assertSame(DeliveryStatus::Pending, $delivery->status);
        $this->assertSame(1, $delivery->attempt_count);
        $this->assertNotNull($delivery->next_attempt_at);
        $this->assertSame(503, $delivery->response_status);
        $this->assertSame(WebhookEventStatus::Processing, $event->refresh()->status);

        Queue::assertPushed(DeliverWebhook::class, 1);
    }

    public function test_a_delivery_is_marked_failed_after_the_last_attempt(): void
    {
        Queue::fake();
        Http::fake(['*' => Http::response('down', 503)]);

        [$event, $delivery] = $this->makeDelivery();
        $delivery->forceFill(['max_attempts' => 1])->save();

        app(WebhookDeliveryService::class)->attempt($delivery);

        $delivery->refresh();

        $this->assertSame(DeliveryStatus::Failed, $delivery->status);
        $this->assertSame(1, $delivery->attempt_count);
        $this->assertNotNull($delivery->exhausted_at);
        $this->assertNull($delivery->next_attempt_at);
        $this->assertSame(WebhookEventStatus::Failed, $event->refresh()->status);

        Queue::assertNothingPushed();
    }

    public function test_a_connection_error_is_recorded_and_retried(): void
    {
        Queue::fake();
        Http::fake(['*' => Http::failedConnection()]);

        [$event, $delivery] = $this->makeDelivery();

        app(WebhookDeliveryService::class)->attempt($delivery);

        $delivery->refresh();

        $this->assertSame(DeliveryStatus::Pending, $delivery->status);
        $this->assertSame(1, $delivery->attempt_count);
        $this->assertNotNull($delivery->error_message);

        $this->assertDatabaseHas('delivery_attempts', [
            'delivery_id' => $delivery->id,
            'successful' => false,
            'response_status' => null,
        ]);

        $attempt = $delivery->attempts()->latest('attempt_number')->firstOrFail();
        $this->assertNotNull($attempt->request_body);
        $this->assertNotNull($attempt->exception_class);
        $this->assertNotNull($attempt->error_trace);

        Queue::assertPushed(DeliverWebhook::class, 1);
    }

    public function test_an_attempt_does_nothing_when_the_delivery_was_already_processed(): void
    {
        Queue::fake();
        Http::fake();

        [, $delivery] = $this->makeDelivery();
        $delivery->forceFill(['status' => DeliveryStatus::Succeeded])->save();

        app(WebhookDeliveryService::class)->attempt($delivery);

        $this->assertDatabaseCount('delivery_attempts', 0);
        Http::assertNothingSent();
    }

    /**
     * @return array{0: WebhookEvent, 1: Delivery}
     */
    private function makeDelivery(): array
    {
        $source = Source::factory()->create();
        $endpoint = Endpoint::factory()->create([
            'url' => 'https://receiver.test/webhooks',
            'secret' => 'whsec_receiver_secret_value',
            'event_types' => null,
            'max_attempts' => 3,
            'timeout_seconds' => 5,
        ]);
        $event = WebhookEvent::factory()->create([
            'source_id' => $source->id,
            'event_type' => 'order.created',
            'payload' => [
                'id' => 'evt_delivery',
                'type' => 'order.created',
                'data' => ['amount' => 99000],
            ],
        ]);
        $delivery = Delivery::factory()->create([
            'webhook_event_id' => $event->id,
            'endpoint_id' => $endpoint->id,
            'status' => DeliveryStatus::Pending,
            'attempt_count' => 0,
            'max_attempts' => 3,
        ]);

        return [$event, $delivery];
    }
}
