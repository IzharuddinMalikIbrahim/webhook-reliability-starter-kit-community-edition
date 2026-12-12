<?php

namespace Tests\Feature;

use App\Models\Delivery;
use App\Models\DeliveryAttempt;
use App\Models\Endpoint;
use App\Models\Source;
use App\Models\User;
use App\Models\WebhookEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeliveryInspectorTest extends TestCase
{
    use RefreshDatabase;

    public function test_sensitive_request_and_response_values_are_masked_by_default(): void
    {
        [$delivery, $attempt] = $this->makeDeliveryWithAttempt();

        $response = $this->actingAs(User::factory()->create())
            ->get(route('deliveries.inspect', $delivery));

        $response->assertOk();
        $response->assertSee('Sensitive values are masked');
        $response->assertSee('[masked]');
        $response->assertDontSee('Bearer super-secret-token');
        $response->assertDontSee('4242 4242 4242 4242');
        $response->assertDontSee('whsec_inspector_secret');
        $response->assertSee('RuntimeException');
        $response->assertSee('View error stack');
    }

    public function test_reveal_shows_unmasked_values_for_the_selected_attempt(): void
    {
        [$delivery, $attempt] = $this->makeDeliveryWithAttempt();

        $response = $this->actingAs(User::factory()->create())
            ->get(route('deliveries.inspect', [
                'delivery' => $delivery,
                'attempt' => $attempt->attempt_number,
                'reveal' => 1,
            ]));

        $response->assertOk();
        $response->assertSee('Sensitive values are visible');
        $response->assertSee('Bearer super-secret-token');
        $response->assertSee('4242 4242 4242 4242');
    }

    public function test_the_inspector_shows_response_status_body_headers_and_duration(): void
    {
        [$delivery] = $this->makeDeliveryWithAttempt();

        $response = $this->actingAs(User::factory()->create())
            ->get(route('deliveries.inspect', $delivery));

        $response->assertOk();
        $response->assertSee('HTTP 503');
        $response->assertSee('Upstream exploded');
        $response->assertSee('x-request-id');
        $response->assertSee('1,234 ms');
        $response->assertSee(route('deliveries.show', $delivery), false);
    }

    public function test_the_event_page_masks_sensitive_payload_and_headers(): void
    {
        $source = Source::factory()->create();
        $event = WebhookEvent::factory()->create([
            'source_id' => $source->id,
            'payload' => ['event' => 'payment.success', 'data' => ['token' => 'event-secret-token']],
            'headers' => ['authorization' => 'Bearer event-secret-token'],
        ]);

        $response = $this->actingAs(User::factory()->create())
            ->get(route('events.show', $event));

        $response->assertOk();
        $response->assertSee('[masked]');
        $response->assertDontSee('event-secret-token');
    }

    /**
     * @return array{0: Delivery, 1: DeliveryAttempt}
     */
    private function makeDeliveryWithAttempt(): array
    {
        $source = Source::factory()->create();
        $event = WebhookEvent::factory()->create([
            'source_id' => $source->id,
            'payload' => [
                'id' => 'evt_inspector',
                'type' => 'payment.success',
                'data' => [
                    'card_number' => '4242 4242 4242 4242',
                    'amount' => 150000,
                ],
            ],
        ]);

        $endpoint = Endpoint::factory()->create([
            'name' => 'Inspector Receiver',
            'url' => 'https://receiver.test/inspector',
            'secret' => 'whsec_inspector_secret',
        ]);

        $delivery = Delivery::factory()->create([
            'webhook_event_id' => $event->id,
            'endpoint_id' => $endpoint->id,
            'attempt_count' => 1,
        ]);

        $attempt = DeliveryAttempt::factory()->create([
            'delivery_id' => $delivery->id,
            'attempt_number' => 1,
            'request_headers' => [
                'authorization' => 'Bearer super-secret-token',
                'content-type' => 'application/json',
            ],
            'request_body' => (string) json_encode([
                'card_number' => '4242 4242 4242 4242',
                'amount' => 150000,
            ]),
            'response_status' => 503,
            'response_headers' => [
                'x-request-id' => 'req_123',
                'set-cookie' => 'session=secret',
            ],
            'response_body' => '{"error":"Upstream exploded"}',
            'duration_ms' => 1234,
            'successful' => false,
            'error_message' => 'Endpoint responded with HTTP 503.',
            'exception_class' => \RuntimeException::class,
            'error_trace' => "#0 /app/Http/Client.php(42): send()\n#1 {main}",
        ]);

        return [$delivery->fresh(), $attempt->fresh()];
    }
}
