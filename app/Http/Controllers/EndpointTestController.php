<?php

namespace App\Http\Controllers;

use App\Enums\DeliveryStatus;
use App\Enums\WebhookEventStatus;
use App\Jobs\DeliverWebhook;
use App\Models\Delivery;
use App\Models\Endpoint;
use App\Models\WebhookEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;

class EndpointTestController extends Controller
{
    public function __invoke(Endpoint $endpoint): RedirectResponse
    {
        if (! $endpoint->is_active) {
            return back()->withErrors([
                'endpoint' => 'Activate this endpoint before sending a test event.',
            ]);
        }

        $event = WebhookEvent::query()->create([
            'uuid' => (string) Str::uuid(),
            'source_id' => null,
            'event_type' => 'ping',
            'idempotency_key' => 'ping_'.Str::lower((string) Str::uuid()),
            'payload' => [
                'id' => 'ping_'.Str::lower(Str::random(10)),
                'type' => 'ping',
                'created_at' => now()->toIso8601String(),
                'data' => [
                    'message' => 'Test delivery from ReliaHook',
                    'endpoint' => $endpoint->name,
                ],
            ],
            'headers' => ['x-event-type' => 'ping'],
            'signature' => null,
            'signature_valid' => true,
            'status' => WebhookEventStatus::Processing,
            'ip_address' => request()->ip(),
        ]);

        $delivery = Delivery::query()->create([
            'uuid' => (string) Str::uuid(),
            'webhook_event_id' => $event->id,
            'endpoint_id' => $endpoint->id,
            'status' => DeliveryStatus::Pending,
            'attempt_count' => 0,
            'max_attempts' => $endpoint->max_attempts,
            'next_attempt_at' => now(),
        ]);

        DeliverWebhook::dispatch($delivery);

        return redirect()
            ->route('events.show', $event)
            ->with('status', "Test event queued for {$endpoint->name}.");
    }
}
