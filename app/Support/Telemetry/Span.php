<?php

namespace App\Support\Telemetry;

class Span
{
    public readonly string $traceId;

    public readonly string $spanId;

    public readonly ?string $parentSpanId;

    private readonly float $startedAt;

    /**
     * @var array<string, string|int|float|bool>
     */
    private array $attributes = [];

    private ?float $endedAt = null;

    private string $status = 'UNSET';

    private ?string $statusMessage = null;

    public function __construct(
        public readonly string $name,
        ?string $traceId = null,
        ?string $parentSpanId = null,
        array $attributes = [],
    ) {
        $this->traceId = $traceId ?? self::randomHex(16);
        $this->spanId = self::randomHex(8);
        $this->parentSpanId = $parentSpanId;
        $this->startedAt = microtime(true);
        $this->attributes = $attributes;
    }

    public function setAttribute(string $key, string|int|float|bool|null $value): self
    {
        if ($value !== null) {
            $this->attributes[$key] = $value;
        }

        return $this;
    }

    /**
     * @param  array<string, string|int|float|bool|null>  $attributes
     */
    public function setAttributes(array $attributes): self
    {
        foreach ($attributes as $key => $value) {
            $this->setAttribute($key, $value);
        }

        return $this;
    }

    public function setOk(?string $message = null): self
    {
        $this->status = 'OK';
        $this->statusMessage = $message;

        return $this;
    }

    public function setError(string $message): self
    {
        $this->status = 'ERROR';
        $this->statusMessage = $message;
        $this->attributes['error.message'] = $message;

        return $this;
    }

    public function end(): void
    {
        if ($this->endedAt === null) {
            $this->endedAt = microtime(true);
        }
    }

    public function durationMs(): float
    {
        return round((($this->endedAt ?? microtime(true)) - $this->startedAt) * 1000, 2);
    }

    public function ended(): bool
    {
        return $this->endedAt !== null;
    }

    public function traceparent(): string
    {
        return '00-'.$this->traceId.'-'.$this->spanId.'-01';
    }

    /**
     * @return array<string, mixed>
     */
    public function toOtlp(): array
    {
        $end = $this->endedAt ?? microtime(true);

        $span = [
            'traceId' => $this->traceId,
            'spanId' => $this->spanId,
            'name' => $this->name,
            'kind' => 2,
            'startTimeUnixNano' => (string) (int) ($this->startedAt * 1_000_000_000),
            'endTimeUnixNano' => (string) (int) ($end * 1_000_000_000),
            'attributes' => $this->otlpAttributes(),
            'status' => ['code' => $this->statusCode()],
        ];

        if ($this->parentSpanId !== null) {
            $span['parentSpanId'] = $this->parentSpanId;
        }

        if ($this->statusMessage !== null) {
            $span['status']['message'] = $this->statusMessage;
        }

        return $span;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function otlpAttributes(): array
    {
        $attributes = [];

        foreach ($this->attributes as $key => $value) {
            $attributes[] = [
                'key' => $key,
                'value' => match (true) {
                    is_bool($value) => ['boolValue' => $value],
                    is_int($value) => ['intValue' => (string) $value],
                    is_float($value) => ['doubleValue' => $value],
                    default => ['stringValue' => (string) $value],
                },
            ];
        }

        return $attributes;
    }

    private function statusCode(): int
    {
        return match ($this->status) {
            'OK' => 1,
            'ERROR' => 2,
            default => 0,
        };
    }

    private static function randomHex(int $bytes): string
    {
        return bin2hex(random_bytes($bytes));
    }
}
