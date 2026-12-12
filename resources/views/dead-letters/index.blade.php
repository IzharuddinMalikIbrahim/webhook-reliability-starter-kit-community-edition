<x-layouts.app title="Dead letter queue">
    <x-ui.page-header
        eyebrow="Reliability"
        title="Dead letter queue"
        description="Permanently failed deliveries are preserved with their payload, error type, and endpoint context for investigation and replay."
    >
        <a href="{{ route('dead-letters.export', request()->query()) }}" class="inline-flex items-center gap-2 rounded-xl border border-white/10 bg-white/[0.03] px-3.5 py-2 text-sm font-medium text-slate-300 transition hover:border-white/20 hover:text-white">
            <x-ui.icon name="external" class="size-4" />
            Export CSV
        </a>
        <a href="{{ route('monitoring.index') }}" class="inline-flex items-center gap-2 rounded-xl bg-indigo-500 px-3.5 py-2 text-sm font-semibold text-white shadow-lg shadow-indigo-900/30 transition hover:bg-indigo-400">
            <x-ui.icon name="alert" class="size-4" />
            Monitoring
        </a>
    </x-ui.page-header>

    <div class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-ui.stat-card label="Open dead letters" :value="number_format($stats['open'])" hint="Awaiting investigation or replay" icon="inbox" tone="rose" />
        <x-ui.stat-card label="Requeued today" :value="number_format($stats['retried_today'])" hint="Manual retries sent back to delivery" icon="refresh" tone="amber" />
        <x-ui.stat-card label="Resolved" :value="number_format($stats['resolved'])" hint="Investigated without a retry" icon="check" tone="emerald" />
        <x-ui.stat-card label="Total captured" :value="number_format($stats['total'])" hint="Every permanently failed delivery" icon="shield" tone="sky" />
    </div>

    <form method="GET" action="{{ route('dead-letters.index') }}" class="mt-6 rounded-2xl border border-white/5 bg-slate-900/60 p-4 shadow-xl shadow-black/10">
        <div class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-[1.4fr_1fr_1fr_1fr_auto]">
            <div>
                <label for="q" class="sr-only">Search</label>
                <input id="q" name="q" type="text" value="{{ request('q') }}" placeholder="Search event type, endpoint, source, or UUID"
                       class="w-full rounded-xl border border-white/10 bg-slate-950/60 px-3.5 py-2 text-sm text-white placeholder:text-slate-600 focus:border-indigo-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/25">
            </div>

            <select name="error_type" class="rounded-xl border border-white/10 bg-slate-950/60 px-3 py-2 text-sm text-slate-300 focus:border-indigo-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/25">
                <option value="">All error types</option>
                @foreach ($errorTypes as $type)
                    <option value="{{ $type->value }}" @selected($errorType === $type->value)>{{ $type->label() }}</option>
                @endforeach
            </select>

            <select name="endpoint" class="rounded-xl border border-white/10 bg-slate-950/60 px-3 py-2 text-sm text-slate-300 focus:border-indigo-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/25">
                <option value="">All endpoints</option>
                @foreach ($endpoints as $endpointOption)
                    <option value="{{ $endpointOption->id }}" @selected((string) request('endpoint') === (string) $endpointOption->id)>{{ $endpointOption->name }}</option>
                @endforeach
            </select>

            <select name="state" class="rounded-xl border border-white/10 bg-slate-950/60 px-3 py-2 text-sm text-slate-300 focus:border-indigo-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/25">
                <option value="open" @selected($state === 'open')>Open</option>
                <option value="resolved" @selected($state === 'resolved')>Resolved</option>
                <option value="all" @selected($state === 'all')>All states</option>
            </select>

            <div class="flex items-center gap-2">
                <button type="submit" class="flex-1 rounded-xl bg-indigo-500 px-3.5 py-2 text-sm font-semibold text-white transition hover:bg-indigo-400">Filter</button>
                <a href="{{ route('dead-letters.index') }}" class="rounded-xl border border-white/10 px-3 py-2 text-sm text-slate-400 transition hover:text-white">Reset</a>
            </div>
        </div>
    </form>

    @if ($entries->isEmpty())
        <div class="mt-5">
            <x-ui.empty-state
                title="No dead letters match these filters"
                description="When a delivery exhausts every retry it is captured here with its full payload and failure context."
                icon="check"
            />
        </div>
    @else
        <form id="bulk-retry-form" method="POST" action="{{ route('dead-letters.bulk-retry') }}">
            @csrf
        </form>

        <section class="mt-5 overflow-hidden rounded-2xl border border-white/5 bg-slate-900/60 shadow-xl shadow-black/10">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-white/5 px-6 py-4">
                <div>
                    <h2 class="text-base font-semibold text-white">Captured failures</h2>
                    <p class="mt-0.5 text-xs text-slate-500">Showing {{ number_format($entries->firstItem() ?? 0) }}–{{ number_format($entries->lastItem() ?? 0) }} of {{ number_format($entries->total()) }}.</p>
                </div>
                <button form="bulk-retry-form" type="submit" class="inline-flex items-center gap-2 rounded-xl border border-indigo-400/20 bg-indigo-400/10 px-3 py-2 text-xs font-medium text-indigo-200 transition hover:bg-indigo-400/20"
                        onclick="return document.querySelectorAll('input[name=\'ids[]\']:checked').length > 0 && confirm('Requeue the selected dead letters?')">
                    <x-ui.icon name="refresh" class="size-3.5" />
                    Requeue selected
                </button>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full text-left text-sm">
                    <thead class="bg-white/[0.02] text-[11px] uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-4 py-3 font-medium">
                                <span class="sr-only">Select</span>
                            </th>
                            <th class="px-4 py-3 font-medium">Event</th>
                            <th class="px-4 py-3 font-medium">Source / endpoint</th>
                            <th class="px-4 py-3 font-medium">Error</th>
                            <th class="px-4 py-3 font-medium">Attempts</th>
                            <th class="px-4 py-3 font-medium">State</th>
                            <th class="px-6 py-3 text-right font-medium">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/5">
                        @foreach ($entries as $entry)
                            <tr class="transition hover:bg-white/[0.02]">
                                <td class="px-4 py-4">
                                    <input form="bulk-retry-form" type="checkbox" name="ids[]" value="{{ $entry->id }}"
                                           class="size-4 rounded border-white/15 bg-slate-950 text-indigo-500 focus:ring-indigo-500/30">
                                </td>
                                <td class="px-4 py-4">
                                    <a href="{{ route('dead-letters.show', $entry) }}" class="font-medium text-slate-200 hover:text-white">{{ $entry->event_type }}</a>
                                    <span class="mt-0.5 block font-mono text-[11px] text-slate-500">{{ $entry->uuid }}</span>
                                </td>
                                <td class="px-4 py-4 text-xs">
                                    <span class="block text-slate-300">{{ $entry->source_name ?? 'Unknown source' }}</span>
                                    <span class="mt-0.5 block max-w-48 truncate text-slate-500">{{ $entry->endpoint_name ?? 'Missing endpoint' }}</span>
                                </td>
                                <td class="px-4 py-4">
                                    <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[10px] font-medium ring-1 ring-inset {{ $entry->error_type->badgeClasses() }}">
                                        <span class="size-1.5 rounded-full {{ $entry->error_type->dotClasses() }}"></span>
                                        {{ $entry->error_type->label() }}
                                    </span>
                                    <span class="mt-1 block max-w-56 truncate text-[11px] text-slate-500" title="{{ $entry->error_message }}">{{ $entry->error_message ?? 'No error message' }}</span>
                                </td>
                                <td class="px-4 py-4 text-xs text-slate-400">{{ $entry->attempt_count }} attempt(s)</td>
                                <td class="px-4 py-4 text-xs">
                                    @if ($entry->resolved_at)
                                        <span class="inline-flex rounded-full bg-emerald-400/10 px-2 py-0.5 text-[10px] font-medium text-emerald-300 ring-1 ring-inset ring-emerald-400/20">Resolved</span>
                                    @elseif ($entry->requeued_at)
                                        <span class="inline-flex rounded-full bg-amber-400/10 px-2 py-0.5 text-[10px] font-medium text-amber-300 ring-1 ring-inset ring-amber-400/20">Requeued</span>
                                    @else
                                        <span class="inline-flex rounded-full bg-rose-400/10 px-2 py-0.5 text-[10px] font-medium text-rose-300 ring-1 ring-inset ring-rose-400/20">Open</span>
                                    @endif
                                    <span class="mt-1 block text-[10px] text-slate-600">{{ $entry->failed_at?->diffForHumans() }}</span>
                                </td>
                                <td class="px-6 py-4">
                                    <div class="flex items-center justify-end gap-2">
                                        <a href="{{ route('dead-letters.show', $entry) }}" class="rounded-lg border border-white/10 px-2.5 py-1.5 text-[11px] font-medium text-slate-300 transition hover:border-white/20 hover:text-white">Inspect</a>
                                        @if (! $entry->resolved_at)
                                            <form method="POST" action="{{ route('dead-letters.retry', $entry) }}">
                                                @csrf
                                                <button type="submit" class="inline-flex items-center gap-1 rounded-lg border border-indigo-400/20 bg-indigo-400/10 px-2.5 py-1.5 text-[11px] font-medium text-indigo-200 transition hover:bg-indigo-400/20">
                                                    <x-ui.icon name="refresh" class="size-3" /> Retry
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{ $entries->links('components.pagination') }}
        </section>
    @endif
</x-layouts.app>
