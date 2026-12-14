<?php

namespace App\Http\Controllers;

use App\Enums\DeadLetterErrorType;
use App\Models\DeadLetterEntry;
use App\Models\Endpoint;
use App\Models\Source;
use App\Services\DeadLetterService;
use App\Services\WebhookReplayService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DeadLetterController extends Controller
{
    public function index(Request $request): View
    {
        $entries = $this->filtered($request)
            ->with(['delivery:id,uuid,status', 'endpoint:id,name', 'source:id,name'])
            ->latest('failed_at')
            ->paginate(15)
            ->withQueryString();

        $stats = [
            'open' => DeadLetterEntry::query()->open()->count(),
            'retried_today' => DeadLetterEntry::query()
                ->whereNotNull('requeued_at')
                ->whereDate('requeued_at', today())
                ->count(),
            'resolved' => DeadLetterEntry::query()->whereNotNull('resolved_at')->count(),
            'total' => DeadLetterEntry::query()->count(),
        ];

        $endpoints = Endpoint::query()
            ->whereIn('id', DeadLetterEntry::query()->select('endpoint_id')->whereNotNull('endpoint_id'))
            ->orderBy('name')
            ->get(['id', 'name']);

        $sources = Source::query()
            ->whereIn('id', DeadLetterEntry::query()->select('source_id')->whereNotNull('source_id'))
            ->orderBy('name')
            ->get(['id', 'name']);

        return view('dead-letters.index', [
            'entries' => $entries,
            'stats' => $stats,
            'endpoints' => $endpoints,
            'sources' => $sources,
            'errorTypes' => DeadLetterErrorType::cases(),
            'errorType' => $request->string('error_type')->toString(),
            'state' => $request->string('state')->toString() ?: 'open',
        ]);
    }

    public function show(DeadLetterEntry $deadLetter): View
    {
        $deadLetter->load(['delivery.attempts', 'event.source', 'endpoint', 'source']);

        return view('dead-letters.show', compact('deadLetter'));
    }

    public function retry(DeadLetterEntry $deadLetter, WebhookReplayService $replay, DeadLetterService $deadLetters): RedirectResponse
    {
        $delivery = $deadLetter->delivery;

        if ($delivery === null || ! $replay->retryDelivery($delivery)) {
            return back()->withErrors([
                'dead_letter' => 'This delivery is already queued or no longer exists.',
            ]);
        }

        $deadLetters->markRequeued($deadLetter);

        return back()->with('status', 'Dead letter queued for another delivery attempt.');
    }

    public function bulkRetry(Request $request, WebhookReplayService $replay, DeadLetterService $deadLetters): RedirectResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $requeued = 0;

        DeadLetterEntry::query()
            ->whereKey($validated['ids'])
            ->open()
            ->with('delivery')
            ->get()
            ->each(function (DeadLetterEntry $entry) use ($replay, $deadLetters, &$requeued): void {
                if ($entry->delivery === null || ! $replay->retryDelivery($entry->delivery)) {
                    return;
                }

                $deadLetters->markRequeued($entry);
                $requeued++;
            });

        return back()->with('status', $requeued > 0
            ? "Requeued {$requeued} dead letter(s)."
            : 'No dead letters were eligible for a retry.');
    }

    public function resolve(DeadLetterEntry $deadLetter, DeadLetterService $deadLetters): RedirectResponse
    {
        $deadLetters->resolve($deadLetter);

        return back()->with('status', 'Dead letter marked as resolved.');
    }

    public function export(Request $request): StreamedResponse
    {
        $filename = 'reliahook-dead-letters-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($request): void {
            $output = fopen('php://output', 'w');

            fputcsv($output, [
                'uuid',
                'event_type',
                'source',
                'endpoint',
                'error_type',
                'error_message',
                'response_status',
                'attempt_count',
                'retry_count',
                'failed_at',
                'requeued_at',
                'resolved_at',
            ]);

            foreach ($this->filtered($request)->orderByDesc('failed_at')->cursor() as $entry) {
                fputcsv($output, [
                    $entry->uuid,
                    $entry->event_type,
                    $entry->source_name,
                    $entry->endpoint_name,
                    $entry->error_type->value,
                    $entry->error_message,
                    $entry->response_status,
                    $entry->attempt_count,
                    $entry->retry_count,
                    optional($entry->failed_at)->toIso8601String(),
                    optional($entry->requeued_at)->toIso8601String(),
                    optional($entry->resolved_at)->toIso8601String(),
                ]);
            }

            fclose($output);
        }, $filename, [
            'Content-Type' => 'text/csv',
        ]);
    }

    private function filtered(Request $request): Builder
    {
        $query = DeadLetterEntry::query();

        $state = $request->string('state')->toString() ?: 'open';

        if ($state === 'open') {
            $query->open();
        } elseif ($state === 'resolved') {
            $query->whereNotNull('resolved_at');
        }

        $errorType = $request->string('error_type')->toString();

        if (in_array($errorType, DeadLetterErrorType::values(), true)) {
            $query->where('error_type', $errorType);
        }

        if ($request->filled('endpoint')) {
            $query->where('endpoint_id', $request->integer('endpoint'));
        }

        if ($request->filled('source')) {
            $query->where('source_id', $request->integer('source'));
        }

        if ($request->filled('q')) {
            $search = '%'.$request->string('q')->trim()->toString().'%';
            $query->where(function (Builder $builder) use ($search): void {
                $builder->where('event_type', 'like', $search)
                    ->orWhere('endpoint_name', 'like', $search)
                    ->orWhere('source_name', 'like', $search)
                    ->orWhere('uuid', 'like', $search)
                    ->orWhere('error_message', 'like', $search);
            });
        }

        return $query;
    }
}
