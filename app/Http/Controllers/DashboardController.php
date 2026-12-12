<?php

namespace App\Http\Controllers;

use App\Enums\DeliveryStatus;
use App\Models\Delivery;
use App\Models\DeliveryAttempt;
use App\Models\Endpoint;
use App\Models\Source;
use App\Models\WebhookEvent;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $since = now()->subDays(6)->startOfDay();

        $deliveryCounts = Delivery::query()
            ->where('created_at', '>=', now()->subDays(7))
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $succeeded = (int) ($deliveryCounts[DeliveryStatus::Succeeded->value] ?? 0);
        $failed = (int) ($deliveryCounts[DeliveryStatus::Failed->value] ?? 0);
        $pending = (int) ($deliveryCounts[DeliveryStatus::Pending->value] ?? 0)
            + (int) ($deliveryCounts[DeliveryStatus::Delivering->value] ?? 0);

        $successRate = ($succeeded + $failed) > 0
            ? round(($succeeded / ($succeeded + $failed)) * 100, 1)
            : null;

        $eventsPerDay = WebhookEvent::query()
            ->where('created_at', '>=', $since)
            ->get(['created_at'])
            ->countBy(static fn (WebhookEvent $event): string => $event->created_at->toDateString());

        $failedPerDay = Delivery::query()
            ->where('status', DeliveryStatus::Failed)
            ->where('created_at', '>=', $since)
            ->get(['created_at'])
            ->countBy(static fn (Delivery $delivery): string => $delivery->created_at->toDateString());

        $chart = collect(range(6, 0))
            ->map(function (int $daysAgo) use ($eventsPerDay, $failedPerDay): array {
                $day = now()->subDays($daysAgo)->startOfDay();
                $key = $day->toDateString();

                return [
                    'label' => $day->format('D'),
                    'date' => $key,
                    'events' => (int) ($eventsPerDay[$key] ?? 0),
                    'failed' => (int) ($failedPerDay[$key] ?? 0),
                ];
            })
            ->values();

        $chartMax = max(1, (int) $chart->max(
            static fn (array $row): int => max($row['events'], $row['failed']),
        ));

        $recentEvents = WebhookEvent::query()
            ->with('source:id,name,slug')
            ->withCount('deliveries')
            ->latest()
            ->limit(8)
            ->get();

        $failedDeliveries = Delivery::query()
            ->failed()
            ->with(['event:id,uuid,event_type,source_id', 'event.source:id,name', 'endpoint:id,name'])
            ->latest('updated_at')
            ->limit(5)
            ->get();

        $stats = [
            'events_today' => WebhookEvent::query()->whereDate('created_at', today())->count(),
            'events_total' => WebhookEvent::query()->count(),
            'sources' => Source::query()->where('is_active', true)->count(),
            'endpoints' => Endpoint::query()->where('is_active', true)->count(),
            'succeeded' => $succeeded,
            'failed' => $failed,
            'pending' => $pending,
            'success_rate' => $successRate,
            'duplicates_blocked' => (int) WebhookEvent::query()->sum('duplicate_attempts'),
            'avg_duration_ms' => (int) round((float) DeliveryAttempt::query()
                ->where('attempted_at', '>=', now()->subDays(7))
                ->avg('duration_ms')),
        ];

        return view('dashboard', compact(
            'stats',
            'chart',
            'chartMax',
            'recentEvents',
            'failedDeliveries',
            'succeeded',
            'failed',
            'pending',
        ));
    }
}
