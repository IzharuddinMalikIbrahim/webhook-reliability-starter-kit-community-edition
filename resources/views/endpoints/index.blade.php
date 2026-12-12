<x-layouts.app title="Endpoints">
    <x-ui.page-header
        eyebrow="Configure"
        title="Delivery endpoints"
        description="Destinations that receive signed events, with their own retry policy and event filters."
    >
        <a href="{{ route('endpoints.create') }}" class="inline-flex items-center gap-2 rounded-xl bg-indigo-500 px-3.5 py-2 text-sm font-semibold text-white shadow-lg shadow-indigo-900/30 transition hover:bg-indigo-400">
            <x-ui.icon name="plus" class="size-4" />
            New endpoint
        </a>
    </x-ui.page-header>

    @if ($endpoints->isEmpty())
        <div class="mt-7">
            <x-ui.empty-state
                title="No delivery endpoints yet"
                description="Add a destination URL to start forwarding webhook events with automatic retries."
                icon="broadcast"
            >
                <a href="{{ route('endpoints.create') }}" class="inline-flex items-center gap-2 rounded-lg bg-indigo-500 px-3 py-2 text-xs font-medium text-white">Create your first endpoint</a>
            </x-ui.empty-state>
        </div>
    @else
        <div class="mt-7 overflow-hidden rounded-2xl border border-white/5 bg-slate-900/60 shadow-xl shadow-black/10">
            <div class="overflow-x-auto">
                <table class="min-w-full text-left text-sm">
                    <thead class="bg-white/[0.02] text-[11px] uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-6 py-3 font-medium">Endpoint</th>
                            <th class="px-4 py-3 font-medium">Event filter</th>
                            <th class="px-4 py-3 font-medium">Queue</th>
                            <th class="px-4 py-3 font-medium">Retry policy</th>
                            <th class="px-4 py-3 font-medium">Deliveries</th>
                            <th class="px-4 py-3 font-medium">Status</th>
                            <th class="px-4 py-3 font-medium">Health</th>
                            <th class="px-6 py-3 text-right font-medium">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/5">
                        @foreach ($endpoints as $endpoint)
                            <tr class="transition hover:bg-white/[0.02]">
                                <td class="px-6 py-4">
                                    <a href="{{ route('endpoints.show', $endpoint) }}" class="block font-medium text-slate-200 hover:text-white">{{ $endpoint->name }}</a>
                                    <span class="mt-0.5 block max-w-72 truncate font-mono text-[11px] text-slate-500">{{ $endpoint->url }}</span>
                                </td>
                                <td class="px-4 py-4 text-xs text-slate-400">{{ $endpoint->eventTypeList() }}</td>
                                <td class="px-4 py-4 text-xs">
                                    <span class="block font-mono text-[11px] text-slate-300">{{ $endpoint->queueName() }}</span>
                                    <span class="mt-0.5 block text-[10px] text-slate-500">{{ $endpoint->queue_priority?->label() ?? 'Normal' }}</span>
                                </td>
                                <td class="px-4 py-4 text-xs text-slate-400">{{ $endpoint->max_attempts }} attempts · {{ $endpoint->timeout_seconds }}s timeout</td>
                                <td class="px-4 py-4">
                                    <span class="text-sm text-slate-300">{{ number_format($endpoint->deliveries_count) }}</span>
                                    @if ($endpoint->failed_deliveries_count > 0)
                                        <span class="ml-1 text-[11px] text-rose-300">({{ $endpoint->failed_deliveries_count }} failed)</span>
                                    @endif
                                </td>
                                <td class="px-4 py-4">
                                    @if ($endpoint->is_active)
                                        <span class="inline-flex items-center gap-1 rounded-full bg-emerald-400/10 px-2 py-0.5 text-[10px] font-medium text-emerald-300 ring-1 ring-inset ring-emerald-400/20"><span class="size-1.5 rounded-full bg-emerald-400"></span> Active</span>
                                    @else
                                        <span class="rounded-full bg-slate-500/10 px-2 py-0.5 text-[10px] font-medium text-slate-400 ring-1 ring-inset ring-slate-500/20">Paused</span>
                                    @endif
                                    <span class="mt-1 inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[10px] font-medium ring-1 ring-inset {{ $endpoint->circuit_state->badgeClasses() }}">
                                        <span class="size-1.5 rounded-full {{ $endpoint->circuit_state->dotClasses() }}"></span>
                                        {{ $endpoint->circuit_state->label() }}
                                    </span>
                                </td>
                                <td class="px-4 py-4">
                                    @php
                                        $health = $scores[$endpoint->id] ?? null;
                                    @endphp
                                    @if ($health)
                                        @php
                                            $grade = match ($health['grade']) {
                                                'healthy' => ['label' => 'Healthy', 'classes' => 'bg-emerald-400/10 text-emerald-300 ring-emerald-400/20'],
                                                'good' => ['label' => 'Good', 'classes' => 'bg-sky-400/10 text-sky-300 ring-sky-400/20'],
                                                'degraded' => ['label' => 'Degraded', 'classes' => 'bg-amber-400/10 text-amber-300 ring-amber-400/20'],
                                                default => ['label' => 'Critical', 'classes' => 'bg-rose-400/10 text-rose-300 ring-rose-400/20'],
                                            };
                                        @endphp
                                        <span class="text-lg font-semibold text-white">{{ $health['score'] }}</span>
                                        <span class="ml-1 rounded-full px-2 py-0.5 text-[10px] font-medium ring-1 ring-inset {{ $grade['classes'] }}">{{ $grade['label'] }}</span>
                                    @else
                                        <span class="text-xs text-slate-500">—</span>
                                    @endif
                                </td>
                                <td class="px-6 py-4">
                                    <div class="flex items-center justify-end gap-2">
                                        @if ($endpoint->is_active)
                                            <form method="POST" action="{{ route('endpoints.test', $endpoint) }}">
                                                @csrf
                                                <button type="submit" class="rounded-lg border border-white/10 px-2.5 py-1.5 text-[11px] font-medium text-slate-300 transition hover:border-indigo-400/40 hover:text-indigo-200">Test</button>
                                            </form>
                                        @endif
                                        <a href="{{ route('endpoints.edit', $endpoint) }}" class="rounded-lg border border-white/10 px-2.5 py-1.5 text-[11px] font-medium text-slate-300 transition hover:border-white/20 hover:text-white">Edit</a>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</x-layouts.app>
