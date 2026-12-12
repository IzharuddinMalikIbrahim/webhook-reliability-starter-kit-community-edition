<?php

namespace App\Http\Controllers;

use App\Services\QueueControlService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class QueueController extends Controller
{
    public function __construct(private readonly QueueControlService $queues) {}

    public function index(): View
    {
        return view('queue.index', [
            'overview' => $this->queues->queueOverview(),
            'workers' => $this->queues->activeWorkers(),
            'stats' => [
                'pending_jobs' => $this->queues->jobsPendingCount(),
                'reserved_jobs' => $this->queues->jobsReservedCount(),
                'failed_jobs' => $this->queues->failedJobsCount(),
                'in_flight' => $this->queues->globalInFlightCount(),
                'max_concurrency' => $this->queues->maxConcurrentDeliveries(),
            ],
        ]);
    }

    public function pause(Request $request): RedirectResponse
    {
        $queue = $this->queueFrom($request);
        $this->queues->setPaused($queue, true);

        return back()->with('status', $this->queueLabel($queue).' paused. New deliveries will be deferred.');
    }

    public function resume(Request $request): RedirectResponse
    {
        $queue = $this->queueFrom($request);
        $this->queues->setPaused($queue, false);

        return back()->with('status', $this->queueLabel($queue).' resumed.');
    }

    public function concurrency(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'max_concurrency' => ['required', 'integer', 'min:1', 'max:500'],
        ]);

        $this->queues->setGlobalConcurrency((int) $validated['max_concurrency']);

        return back()->with('status', 'Global delivery concurrency updated to '.$validated['max_concurrency'].'.');
    }

    public function recover(): RedirectResponse
    {
        $recovered = $this->queues->recoverStaleDeliveries(200);

        return back()->with('status', $recovered > 0
            ? "Recovered {$recovered} stale deliverie(s) stuck in progress."
            : 'No stale deliveries were found.');
    }

    private function queueFrom(Request $request): string
    {
        $validated = $request->validate([
            'queue' => ['required', 'string', 'max:64'],
        ]);

        return $validated['queue'];
    }

    private function queueLabel(string $queue): string
    {
        return $queue === QueueControlService::GLOBAL_QUEUE ? 'All webhook queues' : $queue;
    }
}
