<?php

namespace App\Services;

use App\Enums\CircuitState;
use App\Enums\DeliveryStatus;
use App\Enums\WebhookEventStatus;
use App\Models\Delivery;
use App\Models\DeliveryAttempt;
use App\Models\Endpoint;
use App\Models\WebhookEvent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class HealthMetricsService
{
    public function __construct(private readonly QueueControlService $queues) {}

    /**
     * @return array<string, mixed>
     */
    public function forWindow(string $window = '24h'): array
    {
        $window = array_key_exists($window, $this->windows()) ? $window : '24h';
        $start = $this->windowStart($window);
        $deliveries = Delivery::query()->where('created_at', '>=', $start);

        $counts = (clone $deliveries)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $succeeded = (int) ($counts[DeliveryStatus::Succeeded->value] ?? 0);
        $failed = (int) ($counts[DeliveryStatus::Failed->value] ?? 0);
        $pending = (int) ($counts[DeliveryStatus::Pending->value] ?? 0)
            + (int) ($counts[DeliveryStatus::Delivering->value] ?? 0);
        $total = (int) $counts->sum();
        $finished = $succeeded + $failed;

        $attempts = DeliveryAttempt::query()
            ->where('attempted_at', '>=', $start)
            ->get(['attempted_at', 'duration_ms', 'successful']);

        $durations = $attempts->pluck('duration_ms')->filter()->map(static fn ($duration): int => (int) $duration)->values();
        $attemptedDeliveries = (int) (clone $deliveries)->where('attempt_count', '>', 0)->count();
        $retriedDeliveries = (int) (clone $deliveries)->where('attempt_count', '>', 1)->count();

        return [
            'window' => $window,
            'window_label' => $this->windows()[$window],
            'start' => $start,
            'total_deliveries' => $total,
            'succeeded' => $succeeded,
            'failed' => $failed,
            'pending' => $pending,
            'success_rate' => $finished > 0 ? round(($succeeded / $finished) * 100, 1) : null,
            'failed_rate' => $finished > 0 ? round(($failed / $finished) * 100, 1) : null,
            'avg_latency_ms' => $durations->isEmpty() ? 0 : (int) round($durations->avg()),
            'p95_latency_ms' => $this->percentile($durations->all(), 0.95),
            'p99_latency_ms' => $this->percentile($durations->all(), 0.99),
            'total_attempts' => $attempts->count(),
            'retry_rate' => $attemptedDeliveries > 0 ? round(($retriedDeliveries / $attemptedDeliveries) * 100, 1) : 0.0,
            'retried_deliveries' => $retriedDeliveries,
            'pending_events' => WebhookEvent::query()->where('status', WebhookEventStatus::Processing)->count(),
            'in_flight' => $this->queues->globalInFlightCount(),
            'queue_depth' => $this->queues->jobsPendingCount(),
            'workers_online' => $this->queues->activeWorkers()->count(),
            'open_circuits' => Endpoint::query()->where('circuit_state', CircuitState::Open->value)->count(),
            'timeline' => $this->timeline($start, $window, $attempts),
            'endpoints' => $this->endpointHealth($start),
            'generated_at' => now(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function windows(): array
    {
        return [
            '1h' => 'Last hour',
            '24h' => 'Last 24 hours',
            '7d' => 'Last 7 days',
            '30d' => 'Last 30 days',
        ];
    }

    public function windowStart(string $window): Carbon
    {
        return match ($window) {
            '1h' => now()->subHour(),
            '7d' => now()->subDays(7),
            '30d' => now()->subDays(30),
            default => now()->subDay(),
        };
    }

    /**
     * @param  list<int>  $values
     */
    public function percentile(array $values, float $percentile): int
    {
        if ($values === []) {
            return 0;
        }

        sort($values, SORT_NUMERIC);

        $index = (count($values) - 1) * $percentile;
        $lower = (int) floor($index);
        $upper = (int) ceil($index);

        if ($lower === $upper) {
            return (int) $values[$lower];
        }

        $weight = $index - $lower;

        return (int) round(($values[$lower] * (1 - $weight)) + ($values[$upper] * $weight));
    }

    /**
     * @param  Collection<int, DeliveryAttempt>  $attempts
     * @return array<int, array<string, mixed>>
     */
    private function timeline(Carbon $start, string $window, $attempts): array
    {
        $totalSeconds = max(60, $start->diffInSeconds(now()));
        $bucketSeconds = max(60, (int) ceil($totalSeconds / 12));
        $buckets = [];

        for ($index = 0; $index < 12; $index++) {
            $bucketStart = $start->copy()->addSeconds($index * $bucketSeconds);
            $buckets[] = [
                'label' => in_array($window, ['1h', '24h'], true)
                    ? $bucketStart->format('H:i')
                    : $bucketStart->format('M j'),
                'succeeded' => 0,
                'failed' => 0,
            ];
        }

        foreach ($attempts as $attempt) {
            $offset = max(0, $attempt->attempted_at->getTimestamp() - $start->getTimestamp());
            $index = min(11, (int) floor($offset / $bucketSeconds));

            if ($attempt->successful) {
                $buckets[$index]['succeeded']++;
            } else {
                $buckets[$index]['failed']++;
            }
        }

        return $buckets;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function endpointHealth(Carbon $start): array
    {
        return Endpoint::query()
            ->orderBy('name')
            ->get()
            ->map(function (Endpoint $endpoint) use ($start): array {
                $deliveries = Delivery::query()
                    ->where('endpoint_id', $endpoint->id)
                    ->where('created_at', '>=', $start);

                $counts = (clone $deliveries)
                    ->selectRaw('status, COUNT(*) as total')
                    ->groupBy('status')
                    ->pluck('total', 'status');

                $succeeded = (int) ($counts[DeliveryStatus::Succeeded->value] ?? 0);
                $failed = (int) ($counts[DeliveryStatus::Failed->value] ?? 0);
                $finished = $succeeded + $failed;

                $durations = DeliveryAttempt::query()
                    ->where('attempted_at', '>=', $start)
                    ->whereHas('delivery', static fn ($query) => $query->where('endpoint_id', $endpoint->id))
                    ->pluck('duration_ms')
                    ->filter()
                    ->map(static fn ($duration): int => (int) $duration)
                    ->values();

                return [
                    'endpoint' => $endpoint,
                    'succeeded' => $succeeded,
                    'failed' => $failed,
                    'success_rate' => $finished > 0 ? round(($succeeded / $finished) * 100, 1) : null,
                    'avg_latency_ms' => $durations->isEmpty() ? 0 : (int) round($durations->avg()),
                    'p95_latency_ms' => $this->percentile($durations->all(), 0.95),
                    'circuit_state' => $endpoint->circuit_state,
                    'cooldown_remaining' => $endpoint->cooldownRemainingSeconds(),
                    'queue' => $endpoint->queueName(),
                    'health_score' => $endpoint->health_score,
                    'health_grade' => $endpoint->health_grade,
                ];
            })
            ->all();
    }
}
