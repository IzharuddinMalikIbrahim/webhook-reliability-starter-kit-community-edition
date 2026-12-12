<?php

namespace App\Services;

use App\Enums\DeliveryStatus;
use App\Enums\WebhookEventStatus;
use App\Jobs\DeliverWebhook;
use App\Models\Delivery;
use App\Models\Endpoint;
use App\Models\Project;
use App\Models\Source;
use App\Models\WebhookEvent;
use App\Support\Telemetry\Telemetry;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class WebhookIngestService
{
    public function __construct(
        private readonly OrderingService $ordering,
        private readonly UsageQuotaService $quota,
        private readonly Telemetry $telemetry,
    ) {}

    /**
     * @param  array<string, mixed>  $headers
     * @return array{event: WebhookEvent, duplicate: bool, deliveries: int}
     */
    public function ingest(
        Source $source,
        string $rawPayload,
        array $headers,
        ?string $signature = null,
        ?string $ipAddress = null,
        bool $simulated = false,
        ?string $traceId = null,
    ): array {
        $payload = json_decode($rawPayload, true);

        if (! is_array($payload)) {
            throw ValidationException::withMessages([
                'payload' => 'The webhook payload must be a valid JSON object.',
            ]);
        }

        $normalizedHeaders = $this->normalizeHeaders($headers);
        $idempotencyKey = $this->resolveIdempotencyKey($normalizedHeaders, $payload, $rawPayload);
        $eventType = $this->resolveEventType($normalizedHeaders, $payload);

        try {
            [$event, $duplicate] = DB::transaction(function () use (
                $source,
                $idempotencyKey,
                $eventType,
                $payload,
                $normalizedHeaders,
                $signature,
                $ipAddress,
                $simulated,
                $traceId,
            ): array {
                $existing = WebhookEvent::query()
                    ->where('source_id', $source->id)
                    ->where('idempotency_key', $idempotencyKey)
                    ->lockForUpdate()
                    ->first();

                if ($existing !== null) {
                    $existing->forceFill([
                        'duplicate_attempts' => $existing->duplicate_attempts + 1,
                        'last_duplicate_at' => now(),
                    ])->save();

                    return [$existing, true];
                }

                $project = $source->project;

                if ($project !== null) {
                    $this->quota->ensureCanIngest($project);
                }

                $event = WebhookEvent::query()->create([
                    'project_id' => $source->project_id,
                    'trace_id' => $traceId,
                    'uuid' => (string) Str::uuid(),
                    'source_id' => $source->id,
                    'event_type' => $eventType,
                    'idempotency_key' => $idempotencyKey,
                    'payload' => $payload,
                    'headers' => $this->sanitizeHeaders($normalizedHeaders),
                    'signature' => $signature !== null ? Str::limit($signature, 1000, '') : null,
                    'signature_valid' => true,
                    'is_simulated' => $simulated,
                    'status' => WebhookEventStatus::Received,
                    'ip_address' => $ipAddress,
                ]);

                return [$event, false];
            });
        } catch (UniqueConstraintViolationException) {
            $existing = WebhookEvent::query()
                ->where('source_id', $source->id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing === null) {
                throw ValidationException::withMessages([
                    'payload' => 'The webhook could not be processed. Please retry.',
                ]);
            }

            $existing->forceFill([
                'duplicate_attempts' => $existing->duplicate_attempts + 1,
                'last_duplicate_at' => now(),
            ])->save();

            $event = $existing;
            $duplicate = true;
        }

        $deliveries = $duplicate ? 0 : $this->fanOut($event);

        if (! $duplicate) {
            $event->forceFill([
                'status' => $deliveries > 0
                    ? WebhookEventStatus::Processing
                    : WebhookEventStatus::Received,
            ])->save();

            if ($event->project !== null) {
                $this->quota->recordEvent($event->project);
            }
        }

        $source->forceFill(['last_event_at' => now()])->save();

        if ($duplicate) {
            Log::info('Duplicate webhook ignored', [
                'source' => $source->slug,
                'event_id' => $event->uuid,
                'idempotency_key' => $idempotencyKey,
            ]);
        }

        return [
            'event' => $event->fresh(),
            'duplicate' => $duplicate,
            'deliveries' => $deliveries,
        ];
    }

    private function fanOut(WebhookEvent $event): int
    {
        $dispatched = 0;

        $endpoints = Endpoint::query()
            ->where('project_id', $event->project_id)
            ->active()
            ->get();

        $project = $event->project;
        $remaining = $this->remainingDeliveries($project);

        foreach ($endpoints as $endpoint) {
            if (! $endpoint->subscribesTo($event->event_type)) {
                continue;
            }

            if ($remaining !== null && $dispatched >= $remaining) {
                break;
            }

            $delivery = Delivery::query()->create([
                'project_id' => $event->project_id,
                'trace_id' => $event->trace_id,
                'uuid' => (string) Str::uuid(),
                'webhook_event_id' => $event->id,
                'endpoint_id' => $endpoint->id,
                'status' => DeliveryStatus::Pending,
                'attempt_count' => 0,
                'max_attempts' => $endpoint->max_attempts,
                'order_key' => $this->ordering->orderKeyFor($event, $endpoint),
                'next_attempt_at' => now(),
            ]);

            if ($this->ordering->refreshChain($delivery)) {
                $this->telemetry->measure('webhook.queue.publish', [
                    'messaging.system' => 'laravel',
                    'messaging.destination' => $endpoint->queueName(),
                    'hookrelay.delivery.uuid' => $delivery->uuid,
                ], static fn () => DeliverWebhook::dispatch($delivery));
            }

            $dispatched++;
        }

        if ($project !== null && $dispatched > 0) {
            $this->quota->recordDeliveries($project, $dispatched);
        }

        return $dispatched;
    }

    private function remainingDeliveries(?Project $project): ?int
    {
        $quota = $project?->organization?->monthly_delivery_quota;

        if ($project === null || $quota === null) {
            return null;
        }

        $used = $this->quota->organizationUsage($project->organization)['deliveries_count'];

        return max(0, $quota - $used);
    }

    /**
     * @param  array<string, mixed>  $headers
     * @return array<string, string>
     */
    private function normalizeHeaders(array $headers): array
    {
        $normalized = [];

        foreach ($headers as $name => $value) {
            $normalized[Str::lower((string) $name)] = is_array($value)
                ? implode(', ', array_map(static fn (mixed $item): string => (string) $item, $value))
                : (string) $value;
        }

        return $normalized;
    }

    /**
     * @param  array<string, string>  $headers
     * @return array<string, string>
     */
    private function sanitizeHeaders(array $headers): array
    {
        foreach (['authorization', 'cookie', 'proxy-authorization'] as $sensitive) {
            if (array_key_exists($sensitive, $headers)) {
                $headers[$sensitive] = '[redacted]';
            }
        }

        return $headers;
    }

    /**
     * @param  array<string, string>  $headers
     * @param  array<string, mixed>  $payload
     */
    private function resolveIdempotencyKey(array $headers, array $payload, string $rawPayload): string
    {
        foreach ((array) config('webhooks.idempotency.headers') as $header) {
            $value = $headers[Str::lower((string) $header)] ?? null;

            if (is_string($value) && trim($value) !== '') {
                return Str::limit(trim($value), 250, '');
            }
        }

        foreach (['id', 'event_id', 'eventId', 'idempotency_key'] as $key) {
            if (isset($payload[$key]) && is_scalar($payload[$key]) && (string) $payload[$key] !== '') {
                return Str::limit((string) $payload[$key], 250, '');
            }
        }

        return 'hash_'.hash('sha256', $rawPayload);
    }

    /**
     * @param  array<string, string>  $headers
     * @param  array<string, mixed>  $payload
     */
    private function resolveEventType(array $headers, array $payload): string
    {
        $candidates = [
            $payload['type'] ?? null,
            $payload['event'] ?? null,
            $headers['x-event-type'] ?? null,
            $headers['x-webhook-event'] ?? null,
        ];

        foreach ($candidates as $candidate) {
            if (is_scalar($candidate) && trim((string) $candidate) !== '') {
                return Str::limit(trim((string) $candidate), 150, '');
            }
        }

        return 'webhook.received';
    }
}
