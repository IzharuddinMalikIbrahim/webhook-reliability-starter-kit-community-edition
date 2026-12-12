<x-layouts.app title="Queues & workers">
    <x-ui.page-header
        eyebrow="Operations"
        title="Queue & worker management"
        description="Inspect queue depth, pause or resume delivery queues, tune global concurrency, and recover deliveries stuck after a worker crash."
    >
        <form method="POST" action="{{ route('queue.recover') }}">
            @csrf
            <button type="submit" class="inline-flex items-center gap-2 rounded-xl border border-white/10 bg-white/[0.03] px-3.5 py-2 text-sm font-medium text-slate-300 transition hover:border-white/20 hover:text-white">
                <x-ui.icon name="refresh" class="size-4" />
                Recover stale jobs
            </button>
        </form>
        <a href="{{ route('health.index') }}" class="inline-flex items-center gap-2 rounded-xl bg-indigo-500 px-3.5 py-2 text-sm font-semibold text-white shadow-lg shadow-indigo-900/30 transition hover:bg-indigo-400">
            <x-ui.icon name="pulse" class="size-4" />
            Health dashboard
        </a>
    </x-ui.page-header>

    <div class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-ui.stat-card label="Queued jobs" :value="number_format($stats['pending_jobs'])" hint="Waiting for a worker" icon="clock" tone="indigo" />
        <x-ui.stat-card label="Reserved jobs" :value="number_format($stats['reserved_jobs'])" hint="Claimed by a worker right now" icon="send" tone="sky" />
        <x-ui.stat-card label="In-flight deliveries" :value="number_format($stats['in_flight'])" :hint="'Limit: '.number_format($stats['max_concurrency'])" icon="pulse" tone="amber" />
        <x-ui.stat-card label="Failed queue jobs" :value="number_format($stats['failed_jobs'])" hint="Inspect with queue:failed" icon="alert" :tone="$stats['failed_jobs'] > 0 ? 'rose' : 'emerald'" />
    </div>

    <div class="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-3">
        <section class="rounded-2xl border border-white/5 bg-slate-900/60 p-6 shadow-xl shadow-black/10">
            <h2 class="text-base font-semibold text-white">Global delivery concurrency</h2>
            <p class="mt-1 text-xs leading-5 text-slate-500">Maximum number of HTTP deliveries allowed in flight at once. Additional jobs are deferred with backpressure.</p>

            <form method="POST" action="{{ route('queue.concurrency') }}" class="mt-5 flex items-end gap-3">
                @csrf
                <div class="flex-1">
                    <label for="max_concurrency" class="block text-[11px] font-medium uppercase tracking-wider text-slate-500">Concurrent limit</label>
                    <input id="max_concurrency" name="max_concurrency" type="number" min="1" max="500" required value="{{ $stats['max_concurrency'] }}"
                           class="mt-1.5 block w-full rounded-xl border border-white/10 bg-slate-950/60 px-3.5 py-2.5 text-sm text-white focus:border-indigo-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/25">
                </div>
                <button type="submit" class="rounded-xl bg-indigo-500 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-indigo-400">Save</button>
            </form>

            <div class="mt-6 rounded-xl border border-white/5 bg-slate-950/50 p-4">
                <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Run workers</p>
                <pre class="mt-2 overflow-x-auto font-mono text-[10px] leading-5 text-emerald-200"><code>php artisan queue:work --queue=webhooks.high,webhooks.normal,webhooks.low
