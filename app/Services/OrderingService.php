<?php

namespace App\Services;

use App\Enums\DeliveryStatus;
use App\Jobs\DeliverWebhook;
use App\Models\Delivery;
use App\Models\Endpoint;
use App\Models\WebhookEvent;
use Illuminate\Support\Str;

class OrderingService
{
    public function orderKeyFor(WebhookEvent $event, Endpoint $endpoint): ?string
    {
        if (! $endpoint->ordering_enabled) {
            return null;
        }

        $paths = array_values(array_unique(array_filter(array_merge(
            [filled($endpoint->ordering_key_path) ? $endpoint->ordering_key_path : null],
            [$this->defaultKeyPath()],
            (array) config('webhooks.ordering.fallback_key_paths', []),
        ))));

        foreach ($paths as $path) {
            $value = data_get($event->payload, $path);

            if (is_scalar($value) && trim((string) $value) !== '') {
                return Str::limit(trim((string) $value), 190, '');
            }
        }

        return null;
    }

    /**
     * Point a delivery at the previous delivery in its ordering chain. Returns
     * true when the delivery is ready to be dispatched.
     */
    public function refreshChain(Delivery $delivery): bool
    {
        if (blank($delivery->order_key)) {
            if ($delivery->waiting_on_delivery_id !== null) {
                $delivery->forceFill(['waiting_on_delivery_id' => null])->save();
            }

            return true;
        }

        $previous = Delivery::query()
            ->where('endpoint_id', $delivery->endpoint_id)
            ->where('order_key', $delivery->order_key)
            ->where('id', '<', $delivery->id)
            ->orderByDesc('id')
            ->first();

        if ($previous === null || $previous->status === DeliveryStatus::Succeeded) {
            $delivery->forceFill([
                'waiting_on_delivery_id' => null,
                'next_attempt_at' => $delivery->next_attempt_at ?? now(),
            ])->save();

            return true;
        }

        $delivery->forceFill([
            'waiting_on_delivery_id' => $previous->id,
            'next_attempt_at' => null,
        ])->save();

        return false;
    }

    /**
     * Dispatch deliveries that were waiting for the given delivery.
     */
    public function releaseNext(Delivery $delivery): int
    {
        if (blank($delivery->order_key)) {
            return 0;
        }

        $released = 0;

        Delivery::query()
            ->where('waiting_on_delivery_id', $delivery->id)
            ->where('status', DeliveryStatus::Pending)
            ->orderBy('id')
            ->get()
            ->each(function (Delivery $next) use (&$released): void {
                $next->forceFill([
                    'waiting_on_delivery_id' => null,
                    'next_attempt_at' => now(),
                ])->save();

                DeliverWebhook::dispatch($next);
                $released++;
            });

        return $released;
    }

    public function forceRelease(Delivery $delivery): bool
    {
        if ($delivery->waiting_on_delivery_id === null) {
            return false;
        }

        $delivery->forceFill([
            'waiting_on_delivery_id' => null,
            'next_attempt_at' => now(),
        ])->save();

        DeliverWebhook::dispatch($delivery);

        return true;
    }

    public function defaultKeyPath(): string
    {
        return (string) config('webhooks.ordering.default_key_path', 'data.order_id');
    }
}
