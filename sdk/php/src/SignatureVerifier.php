<?php

namespace ReliaHook\Sdk;

class SignatureVerifier
{
    public function sign(string $payload, string $secret, ?int $timestamp = null): string
    {
        $timestamp ??= time();
        $digest = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);

        return 't='.$timestamp.',v1='.$digest;
    }

    public function verify(string $payload, string $secret, ?string $signature, int $toleranceSeconds = 300, ?int $now = null): bool
    {
        $signature = trim((string) $signature);

        if ($signature === '' || $secret === '') {
            return false;
        }

        $now ??= time();
        $timestamp = $this->extractTimestamp($signature);
        $digests = $this->extractDigests($signature);

        if ($timestamp !== null && abs($now - $timestamp) > $toleranceSeconds) {
            return false;
        }

        $signedPayload = $timestamp !== null ? $timestamp.'.'.$payload : $payload;
        $expected = hash_hmac('sha256', $signedPayload, $secret);

        foreach ($digests as $digest) {
            if (hash_equals($expected, $digest)) {
                return true;
            }
        }

        return false;
    }

    private function extractTimestamp(string $signature): ?int
    {
        if (! preg_match('/(?:^|,)\s*t=(\d+)/', $signature, $matches)) {
            return null;
        }

        return (int) $matches[1];
    }

    /**
     * @return list<string>
     */
    private function extractDigests(string $signature): array
    {
        $digests = [];

        if (preg_match_all('/(?:^|,)\s*v1=([a-f0-9]{64})/i', $signature, $matches)) {
            $digests = $matches[1];
        }

        if (preg_match('/^sha256=([a-f0-9]{64})$/i', $signature, $matches)) {
            $digests[] = $matches[1];
        }

        if (preg_match('/^[a-f0-9]{64}$/i', $signature)) {
            $digests[] = $signature;
        }

        return array_values(array_unique(array_map('strtolower', $digests)));
    }
}
