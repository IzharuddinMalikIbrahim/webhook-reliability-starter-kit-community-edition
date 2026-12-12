<?php

namespace App\Http\Controllers;

use App\Enums\DeliveryStatus;
use App\Models\Delivery;
use App\Models\DeliveryAttempt;
use App\Services\WebhookReplayService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class MonitoringController extends Controller
{
    public function index(): View
    {
        $failedDeliveries = Delivery::query()
            ->failed()
            ->with([
                'event:id,uuid,event_type,source_id',
                'event.source:id,name',
                'endpoint:id,name,url',
                'latestAttempt',
            ])
            ->latest('exhausted_at')
            ->paginate(10);

        $scheduledRetries = Delivery::query()
            ->pending()
            ->whereNotNull('next_attempt_at')
            ->with([
                'event:id,uuid,event_type,source_id',
                'event.source:id,name',
                'endpoint:id,name',
            ])
            ->orderBy('next_attempt_at')
            ->limit(8)
            ->get();

        $stats = [
            'failed' => Delivery::query()->failed()->count(),
            'scheduled_retries' => Delivery::query()->pending()->whereNotNull('next_attempt_at')->count(),
            'succeeded_today' => Delivery::query()
                ->where('status', DeliveryStatus::Succeeded)
                ->whereDate('succeeded_at', today())
                ->count(),
            'avg_attempts' => round((float) Delivery::query()->avg('attempt_count'), 1),
            'oldest_failure' => Delivery::query()->failed()->min('exhausted_at'),
            'last_attempt' => DeliveryAttempt::query()->max('attempted_at'),
        ];

        return view('monitoring.index', compact('failedDeliveries', 'scheduledRetries', 'stats'));
    }

    public function retryAll(WebhookReplayService $replay): RedirectResponse
    {
        $retried = 0;

        Delivery::query()
            ->failed()
            ->with('event')
            ->chunkById(100, function ($deliveries) use ($replay, &$retried): void {
                foreach ($deliveries as $delivery) {
                    if ($replay->retryDelivery($delivery)) {
                        $retried++;
                    }
                }
            });

        return back()->with('status', $retried > 0
            ? "Queued {$retried} failed deliveries for another attempt."
            : 'There are no failed deliveries to retry.');
    }
}
