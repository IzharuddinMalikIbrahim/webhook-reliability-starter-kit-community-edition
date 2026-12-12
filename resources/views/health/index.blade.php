@php
    $timelineMax = max(1, collect($metrics['timeline'])->max(
        static fn (array $bucket): int => max($bucket['succeeded'], $bucket['failed'])
    ));

    $healthTone = static function (?float $rate): string {
        if ($rate === null) {
            return 'text-slate-300';
        }

        return $rate >= 98 ? 'text-emerald-300' : ($rate >= 90 ? 'text-amber-300' : 'text-rose-300');
    };
@endphp

<x-layouts.app title="Webhook health">
    <x-ui.page-header
        eyebrow="Observability"
        title="Webhook health dashboard"
        description="Delivery success and failure rates, latency percentiles, retry pressure, queue depth, and endpoint health in real time."
    >
        @if ($live)
            <a href="{{ route('health.index', ['window' => $window]) }}" class="inline-flex items-center gap-2 rounded-xl border border-emerald-400/30 bg-emerald-400/10 px-3.5 py-2 text-sm font-medium text-emerald-200">
                <span class="size-2 animate-pulse rounded-full bg-emerald-400"></span>
                Live · stop
            </a>
        @else
            <a href="{{ route('health.index', ['window' => $window, 'live' => 1]) }}" class="inline-flex items-center gap-2 rounded-xl border border-white/10 bg-white/[0.03] px-3.5 py-2 text-sm font-medium text-slate-300 transition hover:border-white/20 hover:text-white">
                <span class="size-2 rounded-full bg-slate-500"></span>
                Go live
            </a>
        @endif
        <a href="{{ route('queue.index') }}" class="inline-flex items-center gap-2 rounded-xl bg-indigo-500 px-3.5 py-2 text-sm font-semibold text-white shadow-lg shadow-indigo-900/30 transition hover:bg-indigo-400">
            <x-ui.icon name="clock" class="size-4" />
            Queue controls
        </a>
    </x-ui.page-header>

    <div class="mt-5 flex flex-wrap items-center justify-between gap-3">
        <div class="inline-flex flex-wrap items-center gap-1 rounded-xl border border-white/5 bg-slate-900/60 p-1">
            @foreach ($windows as $key => $label)
                <a href="{{ route('health.index', ['window' => $key, 'live' => $live ? 1 : null]) }}"
                   class="rounded-lg px-3 py-1.5 text-xs font-medium transition {{ $window === $key ? 'bg-indigo-500/20 text-white ring-1 ring-inset ring-indigo-400/20' : 'text-slate-400 hover:bg-white/5 hover:text-slate-200' }}">
                    {{ $label }}
                </a>
            @endforeach
        </div>
        <p class="text-[11px] text-slate-500">
            Generated {{ $metrics['generated_at']->toDayDateTimeString() }} · {{ number_format($metrics['total_attempts']) }} attempts recorded
        </p>
    </div>

    <div class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="relative overflow-hidden rounded-2xl border border-white/5 bg-slate-900/60 p-5 shadow-xl shadow-black/10">
            <p class="text-xs font-medium uppercase tracking-wider text-slate-500">Delivery success rate</p>
            <p class="mt-2 text-2xl font-semibold tracking-tight {{ $healthTone($metrics['success_rate']) }}">
                {{ $metrics['success_rate'] !== null ? number_format($metrics['success_rate'], 1).'%' : '—' }}
            </p>
            <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-slate-800">
                <div class="h-full rounded-full bg-gradient-to-r from-emerald-500 to-emerald-300" style="width: {{ $metrics['success_rate'] ?? 0 }}%"></div>
            </div>
            <p class="mt-2 text-[11px] text-slate-500">{{ number_format($metrics['succeeded']) }} delivered · {{ number_format($metrics['failed']) }} failed</p>
        </div>

        <div class="rounded-2xl border border-white/5 bg-slate-900/60 p-5 shadow-xl shadow-black/10">
            <p class="text-xs font-medium uppercase tracking-wider text-slate-500">Failed delivery rate</p>
            <p class="mt-2 text-2xl font-semibold tracking-tight {{ ($metrics['failed_rate'] ?? 0) > 5 ? 'text-rose-300' : 'text-slate-200' }}">
                {{ $metrics['failed_rate'] !== null ? number_format($metrics['failed_rate'], 1).'%' : '—' }}
            </p>
            <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-slate-800">
                <div class="h-full rounded-full bg-gradient-to-r from-rose-500 to-rose-300" style="width: {{ $metrics['failed_rate'] ?? 0 }}%"></div>
            </div>
            <p class="mt-2 text-[11px] text-slate-500">{{ number_format($metrics['pending']) }} pending or delivering</p>
        </div>

        <x-ui.stat-card label="Average latency" :value="number_format($metrics['avg_latency_ms']).' ms'" hint="Across all HTTP attempts" icon="pulse" tone="sky" />
        <x-ui.stat-card label="P95 latency" :value="number_format($metrics['p95_latency_ms']).' ms'" :hint="'P99: '.number_format($metrics['p99_latency_ms']).' ms'" icon="clock" tone="amber" />
    </div>

    <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-ui.stat-card label="Pending events" :value="number_format($metrics['pending_events'])" hint="Events still processing fan-out" icon="inbox" tone="indigo" />
        <x-ui.stat-card label="Retry rate" :value="number_format($metrics['retry_rate'], 1).'%'" :hint="number_format($metrics['retried_deliveries']).' deliveries retried'" icon="refresh" tone="amber" />
        <x-ui.stat-card label="Queue depth" :value="number_format($metrics['queue_depth'])" :hint="number_format($metrics['in_flight']).' in flight · '.number_format($metrics['workers_online']).' workers online'" icon="clock" tone="sky" />
        <x-ui.stat-card label="Open circuit breakers" :value="number_format($metrics['open_circuits'])" hint="Endpoints cooling down" icon="alert" :tone="$metrics['open_circuits'] > 0 ? 'rose' : 'emerald'" />
    </div>

    <div class="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-3">
        <section class="rounded-2xl border border-white/5 bg-slate-900/60 p-6 shadow-xl shadow-black/10 xl:col-span-2">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="text-base font-semibold text-white">Delivery attempts over time</h2>
                    <p class="mt-0.5 text-xs text-slate-500">Successful and failed HTTP attempts in {{ strtolower($metrics['window_label']) }}.</p>
                </div>
                <div class="flex items-center gap-4 text-[11px] text-slate-400">
                    <span class="flex items-center gap-1.5"><span class="size-2 rounded-sm bg-emerald-400"></span> Succeeded</span>
                    <span class="flex items-center gap-1.5"><span class="size-2 rounded-sm bg-rose-400"></span> Failed</span>
                </div>
            </div>

            <div class="mt-8 flex h-56 items-end gap-2">
                @foreach ($metrics['timeline'] as $bucket)
                    <div class="group flex h-full flex-1 flex-col items-center justify-end gap-2">
                        <div class="flex h-full w-full items-end justify-center gap-1">
                            <div class="relative flex h-full w-full max-w-6 items-end">
                                <div class="w-full rounded-t-md bg-gradient-to-t from-emerald-600/40 to-emerald-400 transition group-hover:from-emerald-500/60"
                                     style="height: {{ max(3, (int) round(($bucket['succeeded'] / $timelineMax) * 100)) }}%"
                                     title="{{ $bucket['succeeded'] }} succeeded"></div>
                            </div>
                            <div class="relative flex h-full w-full max-w-6 items-end">
                                <div class="w-full rounded-t-md bg-gradient-to-t from-rose-600/30 to-rose-400/90 transition group-hover:from-rose-500/50"
                                     style="height: {{ max(3, (int) round(($bucket['failed'] / $timelineMax) * 100)) }}%"
                                     title="{{ $bucket['failed'] }} failed"></div>
                            </div>
                        </div>
                        <p class="text-[10px] text-slate-500">{{ $bucket['label'] }}</p>
                    </div>
                @endforeach
            </div>
        </section>

        <section class="rounded-2xl border border-white/5 bg-slate-900/60 p-6 shadow-xl shadow-black/10">
            <h2 class="text-base font-semibold text-white">Reliability signals</h2>
            <p class="mt-0.5 text-xs text-slate-500">Current pressure on the delivery pipeline.</p>

            <dl class="mt-5 space-y-3 text-sm">
                <div class="flex items-center justify-between gap-3 border-b border-white/5 pb-3">
                    <dt class="flex items-center gap-2 text-slate-400"><x-ui.icon name="send" class="size-4 text-indigo-300" /> Total deliveries</dt>
                    <dd class="font-medium text-white">{{ number_format($metrics['total_deliveries']) }}</dd>
                </div>
                <div class="flex items-center justify-between gap-3 border-b border-white/5 pb-3">
                    <dt class="flex items-center gap-2 text-slate-400"><x-ui.icon name="check" class="size-4 text-emerald-300" /> Successful</dt>
                    <dd class="font-medium text-white">{{ number_format($metrics['succeeded']) }}</dd>
                </div>
                <div class="flex items-center justify-between gap-3 border-b border-white/5 pb-3">
                    <dt class="flex items-center gap-2 text-slate-400"><x-ui.icon name="alert" class="size-4 text-rose-300" /> Exhausted</dt>
                    <dd class="font-medium text-white">{{ number_format($metrics['failed']) }}</dd>
                </div>
                <div class="flex items-center justify-between gap-3 border-b border-white/5 pb-3">
                    <dt class="flex items-center gap-2 text-slate-400"><x-ui.icon name="clock" class="size-4 text-amber-300" /> Pending / in flight</dt>
                    <dd class="font-medium text-white">{{ number_format($metrics['pending']) }} / {{ number_format($metrics['in_flight']) }}</dd>
                </div>
                <div class="flex items-center justify-between gap-3 border-b border-white/5 pb-3">
                    <dt class="flex items-center gap-2 text-slate-400"><x-ui.icon name="refresh" class="size-4 text-sky-300" /> Retried deliveries</dt>
                    <dd class="font-medium text-white">{{ number_format($metrics['retried_deliveries']) }}</dd>
                </div>
                <div class="flex items-center justify-between gap-3">
                    <dt class="flex items-center gap-2 text-slate-400"><x-ui.icon name="pulse" class="size-4 text-emerald-300" /> P99 latency</dt>
                    <dd class="font-medium text-white">{{ number_format($metrics['p99_latency_ms']) }} ms</dd>
                </div>
            </dl>

            <a href="{{ route('dead-letters.index') }}" class="mt-6 inline-flex w-full items-center justify-center gap-2 rounded-xl border border-white/10 bg-white/[0.03] px-3 py-2 text-xs font-medium text-slate-300 transition hover:border-white/20 hover:text-white">
                Inspect dead letters
                <x-ui.icon name="arrow-right" class="size-3.5" />
            </a>
        </section>
    </div>

    <section class="mt-6 overflow-hidden rounded-2xl border border-white/5 bg-slate-900/60 shadow-xl shadow-black/10">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-white/5 px-6 py-4">
            <div>
                <h2 class="text-base font-semibold text-white">Endpoint health</h2>
                <p class="mt-0.5 text-xs text-slate-500">Per-destination success rate, latency, queue, and circuit breaker state.</p>
            </div>
            <a href="{{ route('endpoints.index') }}" class="text-xs font-medium text-indigo-300 transition hover:text-indigo-200">Manage endpoints</a>
        </div>

        @if ($metrics['endpoints'] === [])
            <div class="p-6">
                <x-ui.empty-state title="No endpoints configured" description="Add a delivery endpoint to start tracking health metrics." icon="broadcast" />
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full text-left text-sm">
                    <thead class="bg-white/[0.02] text-[11px] uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-6 py-3 font-medium">Endpoint</th>
                            <th class="px-4 py-3 font-medium">Queue</th>
                            <th class="px-4 py-3 font-medium">Success rate</th>
                            <th class="px-4 py-3 font-medium">Avg / P95</th>
                            <th class="px-4 py-3 font-medium">Delivered / failed</th>
                            <th class="px-4 py-3 font-medium">Score</th>
                            <th class="px-6 py-3 text-right font-medium">Circuit</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/5">
                        @foreach ($metrics['endpoints'] as $row)
                            <tr class="transition hover:bg-white/[0.02]">
                                <td class="px-6 py-4">
                                    <a href="{{ route('endpoints.show', $row['endpoint']) }}" class="font-medium text-slate-200 hover:text-white">{{ $row['endpoint']->name }}</a>
                                    <span class="mt-0.5 block max-w-64 truncate font-mono text-[11px] text-slate-500">{{ $row['endpoint']->url }}</span>
                                </td>
                                <td class="px-4 py-4 font-mono text-[11px] text-slate-400">{{ $row['queue'] }}</td>
                                <td class="px-4 py-4">
                                    <span class="font-medium {{ $healthTone($row['success_rate']) }}">{{ $row['success_rate'] !== null ? number_format($row['success_rate'], 1).'%' : '—' }}</span>
                                    <div class="mt-1.5 h-1 w-24 overflow-hidden rounded-full bg-slate-800">
                                        <div class="h-full rounded-full bg-emerald-400" style="width: {{ $row['success_rate'] ?? 0 }}%"></div>
                                    </div>
                                </td>
                                <td class="px-4 py-4 text-xs text-slate-400">{{ number_format($row['avg_latency_ms']) }} ms / {{ number_format($row['p95_latency_ms']) }} ms</td>
                                <td class="px-4 py-4 text-xs text-slate-400">{{ number_format($row['succeeded']) }} / {{ number_format($row['failed']) }}</td>
                                <td class="px-4 py-4">
                                    @if ($row['health_score'] !== null)
                                        <span class="text-sm font-semibold text-white">{{ $row['health_score'] }}</span>
                                        <span class="ml-1 text-[10px] text-slate-500">{{ $row['health_grade'] }}</span>
                                    @else
                                        <span class="text-xs text-slate-500">—</span>
                                    @endif
                                </td>
                                <td class="px-6 py-4 text-right">
                                    <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[10px] font-medium ring-1 ring-inset {{ $row['circuit_state']->badgeClasses() }}">
                                        <span class="size-1.5 rounded-full {{ $row['circuit_state']->dotClasses() }}"></span>
                                        {{ $row['circuit_state']->label() }}
                                    </span>
                                    @if ($row['cooldown_remaining'] > 0)
                                        <span class="mt-1 block text-[10px] text-amber-300">{{ $row['cooldown_remaining'] }}s cooldown</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    @if ($live)
        <script>
            window.setTimeout(function () {
                window.location.reload();
            }, 15000);
        </script>
    @endif
</x-layouts.app>
