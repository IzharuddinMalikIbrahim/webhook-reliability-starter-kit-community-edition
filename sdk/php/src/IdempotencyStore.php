<?php

namespace HookRelay\Sdk;

interface IdempotencyStore
{
    public function has(string $key): bool;

    public function put(string $key, int $expiresAt): void;
}
