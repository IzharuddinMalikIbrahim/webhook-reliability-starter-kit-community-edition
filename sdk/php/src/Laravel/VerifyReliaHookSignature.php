<?php

namespace ReliaHook\Sdk\Laravel;

use Closure;
use ReliaHook\Sdk\SignatureVerifier;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyReliaHookSignature
{
    public function __construct(
        private readonly SignatureVerifier $verifier,
        private readonly string $secret,
        private readonly int $toleranceSeconds = 300,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $signature = $request->header('X-Webhook-Signature');

        if (! $this->verifier->verify($request->getContent(), $this->secret, $signature, $this->toleranceSeconds)) {
            return response()->json(['error' => 'Invalid webhook signature'], 401);
        }

        return $next($request);
    }
}
