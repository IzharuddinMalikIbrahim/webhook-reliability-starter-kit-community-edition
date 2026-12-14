<?php

namespace ReliaHook\Sdk;

final readonly class WebhookEvent
{
    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $headers
     */
    public function __construct(
        public string $type,
        public string $idempotencyKey,
        public array $payload,
        public array $headers,
        public ?string $deliveryId = null,
        public ?int $attempt = null,
        public bool $replay = false,
    ) {}
}
