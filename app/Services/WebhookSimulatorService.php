<?php

namespace App\Services;

use App\Models\Source;
use App\Models\WebhookEvent;
use Illuminate\Support\Str;

class WebhookSimulatorService
{
    public function __construct(private readonly WebhookIngestService $ingest) {}

    /**
     * Build a realistic inbound event and run it through the normal ingestion
     * pipeline, including idempotency, fan-out, ordering, and queueing.
     *
     * @param  array<string, mixed>  $payload
     * @return array{event: WebhookEvent, duplicate: bool, deliveries: int}
     */
    public function simulate(Source $source, string $eventType, array $payload = [], ?string $idempotencyKey = null): array
    {
        $eventType = trim($eventType) !== '' ? trim($eventType) : 'webhook.simulated';
        $eventType = (string) ($payload['event'] ?? $payload['type'] ?? $eventType);
        $eventId = (string) ($payload['id'] ?? $idempotencyKey ?? 'sim_'.Str::lower(Str::random(24)));

        $data = $payload['data'] ?? array_diff_key(
            $payload,
            array_flip(['event', 'type', 'id', 'created_at', 'simulated']),
        );

        $body = [
            'id' => $eventId,
            'event' => $eventType,
            'type' => $eventType,
            'created_at' => $payload['created_at'] ?? now()->toIso8601String(),
            'simulated' => true,
            'data' => is_array($data) ? $data : ['value' => $data],
        ];

        $headers = [
            'content-type' => 'application/json',
            'idempotency-key' => $eventId,
            'x-event-type' => $eventType,
            'x-hookrelay-simulated' => '1',
            'user-agent' => 'HookRelay-Simulator/1.0',
        ];

        return $this->ingest->ingest(
            $source,
            (string) json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            $headers,
            'simulated',
            '127.0.0.1',
            true,
        );
    }
}
