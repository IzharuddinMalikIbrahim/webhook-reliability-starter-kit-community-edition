<?php

namespace Tests\Feature;

use App\Jobs\DeliverWebhook;
use App\Models\Endpoint;
use App\Models\Source;
use App\Models\User;
use App\Models\WebhookEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class SourceTestEventTest extends TestCase
{
    use RefreshDatabase;

    public function test_sending_a_test_event_ingests_a_signed_event_and_fans_out(): void
    {
        Queue::fake();

        $source = Source::factory()->create();
        $endpoint = Endpoint::factory()->create(['event_types' => null]);

        $response = $this->actingAs(User::factory()->create())
            ->post(route('sources.test', $source), [
                'event_type' => 'order.created',
                'payload' => '{"id":"evt_console_1","data":{"amount":128000}}',
            ]);

        $event = WebhookEvent::query()->firstOrFail();

        $response->assertRedirect(route('events.show', $event));
        $response->assertSessionHas('status', 'Signed test event accepted and queued for delivery.');

        $this->assertSame('order.created', $event->event_type);
        $this->assertSame('evt_console_1', $event->idempotency_key);
        $this->assertTrue($event->signature_valid);
        $this->assertNotNull($event->signature);
        $this->assertStringStartsWith('t=', $event->signature);

        $this->assertDatabaseHas('deliveries', [
            'webhook_event_id' => $event->id,
            'endpoint_id' => $endpoint->id,
        ]);

        Queue::assertPushed(DeliverWebhook::class, 1);
    }

    public function test_the_console_demonstrates_duplicate_blocking(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $source = Source::factory()->create();
        Endpoint::factory()->create(['event_types' => null]);

        $payload = [
            'event_type' => 'order.created',
            'payload' => '{"id":"evt_console_dup","data":{"amount":50000}}',
        ];

        $this->actingAs($user)->post(route('sources.test', $source), $payload);

        $response = $this->actingAs($user)->post(route('sources.test', $source), $payload);

        $response->assertSessionHas('status', 'Duplicate test event blocked by the idempotency key.');

        $this->assertDatabaseCount('webhook_events', 1);
        $this->assertDatabaseCount('deliveries', 1);
        $this->assertSame(1, WebhookEvent::query()->firstOrFail()->duplicate_attempts);
    }

    public function test_an_invalid_json_payload_is_rejected(): void
    {
        $source = Source::factory()->create();

        $this->actingAs(User::factory()->create())
            ->post(route('sources.test', $source), [
                'event_type' => 'order.created',
                'payload' => 'not-json',
            ])
            ->assertSessionHasErrors('payload');

        $this->assertDatabaseCount('webhook_events', 0);
    }

    public function test_an_event_type_is_required(): void
    {
        $source = Source::factory()->create();

        $this->actingAs(User::factory()->create())
            ->post(route('sources.test', $source), [
                'payload' => '{"id":"evt_1"}',
            ])
            ->assertSessionHasErrors('event_type');

        $this->assertDatabaseCount('webhook_events', 0);
    }
}
