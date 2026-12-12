<?php

namespace Tests\Feature;

use App\Enums\DeliveryStatus;
use App\Models\Delivery;
use App\Models\Endpoint;
use App\Models\QueueControl;
use App\Models\WebhookEvent;
use App\Services\EndpointGuardService;
use App\Services\QueueControlService;
use App\Services\WebhookDeliveryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class RateLimitAndBackpressureTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_endpoint_rate_limit_is_enforced_per_second(): void
    {
        $endpoint = Endpoint::factory()->create(['max_requests_per_second' => 2]);
        $guards = app(EndpointGuardService::class);

        RateLimiter::clear('webhooks:endpoint-rps:'.$endpoint->id);

        $this->assertNull($guards->inspect($endpoint));
        $this->assertNull($guards->inspect($endpoint));

        $deferral = $guards->inspect($endpoint);

        $this->assertIsArray($deferral);
        $this->assertSame('rate_limited', $deferral['reason']);
    }

    public function test_endpoint_concurrency_limits_defer_excess_deliveries(): void
    {
        Queue::fake();
        Http::fake();

        $endpoint = Endpoint::factory()->create(['max_concurrent_requests' => 1]);

        Delivery::factory()->create([
            'webhook_event_id' => WebhookEvent::factory()->create()->id,
            'endpoint_id' => $endpoint->id,
            'status' => DeliveryStatus::Delivering,
            'last_attempt_at' => now(),
        ]);

        $pending = Delivery::factory()->create([
            'webhook_event_id' => WebhookEvent::factory()->create()->id,
            'endpoint_id' => $endpoint->id,
            'status' => DeliveryStatus::Pending,
            'attempt_count' => 0,
        ]);

        app(WebhookDeliveryService::class)->attempt($pending);

        $pending->refresh();

        $this->assertSame(DeliveryStatus::Pending, $pending->status);
        $this->assertSame(0, $pending->attempt_count);
        $this->assertSame(1, $pending->deferral_count);
        Http::assertNothingSent();
    }

    public function test_global_concurrency_limit_applies_backpressure(): void
    {
        Queue::fake();
        Http::fake();

        app(QueueControlService::class)->setGlobalConcurrency(1);

        $endpoint = Endpoint::factory()->create();

        Delivery::factory()->create([
            'webhook_event_id' => WebhookEvent::factory()->create()->id,
            'endpoint_id' => $endpoint->id,
            'status' => DeliveryStatus::Delivering,
            'last_attempt_at' => now(),
        ]);

        $pending = Delivery::factory()->create([
            'webhook_event_id' => WebhookEvent::factory()->create()->id,
            'endpoint_id' => $endpoint->id,
            'status' => DeliveryStatus::Pending,
            'attempt_count' => 0,
        ]);

        app(WebhookDeliveryService::class)->attempt($pending);

        $pending->refresh();

        $this->assertSame(0, $pending->attempt_count);
        $this->assertSame(1, $pending->deferral_count);
        Http::assertNothingSent();
    }

    public function test_pausing_a_queue_defers_its_deliveries(): void
    {
        Queue::fake();
        Http::fake();

        $endpoint = Endpoint::factory()->create(['queue_name' => 'webhooks.critical']);
        QueueControl::query()->create(['queue_name' => 'webhooks.critical', 'is_paused' => true]);

        $delivery = Delivery::factory()->create([
            'endpoint_id' => $endpoint->id,
            'status' => DeliveryStatus::Pending,
            'attempt_count' => 0,
        ]);

        app(WebhookDeliveryService::class)->attempt($delivery);

        $delivery->refresh();

        $this->assertSame(0, $delivery->attempt_count);
        $this->assertSame(1, $delivery->deferral_count);
        Http::assertNothingSent();
    }
}
