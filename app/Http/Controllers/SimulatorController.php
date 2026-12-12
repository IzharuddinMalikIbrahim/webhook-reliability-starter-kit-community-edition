<?php

namespace App\Http\Controllers;

use App\Http\Requests\SimulatorRequest;
use App\Models\Source;
use App\Models\WebhookEvent;
use App\Services\WebhookSimulatorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class SimulatorController extends Controller
{
    public function index(): View
    {
        $sources = Source::query()->orderBy('name')->get();

        $recent = WebhookEvent::query()
            ->where('is_simulated', true)
            ->with('source')
            ->withCount('deliveries')
            ->latest()
            ->limit(10)
            ->get();

        return view('simulator.index', [
            'sources' => $sources,
            'recent' => $recent,
            'demoPayload' => $this->demoPayload(),
        ]);
    }

    public function store(SimulatorRequest $request, WebhookSimulatorService $simulator): RedirectResponse
    {
        $validated = $request->validated();

        $source = Source::query()->findOrFail($validated['source_id']);
        $payload = json_decode((string) $validated['payload'], true);

        $result = $simulator->simulate(
            $source,
            (string) $validated['event_type'],
            is_array($payload) ? $payload : [],
            $validated['idempotency_key'] ?? null,
        );

        if ($result['duplicate']) {
            return redirect()
                ->route('events.show', $result['event'])
                ->with('status', 'Duplicate idempotency key detected. The original simulated event was returned without fan-out.');
        }

        return redirect()
            ->route('events.show', $result['event'])
            ->with('status', "Simulated event accepted and fanned out to {$result['deliveries']} endpoint(s).");
    }

    private function demoPayload(): string
    {
        return (string) json_encode([
            'event' => 'payment.success',
            'data' => [
                'transaction_id' => 'TRX-1001',
                'amount' => 150000,
                'currency' => 'IDR',
                'customer' => [
                    'email' => 'buyer@example.com',
                    'name' => 'Simulated Buyer',
                ],
            ],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    }
}
