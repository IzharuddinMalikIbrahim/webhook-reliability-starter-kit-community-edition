<?php

namespace App\Services;

use App\Models\Endpoint;
use Illuminate\Support\Facades\RateLimiter;

class EndpointGuardService
{
    public function __construct(private readonly QueueControlService $queues) {}

    /**
     * Decide whether an outbound request may start right now.
     *
     * @return array{reason: string, retry_after: int}|null null means allowed.
     */
    public function inspect(Endpoint $endpoint): ?array
    {
        if ($this->concurrentRequests($endpoint) >= max(1, $endpoint->max_concurrent_requests)) {
            return [
                'reason' => 'endpoint_concurrency',
                'retry_after' => $this->queues->backpressureDelay(),
            ];
        }

        $rateKey = 'webhooks:endpoint-rps:'.$endpoint->id;
        $maxPerSecond = max(1, $endpoint->max_requests_per_second);

        if (RateLimiter::tooManyAttempts($rateKey, $maxPerSecond)) {
            return [
                'reason' => 'rate_limited',
                'retry_after' => 1,
            ];
        }

        RateLimiter::hit($rateKey, 1);

        return null;
    }

    public function concurrentRequests(Endpoint $endpoint): int
    {
        return $this->queues->endpointInFlightCount($endpoint);
    }
}
