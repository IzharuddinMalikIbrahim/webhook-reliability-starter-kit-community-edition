<?php

namespace HookRelay\Sdk\Laravel;

use Closure;
use HookRelay\Sdk\IdempotencyStore;
use HookRelay\Sdk\WebhookHandler;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureHookRelayIdempotency
{
    public function __construct(
        private readonly IdempotencyStore $store,
        private readonly int $ttlSeconds = 86400,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $headers = WebhookHandler::normalizeHeaders($request->headers->all());
        $payload = json_decode($request->getContent(), true);
        $payload = is_array($payload) ? $payload : [];
        $key = WebhookHandler::resolveIdempotencyKey($headers, $payload);

        if ($this->store->has($key)) {
            return response()->json([
                'received' => true,
                'duplicate' => true,
                'event_id' => $key,
            ], 200);
        }

        $this->store->put($key, time() + $this->ttlSeconds);

        return $next($request);
    }
}