php artisan queue:work --queue=webhooks.high,webhooks.normal,webhooks.low
php artisan schedule:work</code></pre>
                <p class="mt-2 text-[11px] leading-5 text-slate-500">Start one process per concurrent worker. The scheduler runs retries and stale-delivery recovery every minute.</p>
            </div>
        </section>

        <section class="overflow-hidden rounded-2xl border border-white/5 bg-slate-900/60 shadow-xl shadow-black/10 xl:col-span-2">
            <div class="flex items-center justify-between gap-3 border-b border-white/5 px-6 py-4">
                <div>
                    <h2 class="text-base font-semibold text-white">Queues</h2>
                    <p class="mt-0.5 text-xs text-slate-500">Per-endpoint priority queues with independent pause controls.</p>
                </div>
                <span class="rounded-full bg-white/5 px-2.5 py-1 text-[11px] text-slate-400">{{ number_format(count($overview)) }} queues</span>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full text-left text-sm">
                    <thead class="bg-white/[0.02] text-[11px] uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-6 py-3 font-medium">Queue</th>
                            <th class="px-4 py-3 font-medium">Depth</th>
                            <th class="px-4 py-3 font-medium">Workers</th>
                            <th class="px-4 py-3 font-medium">Endpoints</th>
                            <th class="px-4 py-3 font-medium">State</th>
                            <th class="px-6 py-3 text-right font-medium">Control</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/5">
                        @foreach ($overview as $row)
                            <tr class="transition hover:bg-white/[0.02]">
                                <td class="px-6 py-4">
                                    <span class="font-mono text-xs {{ $row['is_global'] ? 'text-indigo-300' : 'text-slate-300' }}">{{ $row['is_global'] ? 'All queues' : $row['queue'] }}</span>
                                    @if ($row['max_concurrency'])
                                        <span class="mt-0.5 block text-[10px] text-slate-500">concurrency {{ $row['max_concurrency'] }}</span>
                                    @endif
                                </td>
                                <td class="px-4 py-4 text-xs text-slate-400">
                                    {{ number_format($row['pending_jobs']) }} waiting
                                    @if ($row['reserved_jobs'] > 0)
                                        <span class="block text-[10px] text-sky-300">{{ number_format($row['reserved_jobs']) }} reserved</span>
                                    @endif
                                </td>
                                <td class="px-4 py-4 text-xs {{ $row['workers'] > 0 ? 'text-emerald-300' : 'text-slate-500' }}">{{ number_format($row['workers']) }} online</td>
                                <td class="px-4 py-4 text-xs text-slate-400">{{ number_format($row['endpoints']) }}</td>
                                <td class="px-4 py-4">
                                    @if ($row['is_paused'])
                                        <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-400/10 px-2.5 py-1 text-[10px] font-medium text-amber-300 ring-1 ring-inset ring-amber-400/20">
                                            <span class="size-1.5 rounded-full bg-amber-400"></span> Paused
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-400/10 px-2.5 py-1 text-[10px] font-medium text-emerald-300 ring-1 ring-inset ring-emerald-400/20">
                                            <span class="size-1.5 rounded-full bg-emerald-400"></span> Running
                                        </span>
                                    @endif
                                </td>
                                <td class="px-6 py-4 text-right">
                                    <form method="POST" action="{{ route($row['is_paused'] ? 'queue.resume' : 'queue.pause') }}">
                                        @csrf
                                        <input type="hidden" name="queue" value="{{ $row['queue'] }}">
                                        <button type="submit" class="rounded-lg border px-2.5 py-1.5 text-[11px] font-medium transition {{ $row['is_paused'] ? 'border-emerald-400/20 bg-emerald-400/10 text-emerald-200 hover:bg-emerald-400/20' : 'border-amber-400/20 bg-amber-400/10 text-amber-200 hover:bg-amber-400/20' }}">
                                            {{ $row['is_paused'] ? 'Resume' : 'Pause' }}
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    <section class="mt-6 overflow-hidden rounded-2xl border border-white/5 bg-slate-900/60 shadow-xl shadow-black/10">
        <div class="flex items-center justify-between gap-3 border-b border-white/5 px-6 py-4">
            <div>
                <h2 class="text-base font-semibold text-white">Active workers</h2>
                <p class="mt-0.5 text-xs text-slate-500">Heartbeats refresh on every processed delivery. Offline workers stop appearing automatically.</p>
            </div>
            <span class="rounded-full bg-white/5 px-2.5 py-1 text-[11px] text-slate-400">{{ number_format($workers->count()) }} online</span>
        </div>

        @if ($workers->isEmpty())
            <div class="p-6">
                <x-ui.empty-state title="No worker heartbeats" description="Start a queue worker to process deliveries. Heartbeats appear after the first job." icon="clock" />
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full text-left text-sm">
                    <thead class="bg-white/[0.02] text-[11px] uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-6 py-3 font-medium">Worker</th>
                            <th class="px-4 py-3 font-medium">Queue</th>
                            <th class="px-4 py-3 font-medium">Jobs processed</th>
                            <th class="px-4 py-3 font-medium">Started</th>
                            <th class="px-6 py-3 text-right font-medium">Last heartbeat</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/5">
                        @foreach ($workers as $worker)
                            <tr class="transition hover:bg-white/[0.02]">
                                <td class="px-6 py-4 font-mono text-xs text-slate-300">{{ $worker->worker_id }}</td>
                                <td class="px-4 py-4 font-mono text-[11px] text-slate-400">{{ $worker->queue_name }}</td>
                                <td class="px-4 py-4 text-xs text-slate-400">{{ number_format($worker->jobs_processed) }}</td>
                                <td class="px-4 py-4 text-xs text-slate-400">{{ $worker->started_at?->diffForHumans() ?? '—' }}</td>
                                <td class="px-6 py-4 text-right text-xs text-emerald-300">{{ $worker->last_seen_at?->diffForHumans() ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</x-layouts.app>
