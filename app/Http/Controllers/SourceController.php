<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreSourceRequest;
use App\Http\Requests\UpdateSourceRequest;
use App\Models\Endpoint;
use App\Models\Source;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Illuminate\View\View;

class SourceController extends Controller
{
    public function index(): View
    {
        $sources = Source::query()
            ->withCount([
                'events',
                'events as duplicate_events_count' => fn ($query) => $query->where('duplicate_attempts', '>', 0),
            ])
            ->orderBy('name')
            ->get();

        return view('sources.index', compact('sources'));
    }

    public function create(): View
    {
        return view('sources.create');
    }

    public function store(StoreSourceRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['secret'] = filled($data['secret'] ?? null) ? $data['secret'] : 'whsec_'.Str::random(40);
        $data['slug'] = filled($data['slug'] ?? null)
            ? $data['slug']
            : Source::generateUniqueSlug($data['name']);

        $source = Source::query()->create($data);

        return redirect()
            ->route('sources.show', $source)
            ->with('status', 'Webhook source created. Use the signing secret on your provider.');
    }

    public function show(Source $source): View
    {
        $source->loadCount([
            'events',
            'events as duplicate_events_count' => fn ($query) => $query->where('duplicate_attempts', '>', 0),
        ]);

        $events = $source->events()
            ->withCount('deliveries')
            ->latest()
            ->paginate(10);

        $endpoints = Endpoint::query()
            ->active()
            ->orderBy('name')
            ->get();

        $demoPayload = (string) json_encode([
            'id' => 'evt_'.Str::lower(Str::random(12)),
            'type' => 'order.created',
            'created_at' => now()->toIso8601String(),
            'data' => [
                'order_id' => 'ord_1042',
                'amount' => 128000,
                'currency' => 'IDR',
                'customer' => ['email' => 'buyer@example.com'],
            ],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        return view('sources.show', compact('source', 'events', 'endpoints', 'demoPayload'));
    }

    public function edit(Source $source): View
    {
        return view('sources.edit', compact('source'));
    }

    public function update(UpdateSourceRequest $request, Source $source): RedirectResponse
    {
        $data = $request->validated();
        $data['slug'] = filled($data['slug'] ?? null) ? $data['slug'] : $source->slug;

        if (! filled($data['secret'] ?? null)) {
            unset($data['secret']);
        }

        $source->update($data);

        return redirect()
            ->route('sources.show', $source)
            ->with('status', 'Webhook source updated.');
    }

    public function destroy(Source $source): RedirectResponse
    {
        $source->delete();

        return redirect()
            ->route('sources.index')
            ->with('status', 'Webhook source deleted. Historic events are kept without a source.');
    }
}
