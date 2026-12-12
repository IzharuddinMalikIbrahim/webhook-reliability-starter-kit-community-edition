<?php

namespace App\Http\Controllers;

use App\Enums\WebhookEventStatus;
use App\Models\Source;
use App\Models\WebhookEvent;
use App\Services\WebhookReplayService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BulkReplayController extends Controller
{
    public function create(Request $request): View
    {
        $filters = $this->filters($request);
        $events = $this->query($filters)->limit($filters['limit'])->get();

        return view('events.bulk-replay', [
            'events' => $events,
            'sources' => Source::query()->orderBy('name')->get(['id', 'name']),
            'eventTypes' => WebhookEvent::query()->distinct()->orderBy('event_type')->pluck('event_type'),
            'filters' => $filters,
        ]);
    }

    public function store(Request $request, WebhookReplayService $replay): RedirectResponse
    {
        $filters = $this->filters($request);

        $eventIds = collect($request->input('event_ids', []))
            ->filter()
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values();

        $events = $eventIds->isNotEmpty()
            ? WebhookEvent::query()->whereIn('id', $eventIds)->get()
            : $this->query($filters)->limit($filters['limit'])->get();

        if ($events->isEmpty()) {
            return back()->with('status', 'No events matched the replay selection.');
        }

        $result = $replay->replayMany($events);

        return redirect()
            ->route('events.index')
            ->with('status', $result['events'] > 0
                ? "Replayed {$result['events']} event(s) and queued {$result['deliveries']} delivery(ies)."
                : 'No active endpoints subscribe to the selected event types.');
    }

    /**
     * @return array<string, mixed>
     */
    private function filters(Request $request): array
    {
        return [
            'q' => trim((string) $request->string('q')->toString()),
            'source' => $request->input('source'),
            'type' => trim((string) $request->string('type')->toString()),
            'status' => trim((string) $request->string('status')->toString()),
            'simulated' => $request->boolean('simulated'),
            'from' => trim((string) $request->string('from')->toString()),
            'to' => trim((string) $request->string('to')->toString()),
            'limit' => min(500, max(1, (int) $request->input('limit', 100))),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<WebhookEvent>
     */
    private function query(array $filters): Builder
    {
        return WebhookEvent::query()
            ->with('source:id,name')
            ->withCount('deliveries')
            ->when($filters['q'] !== '', function (Builder $query) use ($filters): void {
                $search = '%'.$filters['q'].'%';
                $query->where(function (Builder $builder) use ($search): void {
                    $builder->where('event_type', 'like', $search)
                        ->orWhere('uuid', 'like', $search)
                        ->orWhere('idempotency_key', 'like', $search);
                });
            })
            ->when(filled($filters['source']), fn (Builder $query) => $query->where('source_id', $filters['source']))
            ->when($filters['type'] !== '', fn (Builder $query) => $query->where('event_type', $filters['type']))
            ->when(in_array($filters['status'], WebhookEventStatus::values(), true), fn (Builder $query) => $query->where('status', $filters['status']))
            ->when($filters['simulated'], fn (Builder $query) => $query->where('is_simulated', true))
            ->when($filters['from'] !== '', fn (Builder $query) => $query->whereDate('created_at', '>=', $filters['from']))
            ->when($filters['to'] !== '', fn (Builder $query) => $query->whereDate('created_at', '<=', $filters['to']))
            ->latest();
    }
}
