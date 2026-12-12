<?php

namespace HookRelay\Sdk;

class WebhookHandler
{
    /** @var array<string, list<callable(WebhookEvent): mixed>> */
    private array $handlers = [];

    private SignatureVerifier $verifier;

    public function __construct(
        private readonly string $secret,
        private readonly IdempotencyStore $store,
        private readonly int $toleranceSeconds = 300,
        private readonly int $idempotencyTtlSeconds = 86400,
        ?SignatureVerifier $verifier = null,
    ) {
        $this->verifier = $verifier ?? new SignatureVerifier;
    }

    public function on(string $eventType, callable $handler): self
    {
        $this->handlers[$eventType][] = $handler;

        return $this;
    }

    public function onAny(callable $handler): self
    {
        return $this->on('*', $handler);
    }

    /**
     * @param  array<string, mixed>  $headers
     * @return array{status: string, event: WebhookEvent, result: mixed}
     */
    public function handle(string $rawBody, array $headers): array
    {
        $headers = self::normalizeHeaders($headers);

        if (! $this->verifier->verify($rawBody, $this->secret, $headers['x-webhook-signature'] ?? null, $this->toleranceSeconds)) {
            throw new WebhookRejected('Invalid webhook signature.');
        }

        $payload = json_decode($rawBody, true);

        if (! is_array($payload)) {
            throw new WebhookRejected('Webhook body must be a JSON object.');
        }

        $idempotencyKey = self::resolveIdempotencyKey($headers, $payload);
        $event = new WebhookEvent(
            type: self::resolveEventType($headers, $payload),
            idempotencyKey: $idempotencyKey,
            payload: $payload,
            headers: $headers,
            deliveryId: $headers['x-webhook-delivery'] ?? null,
            attempt: isset($headers['x-webhook-attempt']) ? (int) $headers['x-webhook-attempt'] : null,
            replay: (int) ($headers['x-webhook-replay'] ?? 0) > 0,
        );

        if ($this->store->has($idempotencyKey)) {
            return ['status' => 'duplicate', 'event' => $event, 'result' => null];
        }

        $this->store->put($idempotencyKey, time() + $this->idempotencyTtlSeconds);

        $result = null;

        foreach ([...($this->handlers[$event->type] ?? []), ...($this->handlers['*'] ?? [])] as $handler) {
            $result = $handler($event);
        }

        return ['status' => 'processed', 'event' => $event, 'result' => $result];
    }

    /**
     * @param  array<string, mixed>  $headers
     * @return array<string, string>
     */
    public static function normalizeHeaders(array $headers): array
    {
        $normalized = [];

        foreach ($headers as $name => $value) {
            $normalized[strtolower((string) $name)] = is_array($value)
                ? implode(', ', array_map(static fn (mixed $item): string => (string) $item, $value))
                : (string) $value;
        }

        return $normalized;
    }

    /**
     * @param  array<string, string>  $headers
     * @param  array<string, mixed>  $payload
     */
    public static function resolveIdempotencyKey(array $headers, array $payload): string
    {
        foreach (['idempotency-key', 'x-webhook-idempotency-key', 'x-event-id', 'x-webhook-id', 'x-webhook-delivery'] as $header) {
            $value = $headers[$header] ?? null;

            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        foreach (['id', 'event_id', 'eventId', 'idempotency_key'] as $key) {
            if (isset($payload[$key]) && is_scalar($payload[$key]) && (string) $payload[$key] !== '') {
                return (string) $payload[$key];
            }
        }

        return 'hash_'.hash('sha256', (string) json_encode($payload));
    }

    /**
     * @param  array<string, string>  $headers
     * @param  array<string, mixed>  $payload
     */
    public static function resolveEventType(array $headers, array $payload): string
    {
        foreach ([$headers['x-webhook-event'] ?? null, $headers['x-event-type'] ?? null, $payload['type'] ?? null, $payload['event'] ?? null] as $candidate) {
            if (is_scalar($candidate) && trim((string) $candidate) !== '') {
                return trim((string) $candidate);
            }
        }

        return 'webhook.received';
    }
}
