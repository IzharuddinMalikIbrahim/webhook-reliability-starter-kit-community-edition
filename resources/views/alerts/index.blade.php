<x-layouts.app title="Alerts">
    <x-ui.page-header
        eyebrow="Reliability"
        title="Alert management"
        description="Rules watch failure rate, dead letters, circuits, latency, health score, and quota usage, then notify your channels."
    >
        @can('manage-alerts')
            <form method="POST" action="{{ route('alerts.evaluate') }}">
                @csrf
                <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-indigo-500 px-3.5 py-2 text-sm font-semibold text-white shadow-lg shadow-indigo-900/30 transition hover:bg-indigo-400">
                    <x-ui.icon name="pulse" class="size-4" />
                    Evaluate now
                </button>
            </form>
        @endcan
    </x-ui.page-header>

    @if (session('status'))
        <div class="mt-5 rounded-2xl border border-emerald-400/20 bg-emerald-400/10 px-4 py-3 text-sm text-emerald-200">{{ session('status') }}</div>
    @endif

    @if ($errors->any())
        <div class="mt-5 rounded-2xl border border-rose-400/20 bg-rose-400/10 px-4 py-3 text-sm text-rose-200">
            <ul class="list-inside list-disc space-y-1">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-2">
        <section class="overflow-hidden rounded-2xl border border-white/5 bg-slate-900/60 shadow-xl shadow-black/10">
            <div class="flex items-center justify-between gap-3 border-b border-white/5 px-6 py-4">
                <div>
                    <h2 class="text-base font-semibold text-white">Alert rules</h2>
                    <p class="mt-0.5 text-xs text-slate-500">Evaluated every five minutes by the scheduler.</p>
                </div>
                <span class="rounded-full bg-white/5 px-2.5 py-1 text-[11px] text-slate-400">{{ $rules->count() }}</span>
            </div>

            <div class="divide-y divide-white/5">
                @forelse ($rules as $rule)
                    <div class="flex flex-wrap items-start justify-between gap-3 px-6 py-4">
                        <div class="min-w-0">
                            <p class="truncate text-sm font-medium text-white">{{ $rule->name }}</p>
                            <p class="mt-0.5 text-[11px] text-slate-500">
                                {{ $rule->metricLabel() }} {{ $rule->comparisonLabel() }} {{ $rule->threshold }}
                                @if ($rule->window) · {{ $rule->window }} @endif
                                · cooldown {{ $rule->cooldown_minutes }}m
                                @if ($rule->project) · {{ $rule->project->name }} @else · all projects @endif
                            </p>
                            <p class="mt-1 text-[11px] text-slate-500">
                                Last triggered: {{ $rule->last_triggered_at?->diffForHumans() ?? 'never' }}
                            </p>
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="rounded-full px-2 py-0.5 text-[10px] font-medium ring-1 ring-inset {{ $rule->severity === 'critical' ? 'bg-rose-500/10 text-rose-300 ring-rose-500/30' : ($rule->severity === 'warning' ? 'bg-amber-500/10 text-amber-300 ring-amber-500/30' : 'bg-sky-500/10 text-sky-300 ring-sky-500/30') }}">{{ ucfirst($rule->severity) }}</span>
                            @if (! $rule->is_active)
                                <span class="rounded-full bg-slate-500/10 px-2 py-0.5 text-[10px] font-medium text-slate-400 ring-1 ring-inset ring-slate-500/30">Paused</span>
                            @endif
                            @can('manage-alerts')
                                <form method="POST" action="{{ route('alerts.rules.destroy', $rule) }}" onsubmit="return confirm('Delete rule {{ $rule->name }}?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="rounded-lg border border-rose-400/20 px-2.5 py-1.5 text-[11px] font-medium text-rose-300 transition hover:bg-rose-400/10">Delete</button>
                                </form>
                            @endcan
                        </div>
                    </div>
                @empty
                    <div class="p-6">
                        <x-ui.empty-state title="No alert rules yet" description="Create a rule to get notified when deliveries start failing." icon="alert" />
                    </div>
                @endforelse
            </div>

            @can('manage-alerts')
                <form method="POST" action="{{ route('alerts.rules.store') }}" class="space-y-3 border-t border-white/5 px-6 py-5">
                    @csrf
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <input name="name" type="text" required placeholder="Rule name" value="{{ old('name') }}"
                               class="w-full rounded-xl border border-white/10 bg-slate-950/60 px-3.5 py-2 text-sm text-white placeholder:text-slate-600 focus:border-indigo-400 focus:outline-none">
                        <select name="project_id" class="w-full rounded-xl border border-white/10 bg-slate-950/60 px-3.5 py-2 text-sm text-white focus:border-indigo-400 focus:outline-none">
                            <option value="">All projects</option>
                            @foreach ($projects as $project)
                                <option value="{{ $project->id }}" @selected((string) old('project_id') === (string) $project->id)>{{ $project->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <select name="metric" class="w-full rounded-xl border border-white/10 bg-slate-950/60 px-3.5 py-2 text-sm text-white focus:border-indigo-400 focus:outline-none">
                            @foreach ($metrics as $metric)
                                <option value="{{ $metric }}" @selected(old('metric') === $metric)>{{ (new \App\Models\AlertRule(['metric' => $metric]))->metricLabel() }}</option>
                            @endforeach
                        </select>
                        <div class="grid grid-cols-2 gap-3">
                            <select name="comparison" class="w-full rounded-xl border border-white/10 bg-slate-950/60 px-3.5 py-2 text-sm text-white focus:border-indigo-400 focus:outline-none">
                                @foreach ($comparisons as $comparison)
                                    <option value="{{ $comparison }}" @selected(old('comparison', 'gte') === $comparison)>{{ $comparison }}</option>
                                @endforeach
                            </select>
                            <input name="threshold" type="number" step="0.01" required placeholder="Threshold" value="{{ old('threshold') }}"
                                   class="w-full rounded-xl border border-white/10 bg-slate-950/60 px-3.5 py-2 text-sm text-white placeholder:text-slate-600 focus:border-indigo-400 focus:outline-none">
                        </div>
                    </div>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <select name="window" class="w-full rounded-xl border border-white/10 bg-slate-950/60 px-3.5 py-2 text-sm text-white focus:border-indigo-400 focus:outline-none">
                            <option value="">Default window</option>
                            @foreach ($windows as $key => $label)
                                <option value="{{ $key }}" @selected(old('window') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <select name="severity" class="w-full rounded-xl border border-white/10 bg-slate-950/60 px-3.5 py-2 text-sm text-white focus:border-indigo-400 focus:outline-none">
                            @foreach ($severities as $severity)
                                <option value="{{ $severity }}" @selected(old('severity', 'warning') === $severity)>{{ ucfirst($severity) }}</option>
                            @endforeach
                        </select>
                        <input name="cooldown_minutes" type="number" min="1" max="1440" value="{{ old('cooldown_minutes', 30) }}"
                               class="w-full rounded-xl border border-white/10 bg-slate-950/60 px-3.5 py-2 text-sm text-white focus:border-indigo-400 focus:outline-none">
                    </div>
                    <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-indigo-500 px-3.5 py-2 text-sm font-semibold text-white transition hover:bg-indigo-400">Create rule</button>
                </form>
            @endcan
        </section>

        <section class="overflow-hidden rounded-2xl border border-white/5 bg-slate-900/60 shadow-xl shadow-black/10">
            <div class="flex items-center justify-between gap-3 border-b border-white/5 px-6 py-4">
                <div>
                    <h2 class="text-base font-semibold text-white">Channels</h2>
                    <p class="mt-0.5 text-xs text-slate-500">Log, webhook, Slack, or email destinations.</p>
                </div>
                <span class="rounded-full bg-white/5 px-2.5 py-1 text-[11px] text-slate-400">{{ $channels->count() }}</span>
            </div>

            <div class="divide-y divide-white/5">
                @forelse ($channels as $channel)
                    <div class="flex flex-wrap items-center justify-between gap-3 px-6 py-4">
                        <div class="min-w-0">
                            <p class="truncate text-sm font-medium text-white">{{ $channel->name }}</p>
                            <p class="mt-0.5 text-[11px] text-slate-500">
                                {{ $channel->typeLabel() }}
                                @if ($channel->project) · {{ $channel->project->name }} @else · all projects @endif
                                · last used {{ $channel->last_used_at?->diffForHumans() ?? 'never' }}
                            </p>
                        </div>
                        @can('manage-alerts')
                            <div class="flex items-center gap-2">
                                <form method="POST" action="{{ route('alerts.channels.test', $channel) }}">
                                    @csrf
                                    <button type="submit" class="rounded-lg border border-white/10 px-2.5 py-1.5 text-[11px] font-medium text-slate-300 transition hover:bg-white/5">Test</button>
                                </form>
                                <form method="POST" action="{{ route('alerts.channels.destroy', $channel) }}" onsubmit="return confirm('Delete channel {{ $channel->name }}?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="rounded-lg border border-rose-400/20 px-2.5 py-1.5 text-[11px] font-medium text-rose-300 transition hover:bg-rose-400/10">Delete</button>
                                </form>
                            </div>
                        @endcan
                    </div>
                @empty
                    <div class="p-6">
                        <x-ui.empty-state title="No channels yet" description="Add a log or webhook channel to receive alert notifications." icon="send" />
                    </div>
                @endforelse
            </div>

            @can('manage-alerts')
                <form method="POST" action="{{ route('alerts.channels.store') }}" class="space-y-3 border-t border-white/5 px-6 py-5">
                    @csrf
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <input name="name" type="text" required placeholder="Channel name" value="{{ old('name') }}"
                               class="w-full rounded-xl border border-white/10 bg-slate-950/60 px-3.5 py-2 text-sm text-white placeholder:text-slate-600 focus:border-indigo-400 focus:outline-none">
                        <select name="type" class="w-full rounded-xl border border-white/10 bg-slate-950/60 px-3.5 py-2 text-sm text-white focus:border-indigo-400 focus:outline-none">
                            @foreach ($channelTypes as $type)
                                <option value="{{ $type }}" @selected(old('type') === $type)>{{ ucfirst($type) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <input name="config[url]" type="url" placeholder="Webhook / Slack URL" value="{{ old('config.url') }}"
                           class="w-full rounded-xl border border-white/10 bg-slate-950/60 px-3.5 py-2 text-sm text-white placeholder:text-slate-600 focus:border-indigo-400 focus:outline-none">
                    <input name="config[to]" type="text" placeholder="Email recipients (comma separated)" value="{{ old('config.to') }}"
                           class="w-full rounded-xl border border-white/10 bg-slate-950/60 px-3.5 py-2 text-sm text-white placeholder:text-slate-600 focus:border-indigo-400 focus:outline-none">
                    <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-indigo-500 px-3.5 py-2 text-sm font-semibold text-white transition hover:bg-indigo-400">Create channel</button>
                </form>
            @endcan
        </section>
    </div>

    <section class="mt-6 overflow-hidden rounded-2xl border border-white/5 bg-slate-900/60 shadow-xl shadow-black/10">
        <div class="flex items-center justify-between gap-3 border-b border-white/5 px-6 py-4">
            <div>
                <h2 class="text-base font-semibold text-white">Recent notifications</h2>
                <p class="mt-0.5 text-xs text-slate-500">The last 25 alerts dispatched for this organization.</p>
            </div>
            <span class="rounded-full bg-white/5 px-2.5 py-1 text-[11px] text-slate-400">{{ $notifications->count() }}</span>
        </div>

        @if ($notifications->isEmpty())
            <div class="p-6">
                <x-ui.empty-state title="No alerts dispatched" description="Notifications appear here when a rule breaches its threshold." icon="alert" />
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full text-left text-sm">
                    <thead class="bg-white/[0.02] text-[11px] uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-6 py-3 font-medium">Alert</th>
                            <th class="px-4 py-3 font-medium">Severity</th>
                            <th class="px-4 py-3 font-medium">Channels</th>
                            <th class="px-4 py-3 font-medium">Status</th>
                            <th class="px-6 py-3 text-right font-medium">Triggered</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/5">
                        @foreach ($notifications as $notification)
                            <tr>
                                <td class="px-6 py-3.5">
                                    <p class="font-medium text-slate-200">{{ $notification->title }}</p>
                                    <p class="mt-0.5 text-[11px] text-slate-500">{{ $notification->message }}</p>
                                    @if ($notification->error)
                                        <p class="mt-0.5 text-[11px] text-rose-300">{{ $notification->error }}</p>
                                    @endif
                                </td>
                                <td class="px-4 py-3.5">
                                    <span class="rounded-full px-2 py-0.5 text-[10px] font-medium ring-1 ring-inset {{ $notification->severityBadgeClasses() }}">{{ ucfirst($notification->severity) }}</span>
                                </td>
                                <td class="px-4 py-3.5 text-[11px] text-slate-400">{{ implode(', ', $notification->channel_types ?? []) ?: '—' }}</td>
                                <td class="px-4 py-3.5 text-[11px] text-slate-400">{{ ucfirst($notification->status) }}</td>
                                <td class="px-6 py-3.5 text-right text-xs text-slate-500">{{ $notification->triggered_at?->diffForHumans() }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</x-layouts.app>
