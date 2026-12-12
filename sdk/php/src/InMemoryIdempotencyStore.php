<?php

namespace HookRelay\Sdk;

class InMemoryIdempotencyStore implements IdempotencyStore
{
    /** @var array<string, int> */
    private array $entries = [];

    public function __construct(private readonly int $ttlSeconds = 86400) {}

    public function has(string $key): bool
    {
        $expiresAt = $this->entries[$key] ?? null;

        if ($expiresAt === null) {
            return false;
        }

        if ($expiresAt <= time()) {
            unset($this->entries[$key]);

            return false;
        }

        return true;
    }

    public function put(string $key, int $expiresAt): void
    {
        $this->entries[$key] = max(time(), $expiresAt);
    }

    public function remember(string $key): bool
    {
        if ($this->has($key)) {
            return false;
        }

        $this->put($key, time() + $this->ttlSeconds);

        return true;
    }

    public function clear(): void
    {
        $this->entries = [];
    }
}
