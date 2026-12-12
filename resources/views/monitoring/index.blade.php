<x-layouts.app title="Monitoring">
    <x-ui.page-header
        eyebrow="Monitor"
        title="Failed webhook monitoring"
        description="Investigate exhausted deliveries, inspect the retry schedule, and requeue failed work."
    >
        <form method="POST" action="{{ route('monitoring.retry-all') }}" onsubmit="return confirm('Queue every failed delivery for another attempt?')">
            @csrf
            <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-indigo-500 px-3.5 py-2 text-sm font-semibold text-white shadow-lg shadow-indigo-900/30 transition hover:bg-indigo-400">
                <x-ui.icon name="refresh" class="size-4" />
                Retry all failed
            </button>
        </form>
        <a href="{{ route('deliveries.index', ['status' => 'failed']) }}" class="inline-flex items-center gap-2 rounded-xl border border-white/10 px-3.5 py-2 text-sm font-medium text-slate-300 transition hover:border-white/20 hover:text-white">
            Delivery table
        </a>
        <a href="{{ route('dead-letters.index') }}" class="inline-flex items-center gap-2 rounded-xl border border-white/10 px-3.5 py-2 text-sm font-medium text-slate-300 transition hover:border-white/20 hover:text-white">
            <x-ui.icon name="inbox" class="size-4 text-rose-300" />
            Dead letters
        </a>
    </x-ui.page-header>

    <div class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-ui.stat-card label="Failed deliveries" :value="number_format($stats['failed'])" hint="Exhausted all retry attempts" icon="alert" tone="rose" />
        <x-ui.stat-card label="Scheduled retries" :value="number_format($stats['scheduled_retries'])" hint="Waiting for the next attempt" icon="clock" tone="amber" />
        <x-ui.stat-card label="Delivered today" :value="number_format($stats['succeeded_today'])" hint="Successful deliveries since midnight" icon="check" tone="emerald" />
        <x-ui.stat-card label="Avg. attempts" :value="number_format($stats['avg_attempts'], 1)" :hint="'Last attempt: '.($stats['last_attempt'] ? \Illuminate\Support\Carbon::parse($stats['last_attempt'])->diffForHumans() : '—')" icon="pulse" tone="sky" />
    </div>

    <div class="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-3">
        <section class="overflow-hidden rounded-2xl border border-white/5 bg-slate-900/60 shadow-xl shadow-black/10 xl:col-span-2">
            <div class="flex items-center justify-between gap-3 border-b border-white/5 px-6 py-4">
                <div>
                    <h2 class="text-base font-semibold text-white">Exhausted deliveries</h2>
                    <p class="mt-0.5 text-xs text-slate-500">Oldest failure: {{ $stats['oldest_failure'] ? \Illuminate\Support\Carbon::parse($stats['oldest_failure'])->diffForHumans() : 'none' }}</p>
                </div>
                <span class="rounded-full bg-rose-400/10 px-2.5 py-1 text-[11px] font-medium text-rose-300">{{ number_format($stats['failed']) }} total</span>
            </div>

            @if ($failedDeliveries->isEmpty())
                <div class="p-6">
                    <x-ui.empty-state title="No failed deliveries" description="Every event has been delivered or is still retrying." icon="check" />
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full text-left text-sm">
                        <thead class="bg-white/[0.02] text-[11px] uppercase tracking-wider text-slate-500">
                            <tr>
                                <th class="px-6 py-3 font-medium">Event</th>
                                <th class="px-4 py-3 font-medium">Endpoint</th>
                                <th class="px-4 py-3 font-medium">Attempts</th>
                                <th class="px-4 py-3 font-medium">Error</th>
                                <th class="px-6 py-3 text-right font-medium">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-white/5">
                            @foreach ($failedDeliveries as $delivery)
                                <tr class="transition hover:bg-white/[0.02]">
                                    <td class="px-6 py-4">
                                        <a href="{{ route('deliveries.show', $delivery) }}" class="font-medium text-slate-200 hover:text-white">{{ $delivery->event->event_type }}</a>
                                        <span class="mt-0.5 block text-[11px] text-slate-500">{{ $delivery->event->source?->name ?? 'Test console' }} · {{ $delivery->exhausted_at?->diffForHumans() }}</span>
                                    </td>
                                    <td class="px-4 py-4">
                                        <a href="{{ route('endpoints.show', $delivery->endpoint) }}" class="text-slate-300 hover:text-white">{{ $delivery->endpoint->name }}</a>
                                        <span class="mt-0.5 block max-w-40 truncate font-mono text-[10px] text-slate-600">{{ $delivery->endpoint->url }}</span>
                                    </td>
                                    <td class="px-4 py-4 text-slate-400">{{ $delivery->attempt_count }}/{{ $delivery->max_attempts }}</td>
                                    <td class="max-w-56 px-4 py-4">
                                        <span class="block truncate text-xs text-rose-300" title="{{ $delivery->error_message }}">{{ $delivery->error_message ?? 'Unknown error' }}</span>
                                    </td>
                                    <td class="px-6 py-4">
                                        <div class="flex items-center justify-end gap-2">
                                            <a href="{{ route('deliveries.show', $delivery) }}" class="rounded-lg border border-white/10 px-2.5 py-1.5 text-[11px] font-medium text-slate-300 transition hover:border-white/20 hover:text-white">Details</a>
                                            <form method="POST" action="{{ route('deliveries.retry', $delivery) }}">
                                                @csrf
                                                <button type="submit" class="inline-flex items-center gap-1 rounded-lg border border-indigo-400/20 bg-indigo-400/10 px-2.5 py-1.5 text-[11px] font-medium text-indigo-200 transition hover:bg-indigo-400/20">
                                                    <x-ui.icon name="refresh" class="size-3" /> Retry
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                {{ $failedDeliveries->links('components.pagination') }}
            @endif
        </section>

        <section class="rounded-2xl border border-white/5 bg-slate-900/60 shadow-xl shadow-black/10">
            <div class="border-b border-white/5 px-6 py-4">
                <h2 class="text-base font-semibold text-white">Upcoming retries</h2>
                <p class="mt-0.5 text-xs text-slate-500">The scheduler re-dispatches due deliveries every minute.</p>
            </div>

            @if ($scheduledRetries->isEmpty())
                <div class="p-6">
                    <x-ui.empty-state title="Retry queue is clear" description="No deliveries are waiting for a scheduled retry." icon="clock" />
                </div>
            @else
                <ul class="divide-y divide-white/5">
                    @foreach ($scheduledRetries as $delivery)
                        <li class="px-5 py-4">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <a href="{{ route('deliveries.show', $delivery) }}" class="block truncate text-sm font-medium text-slate-200 hover:text-white">{{ $delivery->event->event_type }}</a>
                                    <p class="mt-0.5 truncate text-[11px] text-slate-500">{{ $delivery->endpoint->name }} · attempt {{ $delivery->attempt_count }}/{{ $delivery->max_attempts }}</p>
                                </div>
                                <span class="shrink-0 rounded-full bg-amber-400/10 px-2 py-0.5 text-[10px] font-medium text-amber-300 ring-1 ring-inset ring-amber-400/20">Queued</span>
                            </div>
                            <div class="mt-2 flex items-center justify-between gap-2 text-[11px]">
                                <span class="text-slate-500">Next attempt</span>
                                <span class="font-medium text-slate-300">{{ $delivery->next_attempt_at?->diffForHumans() }}</span>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif

            <div class="border-t border-white/5 px-5 py-4">
                <p class="text-[11px] leading-5 text-slate-500">
                    Worker: <code class="rounded bg-white/5 px-1 py-0.5 font-mono text-[10px] text-slate-300">php artisan queue:work</code><br>
                    Scheduler: <code class="rounded bg-white/5 px-1 py-0.5 font-mono text-[10px] text-slate-300">php artisan schedule:work</code>
                </p>
            </div>
        </section>
    </div>
</x-layouts.app>
