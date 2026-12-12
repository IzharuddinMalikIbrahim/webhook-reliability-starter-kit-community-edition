<?php

namespace Tests\Feature;

use App\Jobs\DeliverWebhook;
use App\Models\Delivery;
use App\Models\Endpoint;
use App\Models\Source;
use App\Models\WebhookEvent;
use App\Services\SignatureService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class InboundWebhookTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_valid_signature_accepts_the_event_and_queues_deliveries(): void
    {
        Queue::fake();

        $source = Source::factory()->create();
        $endpoint = Endpoint::factory()->create(['event_types' => ['order.created']]);
        $payload = ['id' => 'evt_1001', 'type' => 'order.created', 'data' => ['amount' => 128000]];

        $response = $this->sendSigned($source, $payload);

        $response->assertStatus(202)
            ->assertJson([
                'received' => true,
                'duplicate' => false,
                'deliveries_queued' => 1,
            ]);

        $this->assertDatabaseHas('webhook_events', [
            'source_id' => $source->id,
            'idempotency_key' => 'evt_1001',
            'event_type' => 'order.created',
            'signature_valid' => true,
        ]);

        $this->assertDatabaseHas('deliveries', [
            'endpoint_id' => $endpoint->id,
            'status' => Delivery::query()->pending()->first()?->status->value ?? 'pending',
        ]);

        Queue::assertPushed(DeliverWebhook::class, 1);
    }

    public function test_an_invalid_signature_is_rejected_without_storing_the_event(): void
    {
        Queue::fake();

        $source = Source::factory()->create();
        $body = json_encode(['id' => 'evt_bad', 'type' => 'order.created']);
        $invalidSignature = 't='.now()->timestamp.',v1='.str_repeat('0', 64);

        $response = $this->call('POST', route('webhooks.inbound', $source), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => $invalidSignature,
        ], (string) $body);

        $response->assertStatus(401);
        $this->assertDatabaseCount('webhook_events', 0);
        Queue::assertNothingPushed();
    }

    public function test_a_stale_timestamp_is_rejected(): void
    {
        $source = Source::factory()->create();
        $body = json_encode(['id' => 'evt_stale', 'type' => 'order.created']);
        $timestamp = now()->subMinutes(15)->timestamp;
        $digest = hash_hmac('sha256', $timestamp.'.'.$body, $source->secret);

        $response = $this->sendSigned($source, ['id' => 'evt_stale'], body: (string) $body, signature: "t={$timestamp},v1={$digest}");

        $response->assertStatus(401);
        $this->assertDatabaseCount('webhook_events', 0);
    }

    public function test_a_duplicate_event_is_acknowledged_but_not_processed_again(): void
    {
        Queue::fake();

        $source = Source::factory()->create();
        Endpoint::factory()->create(['event_types' => null]);
        $payload = ['id' => 'evt_dup', 'type' => 'order.created'];

        $this->sendSigned($source, $payload)->assertStatus(202);
        $this->sendSigned($source, $payload)
            ->assertStatus(200)
            ->assertJson(['duplicate' => true]);

        $this->assertDatabaseCount('webhook_events', 1);
        $this->assertDatabaseCount('deliveries', 1);
        $this->assertSame(1, WebhookEvent::query()->first()->duplicate_attempts);
        Queue::assertPushed(DeliverWebhook::class, 1);
    }

    public function test_an_idempotency_header_takes_precedence_over_the_payload_id(): void
    {
        Queue::fake();

        $source = Source::factory()->create();

        $this->sendSigned($source, ['id' => 'evt_one', 'type' => 'order.created'], ['HTTP_IDEMPOTENCY_KEY' => 'provider-key-1'])
            ->assertStatus(202);

        $this->sendSigned($source, ['id' => 'evt_two', 'type' => 'order.created'], ['HTTP_IDEMPOTENCY_KEY' => 'provider-key-1'])
            ->assertStatus(200)
            ->assertJson(['duplicate' => true]);

        $this->assertDatabaseCount('webhook_events', 1);
        $this->assertDatabaseHas('webhook_events', ['idempotency_key' => 'provider-key-1']);
    }

    public function test_a_paused_source_rejects_requests(): void
    {
        $source = Source::factory()->inactive()->create();

        $this->sendSigned($source, ['id' => 'evt_paused', 'type' => 'order.created'])
            ->assertStatus(403)
            ->assertJson(['message' => 'This webhook source is disabled.']);
    }

    public function test_an_invalid_json_body_is_rejected_after_signature_verification(): void
    {
        $source = Source::factory()->create();
        $body = 'not-json';
        $signature = app(SignatureService::class)->sign($body, $source->secret);

        $response = $this->sendSigned($source, [], body: $body, signature: $signature);

        $response->assertStatus(422);
        $this->assertDatabaseCount('webhook_events', 0);
    }

    public function test_endpoint_filters_exclude_non_matching_events(): void
    {
        Queue::fake();

        $source = Source::factory()->create();
        Endpoint::factory()->create(['event_types' => ['payment.succeeded']]);

        $this->sendSigned($source, ['id' => 'evt_filtered', 'type' => 'order.created'])
            ->assertStatus(202)
            ->assertJson(['deliveries_queued' => 0]);

        $this->assertDatabaseCount('deliveries', 0);
        Queue::assertNothingPushed();
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $headers
     */
    private function sendSigned(
        Source $source,
        array $payload,
        array $headers = [],
        ?string $body = null,
        ?string $signature = null,
    ): TestResponse {
        $body ??= (string) json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $signature ??= app(SignatureService::class)->sign($body, $source->secret);

        return $this->call('POST', route('webhooks.inbound', $source), [], [], [], array_merge([
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => $signature,
        ], $headers), $body);
    }
}
