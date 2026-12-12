<?php

namespace App\Services;

use App\Enums\DeliveryStatus;
use App\Enums\WebhookEventStatus;
use App\Jobs\DeliverWebhook;
use App\Models\Delivery;
use App\Models\Endpoint;
use App\Models\WebhookEvent;
use Illuminate\Support\Str;

class WebhookReplayService
{
    public function __construct(
        private readonly WebhookDeliveryService $deliveries,
        private readonly OrderingService $ordering,
        private readonly UsageQuotaService $quota,
    ) {}

    /**
     * Replay an event to every endpoint that currently subscribes to its type.
     */
    public function replayEvent(WebhookEvent $event): int
    {
        $dispatched = 0;

        foreach (Endpoint::query()
            ->where('project_id', $event->project_id)
            ->active()
            ->get() as $endpoint) {
            if (! $endpoint->subscribesTo($event->event_type)) {
                continue;
            }

            $delivery = Delivery::query()->firstOrCreate(
                [
                    'webhook_event_id' => $event->id,
                    'endpoint_id' => $endpoint->id,
                ],
                [
                    'project_id' => $event->project_id,
                    'uuid' => (string) Str::uuid(),
                    'status' => DeliveryStatus::Pending,
                    'attempt_count' => 0,
                    'max_attempts' => $endpoint->max_attempts,
                    'order_key' => $this->ordering->orderKeyFor($event, $endpoint),
                    'next_attempt_at' => now(),
                ],
            );

            if (! $delivery->wasRecentlyCreated && ! $delivery->canBeReplayed()) {
                continue;
            }

            if (! $delivery->wasRecentlyCreated) {
                $delivery->resetForReplay();
            }

            $delivery->forceFill([
                'order_key' => $this->ordering->orderKeyFor($event, $endpoint),
            ])->save();

            if ($this->ordering->refreshChain($delivery)) {
                DeliverWebhook::dispatch($delivery);
            }

            $dispatched++;
        }

        if ($dispatched > 0) {
            $event->forceFill([
                'status' => WebhookEventStatus::Processing,
                'replay_count' => $event->replay_count + 1,
                'last_replayed_at' => now(),
            ])->save();

            if ($event->project !== null) {
                $this->quota->recordReplays($event->project, $dispatched);
            }
        }

        return $dispatched;
    }

    /**
     * Replay many events, returning how many events and deliveries were queued.
     *
     * @param  iterable<WebhookEvent>  $events
     * @return array{events: int, deliveries: int}
     */
    public function replayMany(iterable $events): array
    {
        $replayedEvents = 0;
        $queuedDeliveries = 0;

        foreach ($events as $event) {
            $dispatched = $this->replayEvent($event);

            if ($dispatched > 0) {
                $replayedEvents++;
                $queuedDeliveries += $dispatched;
            }
        }

        return ['events' => $replayedEvents, 'deliveries' => $queuedDeliveries];
    }

    public function retryDelivery(Delivery $delivery): bool
    {
        if (! $delivery->canBeReplayed()) {
            return false;
        }

        $delivery->resetForReplay();

        if ($this->ordering->refreshChain($delivery)) {
            DeliverWebhook::dispatch($delivery);
        }

        $this->deliveries->syncEventStatus($delivery->event);

        return true;
    }
}
