<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreEndpointRequest;
use App\Http\Requests\UpdateEndpointRequest;
use App\Models\Endpoint;
use App\Services\EndpointHealthService;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Illuminate\View\View;

class EndpointController extends Controller
{
    public function index(EndpointHealthService $health): View
    {
        $endpoints = Endpoint::query()
            ->withCount([
                'deliveries',
                'deliveries as failed_deliveries_count' => fn ($query) => $query->where('status', 'failed'),
            ])
            ->orderBy('name')
            ->get();

        $scores = $health->all()->keyBy(static fn (array $row): int => $row['endpoint']->id);

        return view('endpoints.index', compact('endpoints', 'scores'));
    }

    public function create(): View
    {
        return view('endpoints.create');
    }

    public function store(StoreEndpointRequest $request): RedirectResponse
    {
        $organization = app(TenantContext::class)->organization();

        if ($organization !== null && $organization->max_endpoints !== null) {
            $existing = Endpoint::withoutGlobalScope('project')
                ->whereIn('project_id', $organization->projects()->pluck('id'))
                ->count();

            if ($existing >= $organization->max_endpoints) {
                return back()
                    ->withErrors(['name' => 'This organization reached its endpoint limit.'])
                    ->withInput();
            }
        }

        $data = $request->validated();
        $data['secret'] = filled($data['secret'] ?? null) ? $data['secret'] : 'whsec_'.Str::random(40);
        $data['event_types'] = $this->parseEventTypes($data['event_types'] ?? null);

        $endpoint = Endpoint::query()->create($data);

        return redirect()
            ->route('endpoints.index')
            ->with('status', 'Delivery endpoint created.');
    }

    public function show(Endpoint $endpoint, EndpointHealthService $health): View
    {
        $deliveries = $endpoint->deliveries()
            ->with(['event.source'])
            ->latest()
            ->paginate(15);

        $deliveryStats = $endpoint->deliveries()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return view('endpoints.show', [
            'endpoint' => $endpoint,
            'deliveries' => $deliveries,
            'deliveryStats' => $deliveryStats,
            'health' => $health->score($endpoint),
        ]);
    }

    public function edit(Endpoint $endpoint): View
    {
        return view('endpoints.edit', compact('endpoint'));
    }

    public function update(UpdateEndpointRequest $request, Endpoint $endpoint): RedirectResponse
    {
        $data = $request->validated();
        $data['event_types'] = $this->parseEventTypes($data['event_types'] ?? null);

        if (! filled($data['secret'] ?? null)) {
            unset($data['secret']);
        }

        $endpoint->update($data);

        return redirect()
            ->route('endpoints.index')
            ->with('status', 'Delivery endpoint updated.');
    }

    public function destroy(Endpoint $endpoint): RedirectResponse
    {
        $endpoint->delete();

        return redirect()
            ->route('endpoints.index')
            ->with('status', 'Delivery endpoint deleted.');
    }

    /**
     * @return list<string>|null
     */
    private function parseEventTypes(?string $eventTypes): ?array
    {
        if (blank($eventTypes)) {
            return null;
        }

        $parsed = preg_split('/[,\n]+/', $eventTypes) ?: [];

        $parsed = array_values(array_unique(array_filter(
            array_map(static fn (string $type): string => trim($type), $parsed),
            static fn (string $type): bool => $type !== '',
        )));

        return $parsed === [] ? null : $parsed;
    }
}
