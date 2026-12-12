<?php

namespace App\Http\Controllers;

use App\Enums\WebhookEventStatus;
use App\Models\Source;
use App\Models\WebhookEvent;
use App\Services\SensitiveDataMasker;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WebhookEventController extends Controller
{
    public function index(Request $request): View
    {
        $query = WebhookEvent::query()
            ->with('source:id,name,slug')
            ->withCount('deliveries')
            ->latest();

        $status = $request->string('status')->toString();

        if (in_array($status, WebhookEventStatus::values(), true)) {
            $query->where('status', $status);
        }

        if ($request->filled('source')) {
            $query->where('source_id', $request->integer('source'));
        }

        if ($request->filled('type')) {
            $query->where('event_type', $request->string('type')->toString());
        }

        if ($request->filled('q')) {
            $search = '%'.$request->string('q')->trim()->toString().'%';
            $query->where(function ($builder) use ($search): void {
                $builder->where('idempotency_key', 'like', $search)
                    ->orWhere('uuid', 'like', $search)
                    ->orWhere('event_type', 'like', $search);
            });
        }

        $events = $query->paginate(15)->withQueryString();

        $sources = Source::query()->orderBy('name')->get(['id', 'name']);
        $types = WebhookEvent::query()->distinct()->orderBy('event_type')->pluck('event_type');

        return view('events.index', compact('events', 'sources', 'types', 'status'));
    }

    public function show(WebhookEvent $event, SensitiveDataMasker $masker): View
    {
        $event->load([
            'source',
            'deliveries' => fn ($query) => $query->with(['endpoint', 'latestAttempt'])->orderBy('id'),
        ]);

        return view('events.show', [
            'event' => $event,
            'payloadPreview' => $masker->pretty($masker->maskPayload($event->payload)),
            'headersPreview' => $masker->pretty($masker->maskHeaders($event->headers ?? [])),
        ]);
    }
}
