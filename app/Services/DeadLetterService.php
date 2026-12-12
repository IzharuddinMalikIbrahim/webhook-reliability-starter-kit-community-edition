<?php

namespace App\Services;

use App\Enums\DeadLetterErrorType;
use App\Models\DeadLetterEntry;
use App\Models\Delivery;
use Illuminate\Support\Str;

class DeadLetterService
{
    public function __construct(private readonly UsageQuotaService $quota) {}

    public function capture(Delivery $delivery, ?DeadLetterErrorType $type = null, ?string $message = null): ?DeadLetterEntry
    {
        $delivery->loadMissing(['event', 'endpoint']);

        $event = $delivery->event;
        $endpoint = $delivery->endpoint;

        if ($event === null) {
            return null;
        }

        $type ??= DeadLetterErrorType::fromDelivery($delivery);
        $message ??= $delivery->error_message;

        $entry = DeadLetterEntry::query()->updateOrCreate(
            ['delivery_id' => $delivery->id],
            [
                'project_id' => $delivery->project_id,
                'uuid' => (string) Str::uuid(),
                'webhook_event_id' => $event->id,
                'endpoint_id' => $endpoint?->id,
                'source_id' => $event->source_id,
                'event_type' => $event->event_type,
                'endpoint_name' => $endpoint?->name,
                'source_name' => $event->source?->name,
                'error_type' => $type,
                'error_message' => $message,
                'payload' => $event->payload,
                'headers' => $event->headers,
                'response_status' => $delivery->response_status,
                'response_body' => $delivery->response_body,
                'attempt_count' => $delivery->attempt_count,
                'failed_at' => $delivery->exhausted_at ?? now(),
                'requeued_at' => null,
                'resolved_at' => null,
            ],
        );

        if ($entry->wasRecentlyCreated && $delivery->project !== null) {
            $this->quota->recordDeadLetter($delivery->project);
        }

        return $entry;
    }

    public function markRequeued(DeadLetterEntry $entry): DeadLetterEntry
    {
        $entry->forceFill([
            'requeued_at' => now(),
            'retry_count' => $entry->retry_count + 1,
            'resolved_at' => null,
        ])->save();

        return $entry;
    }

    public function resolveForDelivery(Delivery $delivery): void
    {
        DeadLetterEntry::query()
            ->where('delivery_id', $delivery->id)
            ->whereNull('resolved_at')
            ->update(['resolved_at' => now()]);
    }

    public function resolve(DeadLetterEntry $entry): DeadLetterEntry
    {
        $entry->forceFill(['resolved_at' => now()])->save();

        return $entry;
    }
}
