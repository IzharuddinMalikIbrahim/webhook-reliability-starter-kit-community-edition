<x-layouts.app title="Dashboard">
    <x-ui.page-header
        eyebrow="Operations"
        title="Webhook operations overview"
        description="Track ingestion, delivery health, and the retry queue in one place."
    >
        <a href="{{ route('monitoring.index') }}" class="inline-flex items-center gap-2 rounded-xl border border-white/10 bg-white/[0.03] px-3.5 py-2 text-sm font-medium text-slate-300 transition hover:border-white/20 hover:text-white">
            <x-ui.icon name="alert" class="size-4 text-amber-300" />
            Monitoring
        </a>
        <a href="{{ route('events.index') }}" class="inline-flex items-center gap-2 rounded-xl bg-indigo-500 px-3.5 py-2 text-sm font-semibold text-white shadow-lg shadow-indigo-900/30 transition hover:bg-indigo-400">
            Browse events
            <x-ui.icon name="arrow-right" class="size-4" />
        </a>
    </x-ui.page-header>

    <div class="mt-7 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-ui.stat-card
            label="Events today"
            :value="number_format($stats['events_today'])"
            :hint="number_format($stats['events_total']).' received all time'"
            icon="bolt"
            tone="indigo"
        />
        <x-ui.stat-card
            label="Success rate"
            :value="$stats['success_rate'] !== null ? number_format($stats['success_rate'], 1).'%' : '—'"
            :hint="number_format($succeeded).' delivered · '.number_format($failed).' failed (7d)'"
            icon="pulse"
            tone="emerald"
        />
        <x-ui.stat-card
            label="Retry queue"
            :value="number_format($pending)"
            :hint="$failed > 0 ? number_format($failed).' exhausted deliveries' : 'No exhausted deliveries'"
            icon="clock"
            tone="amber"
        />
        <x-ui.stat-card
            label="Duplicates blocked"
            :value="number_format($stats['duplicates_blocked'])"
            :hint="number_format($stats['sources']).' active sources · '.number_format($stats['endpoints']).' endpoints'"
            icon="shield"
            tone="sky"
        />
    </div>

    <div class="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-3">
        <section class="rounded-2xl border border-white/5 bg-slate-900/60 p-6 shadow-xl shadow-black/10 xl:col-span-2">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="text-base font-semibold text-white">Last 7 days</h2>
                    <p class="mt-0.5 text-xs text-slate-500">Inbound events compared with exhausted deliveries.</p>
                </div>
                <div class="flex items-center gap-4 text-[11px] text-slate-400">
                    <span class="flex items-center gap-1.5"><span class="size-2 rounded-sm bg-indigo-400"></span> Events</span>
                    <span class="flex items-center gap-1.5"><span class="size-2 rounded-sm bg-rose-400"></span> Failed</span>
                </div>
            </div>

            <div class="mt-8 flex h-52 items-end gap-2 sm:gap-4">
                @foreach ($chart as $day)
                    <div class="group flex h-full flex-1 flex-col items-center justify-end gap-2">
                        <div class="flex h-full w-full items-end justify-center gap-1">
                            <div class="relative flex h-full w-full max-w-7 items-end">
                                <div class="w-full rounded-t-md bg-gradient-to-t from-indigo-600/40 to-indigo-400 transition group-hover:from-indigo-500/60"
                                     style="height: {{ max(3, (int) round(($day['events'] / $chartMax) * 100)) }}%"
                                     title="{{ $day['events'] }} events"></div>
                            </div>
                            <div class="relative flex h-full w-full max-w-7 items-end">
                                <div class="w-full rounded-t-md bg-gradient-to-t from-rose-600/30 to-rose-400/90 transition group-hover:from-rose-500/50"
                                     style="height: {{ max(3, (int) round(($day['failed'] / $chartMax) * 100)) }}%"
                                     title="{{ $day['failed'] }} failed"></div>
                            </div>
                        </div>
                        <div class="text-center">
                            <p class="text-[11px] font-medium text-slate-400">{{ $day['label'] }}</p>
                            <p class="text-[10px] text-slate-600">{{ \Illuminate\Support\Carbon::parse($day['date'])->format('M j') }}</p>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>

        <section class="rounded-2xl border border-white/5 bg-slate-900/60 p-6 shadow-xl shadow-black/10">
            <h2 class="text-base font-semibold text-white">Delivery health</h2>
            <p class="mt-0.5 text-xs text-slate-500">Rolling seven-day snapshot.</p>

            <div class="mt-5">
                <div class="flex items-end justify-between">
                    <span class="text-3xl font-semibold tracking-tight text-white">
                        {{ $stats['success_rate'] !== null ? number_format($stats['success_rate'], 1) : '—' }}<span class="text-base text-slate-500">%</span>
                    </span>
                    <span class="text-[11px] text-slate-500">{{ number_format($succeeded + $failed) }} attempts</span>
                </div>
                <div class="mt-2 h-2 overflow-hidden rounded-full bg-slate-800">
                    <div class="h-full rounded-full bg-gradient-to-r from-emerald-500 to-emerald-300"
                         style="width: {{ $stats['success_rate'] ?? 0 }}%"></div>
                </div>
            </div>

            <dl class="mt-6 space-y-3 text-sm">
                <div class="flex items-center justify-between gap-3 border-b border-white/5 pb-3">
                    <dt class="flex items-center gap-2 text-slate-400"><x-ui.icon name="send" class="size-4 text-indigo-300" /> Successful</dt>
                    <dd class="font-medium text-white">{{ number_format($succeeded) }}</dd>
                </div>
                <div class="flex items-center justify-between gap-3 border-b border-white/5 pb-3">
                    <dt class="flex items-center gap-2 text-slate-400"><x-ui.icon name="alert" class="size-4 text-rose-300" /> Exhausted</dt>
                    <dd class="font-medium text-white">{{ number_format($failed) }}</dd>
                </div>
                <div class="flex items-center justify-between gap-3 border-b border-white/5 pb-3">
                    <dt class="flex items-center gap-2 text-slate-400"><x-ui.icon name="clock" class="size-4 text-amber-300" /> Scheduled / pending</dt>
                    <dd class="font-medium text-white">{{ number_format($pending) }}</dd>
                </div>
                <div class="flex items-center justify-between gap-3">
                    <dt class="flex items-center gap-2 text-slate-400"><x-ui.icon name="pulse" class="size-4 text-emerald-300" /> Avg. latency</dt>
                    <dd class="font-medium text-white">{{ number_format($stats['avg_duration_ms']) }} ms</dd>
                </div>
            </dl>

            <a href="{{ route('monitoring.index') }}" class="mt-6 inline-flex w-full items-center justify-center gap-2 rounded-xl border border-white/10 bg-white/[0.03] px-3 py-2 text-xs font-medium text-slate-300 transition hover:border-white/20 hover:text-white">
                Open monitoring
                <x-ui.icon name="arrow-right" class="size-3.5" />
            </a>
        </section>
    </div>

    <div class="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-3">
        <section class="overflow-hidden rounded-2xl border border-white/5 bg-slate-900/60 shadow-xl shadow-black/10 xl:col-span-2">
            <div class="flex items-center justify-between gap-3 border-b border-white/5 px-6 py-4">
                <div>
                    <h2 class="text-base font-semibold text-white">Recent events</h2>
                    <p class="mt-0.5 text-xs text-slate-500">Newest inbound webhooks across all sources.</p>
                </div>
                <a href="{{ route('events.index') }}" class="text-xs font-medium text-indigo-300 transition hover:text-indigo-200">View all</a>
            </div>

            @if ($recentEvents->isEmpty())
                <div class="p-6">
                    <x-ui.empty-state title="No events received yet" description="Create a source, point your provider at its inbound URL, and the first event will appear here." icon="bolt">
                        <a href="{{ route('sources.create') }}" class="inline-flex items-center gap-2 rounded-lg bg-indigo-500 px-3 py-2 text-xs font-medium text-white">Create a source</a>
                    </x-ui.empty-state>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full text-left text-sm">
                        <thead class="bg-white/[0.02] text-[11px] uppercase tracking-wider text-slate-500">
                            <tr>
                                <th class="px-6 py-3 font-medium">Event</th>
                                <th class="px-4 py-3 font-medium">Source</th>
                                <th class="px-4 py-3 font-medium">Deliveries</th>
                                <th class="px-4 py-3 font-medium">Status</th>
                                <th class="px-6 py-3 text-right font-medium">Received</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-white/5">
                            @foreach ($recentEvents as $event)
                                <tr class="group transition hover:bg-white/[0.02]">
                                    <td class="px-6 py-3.5">
                                        <a href="{{ route('events.show', $event) }}" class="block">
                                            <span class="block font-medium text-slate-200 group-hover:text-white">{{ $event->event_type }}</span>
                                            <span class="mt-0.5 block max-w-52 truncate font-mono text-[11px] text-slate-500">{{ $event->idempotency_key }}</span>
                                        </a>
                                    </td>
                                    <td class="px-4 py-3.5 text-slate-400">{{ $event->source?->name ?? 'Test console' }}</td>
                                    <td class="px-4 py-3.5 text-slate-400">{{ $event->deliveries_count }}</td>
                                    <td class="px-4 py-3.5"><x-ui.status-badge :status="$event->status" /></td>
                                    <td class="px-6 py-3.5 text-right text-xs text-slate-500">{{ $event->created_at->diffForHumans() }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <section class="overflow-hidden rounded-2xl border border-white/5 bg-slate-900/60 shadow-xl shadow-black/10">
            <div class="flex items-center justify-between gap-3 border-b border-white/5 px-6 py-4">
                <div>
                    <h2 class="text-base font-semibold text-white">Needs attention</h2>
                    <p class="mt-0.5 text-xs text-slate-500">Deliveries that exhausted retries.</p>
                </div>
                <a href="{{ route('monitoring.index') }}" class="text-xs font-medium text-indigo-300 transition hover:text-indigo-200">All</a>
            </div>

            @if ($failedDeliveries->isEmpty())
                <div class="p-6">
                    <x-ui.empty-state title="Everything is delivering" description="No failed deliveries in the current window." icon="check" />
                </div>
            @else
                <ul class="divide-y divide-white/5">
                    @foreach ($failedDeliveries as $delivery)
                        <li class="px-5 py-4">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <a href="{{ route('deliveries.show', $delivery) }}" class="block truncate text-sm font-medium text-slate-200 hover:text-white">
                                        {{ $delivery->endpoint->name }}
                                    </a>
                                    <p class="mt-0.5 truncate text-[11px] text-slate-500">
                                        {{ $delivery->event->event_type }} · {{ $delivery->attempt_count }}/{{ $delivery->max_attempts }} attempts
                                    </p>
                                </div>
                                <x-ui.status-badge :status="$delivery->status" />
                            </div>
                            <div class="mt-3 flex items-center justify-between gap-3">
                                <span class="truncate text-[11px] text-rose-300/80">{{ $delivery->error_message }}</span>
                                <form method="POST" action="{{ route('deliveries.retry', $delivery) }}">
                                    @csrf
                                    <button type="submit" class="inline-flex shrink-0 items-center gap-1 rounded-lg border border-white/10 px-2 py-1 text-[11px] font-medium text-slate-300 transition hover:border-indigo-400/40 hover:text-indigo-200">
                                        <x-ui.icon name="refresh" class="size-3" />
                                        Retry
                                    </button>
                                </form>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
</x-layouts.app>
