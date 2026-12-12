<?php

namespace App\Support\Telemetry;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Minimal OpenTelemetry tracer.
 *
 * Emits OTLP/HTTP JSON spans to any collector when enabled. When disabled (the
 * default) it still tracks trace and span identifiers so they can be correlated
 * with webhook events, deliveries, and attempts, but nothing leaves the process.
 */
class Telemetry
{
    private ?string $currentTraceId = null;

    private ?string $currentSpanId = null;

    public function __construct(private readonly array $config = []) {}

    public function enabled(): bool
    {
        return (bool) ($this->config['enabled'] ?? false)
            && filled($this->config['endpoint'] ?? null);
    }

    public function serviceName(): string
    {
        return (string) ($this->config['service_name'] ?? 'hookrelay');
    }

    public function currentTraceId(): ?string
    {
        return $this->currentTraceId;
    }

    public function currentSpanId(): ?string
    {
        return $this->currentSpanId;
    }

    /**
     * Extract the trace id and parent span id from a W3C traceparent header.
     *
     * @return array{trace_id: string, span_id: string}|null
     */
    public function extractTraceparent(?string $header): ?array
    {
        if ($header === null) {
            return null;
        }

        if (! preg_match('/^[0-9a-f]{2}-([0-9a-f]{32})-([0-9a-f]{16})-[0-9a-f]{2}$/i', trim($header), $matches)) {
            return null;
        }

        return [
            'trace_id' => strtolower($matches[1]),
            'span_id' => strtolower($matches[2]),
        ];
    }

    public function traceparentFor(?string $traceId, ?string $spanId): ?string
    {
        if ($traceId === null || $spanId === null) {
            return null;
        }

        return '00-'.$traceId.'-'.$spanId.'-01';
    }

    public function startSpan(string $name, array $attributes = [], ?string $traceId = null, ?string $parentSpanId = null): Span
    {
        $span = new Span($name, $traceId ?? $this->currentTraceId, $parentSpanId ?? $this->currentSpanId, $attributes);

        $this->currentTraceId = $span->traceId;
        $this->currentSpanId = $span->spanId;

        return $span;
    }

    public function finish(Span $span): void
    {
        $span->end();

        if ($this->enabled()) {
            $this->export($span);
        }
    }

    /**
     * Run a callback inside a span and always finish/export it.
     */
    public function measure(string $name, array $attributes, callable $callback): mixed
    {
        $span = $this->startSpan($name, $attributes);

        try {
            $result = $callback($span);
            $span->setOk();

            return $result;
        } catch (Throwable $exception) {
            $span->setError($exception->getMessage());

            throw $exception;
        } finally {
            $this->finish($span);
        }
    }

    public function export(Span $span): void
    {
        $endpoint = rtrim((string) ($this->config['endpoint'] ?? ''), '/');

        if ($endpoint === '') {
            return;
        }

        $payload = [
            'resourceSpans' => [[
                'resource' => [
                    'attributes' => [[
                        'key' => 'service.name',
                        'value' => ['stringValue' => $this->serviceName()],
                    ]],
                ],
                'scopeSpans' => [[
                    'scope' => ['name' => 'hookrelay'],
                    'spans' => [$span->toOtlp()],
                ]],
            ]],
        ];

        try {
            Http::timeout((int) ($this->config['timeout_seconds'] ?? 2))
                ->withHeaders(['Content-Type' => 'application/json'])
                ->post($endpoint.'/v1/traces', $payload);
        } catch (Throwable $exception) {
            Log::debug('OpenTelemetry export failed', ['error' => $exception->getMessage()]);
        }
    }
}
