<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Signature verification
    |--------------------------------------------------------------------------
    |
    | Inbound webhooks are authenticated with an HMAC SHA-256 signature. The
    | "t=<timestamp>,v1=<digest>" format is signed over "<timestamp>.<body>".
    | A plain "sha256=<digest>" or hex digest of the body is also accepted.
    |
    */

    'signature' => [
        'timestamp_tolerance' => (int) env('WEBHOOK_SIGNATURE_TOLERANCE', 300),
        'header' => env('WEBHOOK_SIGNATURE_HEADER', 'X-Webhook-Signature'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Idempotency
    |--------------------------------------------------------------------------
    |
    | These headers are checked (in order) for a provider-supplied idempotency
    | key. When none are present the payload "id" / "event_id" fields are used,
    | and finally a hash of the raw body.
    |
    */

    'idempotency' => [
        'headers' => [
            'Idempotency-Key',
            'X-Idempotency-Key',
            'X-Event-Id',
            'X-Webhook-Id',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Automatic retries
    |--------------------------------------------------------------------------
    |
    | Delays are in seconds. After the first failed attempt the next attempt
    | runs after the first delay, and so on. The final delay is reused when a
    | delivery allows more attempts than there are delays.
    |
    */

    'retry' => [
        'delays' => [10, 60, 300, 900, 3600],
        'default_max_attempts' => 5,
        'default_timeout_seconds' => 10,
        'connect_timeout_seconds' => 5,
    ],

    'delivery' => [
        'user_agent' => 'HookRelay/1.0 (+https://hookrelay.app)',
        'response_body_limit' => (int) env('WEBHOOK_RESPONSE_BODY_LIMIT', 4000),
    ],

    'queue' => [
        'prefix' => 'webhooks',
        'default_queue' => 'webhooks.normal',
        'max_concurrent_deliveries' => (int) env('WEBHOOK_MAX_CONCURRENT_DELIVERIES', 25),
        'backpressure_delay_seconds' => (int) env('WEBHOOK_BACKPRESSURE_DELAY', 5),
        'stale_delivery_seconds' => (int) env('WEBHOOK_STALE_DELIVERY_SECONDS', 300),
        'worker_offline_seconds' => (int) env('WEBHOOK_WORKER_OFFLINE_SECONDS', 120),
    ],

    'rate_limit' => [
        'max_requests_per_second' => (int) env('WEBHOOK_MAX_REQUESTS_PER_SECOND', 10),
        'max_concurrent_requests' => (int) env('WEBHOOK_MAX_CONCURRENT_REQUESTS', 10),
    ],

    'circuit_breaker' => [
        'failure_threshold' => (int) env('WEBHOOK_CIRCUIT_FAILURE_THRESHOLD', 5),
        'cooldown_seconds' => (int) env('WEBHOOK_CIRCUIT_COOLDOWN', 60),
    ],

    'ordering' => [
        'default_key_path' => env('WEBHOOK_ORDERING_KEY_PATH', 'data.order_id'),
        'fallback_key_paths' => ['data.order_id', 'data.order.id', 'data.payment_id', 'data.id'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Sensitive data masking
    |--------------------------------------------------------------------------
    |
    | The request inspector masks sensitive header names, payload keys, and
    | secret-looking values by default. Unmasking requires an explicit reveal
    | request from an authenticated operator.
    |
    */

    'masking' => [
        'headers' => [
            'authorization',
            'proxy-authorization',
            'cookie',
            'set-cookie',
            'x-api-key',
            'x-auth-token',
            'x-webhook-signature',
            'x-hub-signature-256',
        ],
        'keys' => [
            'password',
            'password_confirmation',
            'secret',
            'token',
            'access_token',
            'refresh_token',
            'api_key',
            'apikey',
            'authorization',
            'cookie',
            'card_number',
            'cardnumber',
            'cvv',
            'cvc',
            'ssn',
            'pin',
            'private_key',
        ],
        'value_patterns' => [
            '/^whsec_/i',
            '/^sk_(?:live|test)_/i',
            '/^pk_(?:live|test)_/i',
            '/^Bearer\s/i',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | OpenTelemetry
    |--------------------------------------------------------------------------
    |
    | When enabled, the application exports OTLP/HTTP JSON spans (ingest,
    | queue publish, delivery, HTTP request, retry) to the configured
    | collector. Disabled by default; trace ids are still recorded for
    | correlation and used to propagate `traceparent` headers.
    |
    */

    'telemetry' => [
        'enabled' => (bool) env('WEBHOOK_TELEMETRY_ENABLED', false),
        'endpoint' => env('OTEL_EXPORTER_OTLP_TRACES_ENDPOINT', env('OTEL_EXPORTER_OTLP_ENDPOINT')),
        'service_name' => env('OTEL_SERVICE_NAME', 'hookrelay'),
        'timeout_seconds' => (int) env('WEBHOOK_TELEMETRY_TIMEOUT', 2),
    ],

    /*
    |--------------------------------------------------------------------------
    | Endpoint health scoring
    |--------------------------------------------------------------------------
    |
    | Weighted 0-100 score per endpoint. Weights must sum to 100.
    |
    */

    'health_scoring' => [
        'window' => env('WEBHOOK_HEALTH_WINDOW', '24h'),
        'latency_target_ms' => (int) env('WEBHOOK_HEALTH_LATENCY_TARGET', 500),
        'latency_ceiling_ms' => (int) env('WEBHOOK_HEALTH_LATENCY_CEILING', 5000),
        'weights' => [
            'success_rate' => 45,
            'latency' => 20,
            'circuit' => 15,
            'dead_letters' => 10,
            'retries' => 10,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Usage quotas
    |--------------------------------------------------------------------------
    |
    | Per-tenant limits. Null means unlimited. Quotas are evaluated per
    | calendar month against the `usage_counters` table.
    |
    */

    'quotas' => [
        'monthly_events' => env('WEBHOOK_MONTHLY_EVENT_QUOTA'),
        'monthly_deliveries' => env('WEBHOOK_MONTHLY_DELIVERY_QUOTA'),
        'max_projects' => env('WEBHOOK_MAX_PROJECTS'),
        'max_members' => env('WEBHOOK_MAX_MEMBERS'),
        'max_endpoints' => env('WEBHOOK_MAX_ENDPOINTS'),
        'warning_percent' => (int) env('WEBHOOK_QUOTA_WARNING_PERCENT', 80),
    ],

    'alerts' => [
        'enabled' => (bool) env('WEBHOOK_ALERTS_ENABLED', true),
        'default_cooldown_minutes' => (int) env('WEBHOOK_ALERT_COOLDOWN', 30),
    ],

];
