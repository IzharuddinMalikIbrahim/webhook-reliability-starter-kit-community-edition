<?php

namespace App\Services;

use App\Enums\DeliveryStatus;
use App\Enums\QueuePriority;
use App\Jobs\DeliverWebhook;
use App\Models\Delivery;
use App\Models\Endpoint;
use App\Models\QueueControl;
use App\Models\QueueWorkerHeartbeat;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class QueueControlService
{
    public const GLOBAL_QUEUE = '*';

    public function isPaused(?string $queueName = null): bool
    {
        $names = [self::GLOBAL_QUEUE];

        if (filled($queueName)) {
            $names[] = $queueName;
        }

        return QueueControl::query()
            ->whereIn('queue_name', $names)
            ->where('is_paused', true)
            ->exists();
    }

    public function maxConcurrentDeliveries(): int
    {
        $configured = QueueControl::query()
            ->where('queue_name', self::GLOBAL_QUEUE)
            ->value('max_concurrency');

        return max(1, (int) ($configured ?? config('webhooks.queue.max_concurrent_deliveries', 25)));
    }

    public function backpressureDelay(): int
    {
        return max(1, (int) config('webhooks.queue.backpressure_delay_seconds', 5));
    }

    public function globalInFlightCount(): int
    {
        return Delivery::query()
            ->where('status', DeliveryStatus::Delivering)
            ->where('last_attempt_at', '>=', now()->subSeconds($this->staleSeconds()))
            ->count();
    }

    public function endpointInFlightCount(Endpoint $endpoint): int
    {
        return Delivery::query()
            ->where('endpoint_id', $endpoint->id)
            ->where('status', DeliveryStatus::Delivering)
            ->where('last_attempt_at', '>=', now()->subSeconds($this->staleSeconds()))
            ->count();
    }

    /**
     * @return array{reason: string, retry_after: int}|null
     */
    public function deferReason(Delivery $delivery): ?array
    {
        $queueName = $delivery->queueName();

        if ($this->isPaused($queueName)) {
            return [
                'reason' => 'workers_paused',
                'retry_after' => $this->backpressureDelay(),
            ];
        }

        if ($this->globalInFlightCount() >= $this->maxConcurrentDeliveries()) {
            return [
                'reason' => 'global_concurrency',
                'retry_after' => $this->backpressureDelay(),
            ];
        }

        return null;
    }

    public function heartbeat(string $queueName): void
    {
        $workerId = $this->workerId();

        $heartbeat = QueueWorkerHeartbeat::query()->firstOrNew([
            'worker_id' => $workerId,
        ]);

        if (! $heartbeat->exists) {
            $heartbeat->started_at = now();
            $heartbeat->jobs_processed = 0;
        }

        $heartbeat->queue_name = $queueName;
        $heartbeat->last_seen_at = now();
        $heartbeat->jobs_processed = (int) $heartbeat->jobs_processed + 1;
        $heartbeat->save();
    }

    public function workerId(): string
    {
        return gethostname().':'.getmypid();
    }

    /**
     * @return Collection<int, QueueWorkerHeartbeat>
     */
    public function activeWorkers(?int $seconds = null): Collection
    {
        $seconds ??= (int) config('webhooks.queue.worker_offline_seconds', 120);

        return QueueWorkerHeartbeat::query()
            ->where('last_seen_at', '>=', now()->subSeconds($seconds))
            ->orderByDesc('last_seen_at')
            ->get();
    }

    public function isWorkerOnline(QueueWorkerHeartbeat $heartbeat): bool
    {
        $threshold = (int) config('webhooks.queue.worker_offline_seconds', 120);

        return $heartbeat->last_seen_at !== null
            && $heartbeat->last_seen_at->gte(now()->subSeconds($threshold));
    }

    public function recoverStaleDeliveries(?int $limit = null): int
    {
        $limit = max(1, $limit ?? 100);
        $threshold = now()->subSeconds($this->staleSeconds());
        $recovered = 0;

        Delivery::query()
            ->where('status', DeliveryStatus::Delivering)
            ->where(function ($query) use ($threshold): void {
                $query->whereNull('last_attempt_at')
                    ->orWhere('last_attempt_at', '<', $threshold);
            })
            ->orderBy('id')
            ->limit($limit)
            ->get()
            ->each(function (Delivery $delivery) use (&$recovered): void {
                $delivery->forceFill([
                    'status' => DeliveryStatus::Pending,
                    'next_attempt_at' => now(),
                    'last_recovered_at' => now(),
                ])->save();

                DeliverWebhook::dispatch($delivery);
                $recovered++;
            });

        return $recovered;
    }

    public function setPaused(string $queueName, bool $paused): QueueControl
    {
        $control = $this->controlFor($queueName);
        $control->forceFill(['is_paused' => $paused])->save();

        return $control;
    }

    public function togglePaused(string $queueName): QueueControl
    {
        $control = $this->controlFor($queueName);

        return $this->setPaused($queueName, ! $control->is_paused);
    }

    public function setGlobalConcurrency(int $maxConcurrency): QueueControl
    {
        $control = $this->controlFor(self::GLOBAL_QUEUE);
        $control->forceFill(['max_concurrency' => max(1, $maxConcurrency)])->save();

        return $control;
    }

    public function controlFor(string $queueName): QueueControl
    {
        return QueueControl::query()->firstOrCreate(
            ['queue_name' => $queueName],
            ['is_paused' => false],
        );
    }

    /**
     * @return list<string>
     */
    public function queueNames(): array
    {
        $priorities = array_map(
            static fn (QueuePriority $priority): string => $priority->queueName(),
            QueuePriority::cases(),
        );

        $custom = Endpoint::query()
            ->whereNotNull('queue_name')
            ->pluck('queue_name')
            ->filter()
            ->all();

        return array_values(array_unique(array_merge(
            [self::GLOBAL_QUEUE],
            $priorities,
            $custom,
        )));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function queueOverview(): array
    {
        $jobRows = DB::table('jobs')
            ->selectRaw('queue, COUNT(*) as total, SUM(CASE WHEN reserved_at IS NOT NULL THEN 1 ELSE 0 END) as reserved')
            ->groupBy('queue')
            ->get()
            ->keyBy('queue');

        $failedJobs = DB::table('failed_jobs')->count();
        $controls = QueueControl::query()->get()->keyBy('queue_name');
        $workerHeartbeats = $this->activeWorkers();
        $endpointQueueCounts = Endpoint::query()
            ->get(['id', 'queue_name', 'queue_priority'])
            ->countBy(static fn (Endpoint $endpoint): string => $endpoint->queueName());

        $totalPending = (int) DB::table('jobs')->whereNull('reserved_at')->count();
        $totalReserved = (int) DB::table('jobs')->whereNotNull('reserved_at')->count();

        return array_map(function (string $queueName) use ($jobRows, $controls, $workerHeartbeats, $endpointQueueCounts, $failedJobs, $totalPending, $totalReserved): array {
            $isGlobal = $queueName === self::GLOBAL_QUEUE;
            $jobRow = $jobRows->get($queueName);
            $control = $controls->get($queueName);

            return [
                'queue' => $queueName,
                'is_global' => $isGlobal,
                'is_paused' => (bool) ($control?->is_paused ?? false),
                'max_concurrency' => $isGlobal
                    ? (int) ($control?->max_concurrency ?? config('webhooks.queue.max_concurrent_deliveries', 25))
                    : $control?->max_concurrency,
                'pending_jobs' => $isGlobal ? $totalPending : (int) ($jobRow->total ?? 0) - (int) ($jobRow->reserved ?? 0),
                'reserved_jobs' => $isGlobal ? $totalReserved : (int) ($jobRow->reserved ?? 0),
                'failed_jobs' => $isGlobal ? $failedJobs : 0,
                'endpoints' => $isGlobal ? (int) $endpointQueueCounts->sum() : (int) ($endpointQueueCounts[$queueName] ?? 0),
                'workers' => $workerHeartbeats->where('queue_name', $queueName)->count(),
            ];
        }, $this->queueNames());
    }

    public function staleSeconds(): int
    {
        return max(30, (int) config('webhooks.queue.stale_delivery_seconds', 300));
    }

    public function jobsPendingCount(): int
    {
        return DB::table('jobs')->whereNull('reserved_at')->count();
    }

    public function jobsReservedCount(): int
    {
        return DB::table('jobs')->whereNotNull('reserved_at')->count();
    }

    public function failedJobsCount(): int
    {
        return DB::table('failed_jobs')->count();
    }
}
