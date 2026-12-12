<?php

namespace App\Services;

use Illuminate\Support\Str;

class SensitiveDataMasker
{
    public const MASK = '[masked]';

    /**
     * @param  array<string, mixed>  $headers
     * @return array<string, mixed>
     */
    public function maskHeaders(array $headers): array
    {
        $sensitive = array_map('strtolower', (array) config('webhooks.masking.headers', []));

        $masked = [];

        foreach ($headers as $name => $value) {
            $key = Str::lower((string) $name);

            $masked[$name] = in_array($key, $sensitive, true)
                ? self::MASK
                : $this->maskValueByPattern($value);
        }

        return $masked;
    }

    public function maskPayload(mixed $payload): mixed
    {
        if (is_array($payload)) {
            $masked = [];

            foreach ($payload as $key => $value) {
                $masked[$key] = $this->isSensitiveKey((string) $key)
                    ? self::MASK
                    : $this->maskPayload($value);
            }

            return $masked;
        }

        if (is_string($payload)) {
            return $this->maskValueByPattern($payload);
        }

        return $payload;
    }

    public function maskText(?string $text): ?string
    {
        if ($text === null || $text === '') {
            return $text;
        }

        $patterns = [
            '/(?<![A-Za-z0-9])whsec_[A-Za-z0-9_\-]+/' => 'whsec_'.self::MASK,
            '/(?<![A-Za-z0-9])sk_(?:live|test)_[A-Za-z0-9_\-]+/' => 'sk_'.self::MASK,
            '/(?<![A-Za-z0-9])pk_(?:live|test)_[A-Za-z0-9_\-]+/' => 'pk_'.self::MASK,
            '/Bearer\s+[A-Za-z0-9\-._~+\/]+=*/i' => 'Bearer '.self::MASK,
            '/((?:password|secret|token|api_key|apikey|authorization|cookie)=)[^&\s]+/i' => '$1'.self::MASK,
        ];

        return preg_replace(array_keys($patterns), array_values($patterns), $text) ?? $text;
    }

    public function maskJson(?string $json): ?string
    {
        if ($json === null || $json === '') {
            return $json;
        }

        $decoded = json_decode($json, true);

        if (! is_array($decoded)) {
            return $this->maskText($json);
        }

        return (string) json_encode($this->maskPayload($decoded), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function pretty(mixed $value): string
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);

            if (is_array($decoded)) {
                return (string) json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            }

            return $value;
        }

        return (string) json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @return array<string, mixed>
     */
    public function maskAttemptRequestHeaders(array $headers): array
    {
        return $this->maskHeaders($headers);
    }

    public function maskRawPayload(?string $rawPayload): ?string
    {
        if ($rawPayload === null || $rawPayload === '') {
            return $rawPayload;
        }

        $decoded = json_decode($rawPayload, true);

        if (! is_array($decoded)) {
            return $this->maskText($rawPayload);
        }

        return (string) json_encode($this->maskPayload($decoded), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private function isSensitiveKey(string $key): bool
    {
        $key = Str::lower($key);

        foreach ((array) config('webhooks.masking.keys', []) as $sensitive) {
            if ($sensitive !== '' && str_contains($key, Str::lower((string) $sensitive))) {
                return true;
            }
        }

        return false;
    }

    private function maskValueByPattern(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        foreach ((array) config('webhooks.masking.value_patterns', []) as $pattern) {
            if (is_string($pattern) && $pattern !== '' && preg_match($pattern, $value) === 1) {
                return self::MASK;
            }
        }

        return $this->maskText($value);
    }

    /**
     * Return a short list of keys that will be masked, useful for the UI.
     *
     * @return list<string>
     */
    public function maskedKeys(): array
    {
        return array_values(array_unique(array_map('strval', (array) config('webhooks.masking.keys', []))));
    }

    /**
     * @param  array<string, mixed>  $headers
     * @return list<string>
     */
    public function sensitiveHeaderNames(array $headers): array
    {
        $sensitive = array_map('strtolower', (array) config('webhooks.masking.headers', []));

        return array_values(array_filter(
            array_keys($headers),
            static fn (string $name): bool => in_array(Str::lower($name), $sensitive, true),
        ));
    }
}
