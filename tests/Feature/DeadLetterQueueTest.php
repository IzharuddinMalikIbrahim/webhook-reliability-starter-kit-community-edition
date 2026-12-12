<?php

namespace Tests\Feature;

use App\Enums\DeliveryStatus;
use App\Jobs\DeliverWebhook;
use App\Models\DeadLetterEntry;
use App\Models\Delivery;
use App\Models\Endpoint;
use App\Models\Source;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Services\DeadLetterService;
use App\Services\WebhookDeliveryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class DeadLetterQueueTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_exhausted_delivery_is_captured_in_the_dead_letter_queue(): void
    {
        Queue::fake();
        Http::fake(['*' => Http::response('down', 503)]);

        [$delivery] = $this->makeFailedDelivery(maxAttempts: 1);

        app(WebhookDeliveryService::class)->attempt($delivery);

        $this->assertDatabaseHas('dead_letter_entries', [
            'delivery_id' => $delivery->id,
            'event_type' => 'order.created',
            'error_type' => 'http_5xx',
            'response_status' => 503,
        ]);
    }

    public function test_the_dead_letter_index_can_filter_by_error_type_and_endpoint(): void
    {
        $entry = $this->makeDeadLetterEntry();

        $this->actingAs(User::factory()->create())
            ->get(route('dead-letters.index', ['error_type' => 'http_5xx', 'endpoint' => $entry->endpoint_id]))
            ->assertOk()
            ->assertSee('Dead letter queue')
            ->assertSee($entry->event_type)
            ->assertSee($entry->endpoint_name);
    }

    public function test_a_dead_letter_can_be_retried_manually(): void
    {
        Queue::fake();

        $entry = $this->makeDeadLetterEntry();

        $this->actingAs(User::factory()->create())
            ->post(route('dead-letters.retry', $entry))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $entry->refresh();
        $delivery = $entry->delivery->refresh();

        $this->assertSame(DeliveryStatus::Pending, $delivery->status);
        $this->assertSame(1, $delivery->replay_count);
        $this->assertNotNull($entry->requeued_at);
        $this->assertSame(1, $entry->retry_count);
        Queue::assertPushed(DeliverWebhook::class, 1);
    }

    public function test_dead_letters_can_be_bulk_retried_and_resolved(): void
    {
        Queue::fake();

        $first = $this->makeDeadLetterEntry();
        $second = $this->makeDeadLetterEntry();

        $this->actingAs(User::factory()->create())
            ->post(route('dead-letters.bulk-retry'), ['ids' => [$first->id, $second->id]])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        Queue::assertPushed(DeliverWebhook::class, 2);
        $this->assertNotNull($first->refresh()->requeued_at);
        $this->assertNotNull($second->refresh()->requeued_at);

        $this->actingAs(User::factory()->create())
            ->post(route('dead-letters.resolve', $first))
            ->assertRedirect();

        $this->assertNotNull($first->refresh()->resolved_at);
    }

    public function test_dead_letters_can_be_exported_as_csv(): void
    {
        $entry = $this->makeDeadLetterEntry();

        $response = $this->actingAs(User::factory()->create())
            ->get(route('dead-letters.export'))
            ->assertOk();

        $content = $response->streamedContent();

        $this->assertStringContainsString('event_type', $content);
        $this->assertStringContainsString($entry->event_type, $content);
        $this->assertStringContainsString($entry->uuid, $content);
    }

    public function test_a_dead_letter_detail_page_renders_the_failure_context(): void
    {
        $entry = $this->makeDeadLetterEntry();

        $this->actingAs(User::factory()->create())
            ->get(route('dead-letters.show', $entry))
            ->assertOk()
            ->assertSee($entry->event_type)
            ->assertSee($entry->endpoint_name)
            ->assertSee('Retry from DLQ');
    }

    /**
     * @return array{0: Delivery, 1: Endpoint, 2: WebhookEvent}
     */
    private function makeFailedDelivery(int $maxAttempts = 1): array
    {
        $source = Source::factory()->create();
        $endpoint = Endpoint::factory()->create([
            'url' => 'https://receiver.test/fail',
            'max_attempts' => $maxAttempts,
        ]);
        $event = WebhookEvent::factory()->create([
            'source_id' => $source->id,
            'event_type' => 'order.created',
        ]);
        $delivery = Delivery::factory()->create([
            'webhook_event_id' => $event->id,
            'endpoint_id' => $endpoint->id,
            'status' => DeliveryStatus::Pending,
            'attempt_count' => 0,
            'max_attempts' => $maxAttempts,
        ]);

        return [$delivery, $endpoint, $event];
    }

    private function makeDeadLetterEntry(): DeadLetterEntry
    {
        [$delivery, , $event] = $this->makeFailedDelivery(maxAttempts: 1);

        $delivery->forceFill([
            'status' => DeliveryStatus::Failed,
            'attempt_count' => 1,
            'response_status' => 503,
            'response_body' => 'Service Unavailable',
            'error_message' => 'Endpoint responded with HTTP 503.',
            'next_attempt_at' => null,
            'exhausted_at' => now(),
        ])->save();

        return app(DeadLetterService::class)->capture($delivery) ?? DeadLetterEntry::query()->firstOrFail();
    }
}
