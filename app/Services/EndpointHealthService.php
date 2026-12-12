<?php

namespace App\Services;

use App\Enums\CircuitState;
use App\Enums\DeliveryStatus;
use App\Models\DeadLetterEntry;
use App\Models\Delivery;
use App\Models\DeliveryAttempt;
use App\Models\Endpoint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class EndpointHealthService
{
    public function __construct(private readonly HealthMetricsService $metrics) {}

    /**
     * @return array<string, mixed>
     */
    public function score(Endpoint $endpoint, ?string $window = null): array
    {
        $start = $this->start($window);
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

        $attempts = DeliveryAttempt::query()
            ->where('attempted_at', '>=', $start)
            ->whereHas('delivery', static fn ($query) => $query->where('endpoint_id', $endpoint->id));

        $durations = (clone $attempts)
            ->pluck('duration_ms')
            ->filter()
            ->map(static fn ($duration): int => (int) $duration)
            ->values();

        $attempted = (int) (clone $deliveries)->where('attempt_count', '>', 0)->count();
        $retried = (int) (clone $deliveries)->where('attempt_count', '>', 1)->count();
        $retryRate = $attempted > 0 ? ($retried / $attempted) * 100 : 0.0;
        $successRate = $finished > 0 ? ($succeeded / $finished) * 100 : null;
        $p95 = $this->metrics->percentile($durations->all(), 0.95);

        $openDeadLetters = DeadLetterEntry::query()
            ->where('endpoint_id', $endpoint->id)
            ->whereNull('resolved_at')
            ->count();

        $factors = [
            'success_rate' => $this->factor(
                $successRate ?? 100.0,
                (int) config('webhooks.health_scoring.weights.success_rate', 45),
                'Success rate',
                $successRate !== null ? number_format($successRate, 1).'%' : 'No finished deliveries',
            ),
            'latency' => $this->factor(
                $this->latencyScore($p95),
                (int) config('webhooks.health_scoring.weights.latency', 20),
                'P95 latency',
                number_format($p95).' ms',
            ),
            'circuit' => $this->factor(
                $this->circuitScore($endpoint),
                (int) config('webhooks.health_scoring.weights.circuit', 15),
                'Circuit',
                $endpoint->circuit_state?->value ?? 'closed',
            ),
            'dead_letters' => $this->factor(
                max(0, 100 - ($openDeadLetters * 20)),
                (int) config('webhooks.health_scoring.weights.dead_letters', 10),
                'Open dead letters',
                (string) $openDeadLetters,
            ),
            'retries' => $this->factor(
                max(0, 100 - $retryRate),
                (int) config('webhooks.health_scoring.weights.retries', 10),
                'Retry rate',
                number_format($retryRate, 1).'%',
            ),
        ];

        $score = (int) round(array_sum(array_map(
            static fn (array $factor): float => $factor['score'] * ($factor['weight'] / 100),
            $factors,
        )));

        return [
            'endpoint' => $endpoint,
            'score' => max(0, min(100, $score)),
            'grade' => $this->grade($score),
            'factors' => $factors,
            'success_rate' => $successRate,
            'p95_latency_ms' => $p95,
            'retry_rate' => round($retryRate, 1),
            'open_dead_letters' => $openDeadLetters,
            'finished_deliveries' => $finished,
            'computed_at' => now(),
            'window' => $window ?? (string) config('webhooks.health_scoring.window', '24h'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function persist(Endpoint $endpoint, ?string $window = null): array
    {
        $health = $this->score($endpoint, $window);

        $endpoint->forceFill([
            'health_score' => $health['score'],
            'health_grade' => $health['grade'],
            'health_scored_at' => $health['computed_at'],
        ])->saveQuietly();

        return $health;
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function all(?string $window = null): Collection
    {
        return Endpoint::query()
            ->orderBy('name')
            ->get()
            ->map(fn (Endpoint $endpoint): array => $this->score($endpoint, $window));
    }

    public function start(?string $window = null): Carbon
    {
        return $this->metrics->windowStart($window ?? (string) config('webhooks.health_scoring.window', '24h'));
    }

    public function grade(int $score): string
    {
        return match (true) {
            $score >= 90 => 'healthy',
            $score >= 75 => 'good',
            $score >= 60 => 'degraded',
            default => 'critical',
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function gradeMeta(?string $grade): array
    {
        return match ($grade) {
            'healthy' => ['label' => 'Healthy', 'classes' => 'bg-emerald-400/10 text-emerald-300 ring-emerald-400/20'],
            'good' => ['label' => 'Good', 'classes' => 'bg-sky-400/10 text-sky-300 ring-sky-400/20'],
            'degraded' => ['label' => 'Degraded', 'classes' => 'bg-amber-400/10 text-amber-300 ring-amber-400/20'],
            'critical' => ['label' => 'Critical', 'classes' => 'bg-rose-400/10 text-rose-300 ring-rose-400/20'],
            default => ['label' => 'Unknown', 'classes' => 'bg-slate-400/10 text-slate-300 ring-slate-400/20'],
        };
    }

    /**
     * @return array{score: int, weight: int, label: string, detail: string}
     */
    private function factor(float $value, int $weight, string $label, string $detail): array
    {
        return [
            'score' => (int) round(max(0, min(100, $value))),
            'weight' => $weight,
            'label' => $label,
            'detail' => $detail,
        ];
    }

    private function latencyScore(int $p95): float
    {
        $target = max(1, (int) config('webhooks.health_scoring.latency_target_ms', 500));
        $ceiling = max($target + 1, (int) config('webhooks.health_scoring.latency_ceiling_ms', 5000));

        if ($p95 <= $target) {
            return 100.0;
        }

        if ($p95 >= $ceiling) {
            return 0.0;
        }

        return (($ceiling - $p95) / ($ceiling - $target)) * 100;
    }

    private function circuitScore(Endpoint $endpoint): float
    {
        return match ($endpoint->circuit_state) {
            CircuitState::Open => 0.0,
            CircuitState::HalfOpen => 50.0,
            default => 100.0,
        };
    }
}
