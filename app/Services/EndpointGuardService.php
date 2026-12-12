<?php

namespace App\Services;

use App\Enums\CircuitState;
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
        if ($endpoint->circuit_state === CircuitState::Open) {
            if ($endpoint->isCoolingDown()) {
                return [
                    'reason' => 'circuit_open',
                    'retry_after' => max(1, $endpoint->cooldownRemainingSeconds()),
                ];
            }

            $endpoint->forceFill(['circuit_state' => CircuitState::HalfOpen])->save();
        }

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

    public function recordSuccess(Endpoint $endpoint): void
    {
        $endpoint->forceFill([
            'circuit_state' => CircuitState::Closed,
            'consecutive_failures' => 0,
            'circuit_opened_at' => null,
            'cooldown_until' => null,
        ])->save();
    }

    public function recordFailure(Endpoint $endpoint): void
    {
        $failures = (int) $endpoint->consecutive_failures + 1;
        $threshold = max(1, (int) $endpoint->circuit_failure_threshold);

        $attributes = ['consecutive_failures' => $failures];

        if ($failures >= $threshold) {
            $cooldown = max(1, (int) $endpoint->circuit_cooldown_seconds);
            $attributes['circuit_state'] = CircuitState::Open;
            $attributes['circuit_opened_at'] = now();
            $attributes['cooldown_until'] = now()->addSeconds($cooldown);
        }

        $endpoint->forceFill($attributes)->save();
    }

    public function reset(Endpoint $endpoint): void
    {
        $endpoint->forceFill([
            'circuit_state' => CircuitState::Closed,
            'consecutive_failures' => 0,
            'circuit_opened_at' => null,
            'cooldown_until' => null,
        ])->save();
    }

    public function concurrentRequests(Endpoint $endpoint): int
    {
        return $this->queues->endpointInFlightCount($endpoint);
    }
}
