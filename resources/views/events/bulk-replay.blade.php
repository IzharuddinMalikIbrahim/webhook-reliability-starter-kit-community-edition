<x-layouts.app title="Bulk replay">
    <x-ui.page-header
        eyebrow="Developer tools"
        title="Bulk replay"
        description="Replay a filtered batch of events to every currently matching active endpoint. Replays are capped per run."
    >
        <a href="{{ route('events.index') }}" class="inline-flex items-center gap-2 rounded-xl border border-white/10 px-3.5 py-2 text-sm font-medium text-slate-400 transition hover:border-white/20 hover:text-white">
            Back to events
        </a>
    </x-ui.page-header>

    <form method="GET" action="{{ route('events.bulk-replay') }}" class="mt-6 rounded-2xl border border-white/5 bg-slate-900/60 p-4 shadow-xl shadow-black/10">
        <div class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-4">
            <input name="q" type="text" value="{{ $filters['q'] }}" placeholder="Search event type, UUID, or key"
                   class="w-full rounded-xl border border-white/10 bg-slate-950/60 px-3.5 py-2 text-sm text-white placeholder:text-slate-600 focus:border-indigo-400 focus:outline-none">
            <select name="source" class="w-full rounded-xl border border-white/10 bg-slate-950/60 px-3.5 py-2 text-sm text-slate-300 focus:border-indigo-400 focus:outline-none">
                <option value="">All sources</option>
                @foreach ($sources as $source)
                    <option value="{{ $source->id }}" @selected((string) $filters['source'] === (string) $source->id)>{{ $source->name }}</option>
                @endforeach
            </select>
            <select name="type" class="w-full rounded-xl border border-white/10 bg-slate-950/60 px-3.5 py-2 text-sm text-slate-300 focus:border-indigo-400 focus:outline-none">
                <option value="">All event types</option>
                @foreach ($eventTypes as $type)
                    <option value="{{ $type }}" @selected($filters['type'] === $type)>{{ $type }}</option>
                @endforeach
            </select>
            <select name="status" class="w-full rounded-xl border border-white/10 bg-slate-950/60 px-3.5 py-2 text-sm text-slate-300 focus:border-indigo-400 focus:outline-none">
                <option value="">All statuses</option>
                @foreach (\App\Enums\WebhookEventStatus::cases() as $statusOption)
                    <option value="{{ $statusOption->value }}" @selected($filters['status'] === $statusOption->value)>{{ $statusOption->label() }}</option>
                @endforeach
            </select>
            <input name="from" type="date" value="{{ $filters['from'] }}"
                   class="w-full rounded-xl border border-white/10 bg-slate-950/60 px-3.5 py-2 text-sm text-slate-300 focus:border-indigo-400 focus:outline-none">
            <input name="to" type="date" value="{{ $filters['to'] }}"
                   class="w-full rounded-xl border border-white/10 bg-slate-950/60 px-3.5 py-2 text-sm text-slate-300 focus:border-indigo-400 focus:outline-none">
            <input name="limit" type="number" min="1" max="500" value="{{ $filters['limit'] }}" placeholder="Limit"
                   class="w-full rounded-xl border border-white/10 bg-slate-950/60 px-3.5 py-2 text-sm text-white focus:border-indigo-400 focus:outline-none">
            <label class="inline-flex items-center gap-2 rounded-xl border border-white/10 bg-slate-950/60 px-3.5 py-2 text-sm text-slate-300">
                <input type="checkbox" name="simulated" value="1" @checked($filters['simulated']) class="rounded border-white/20 bg-slate-900 text-indigo-500">
                Simulated only
            </label>
        </div>
        <div class="mt-3 flex items-center gap-2">
            <button type="submit" class="rounded-xl border border-white/10 px-3.5 py-2 text-sm font-medium text-slate-200 transition hover:bg-white/5">Apply filters</button>
            <a href="{{ route('events.bulk-replay') }}" class="rounded-xl border border-white/10 px-3.5 py-2 text-sm text-slate-400 transition hover:text-white">Reset</a>
            <span class="ml-auto text-[11px] text-slate-500">{{ $events->count() }} event(s) match (limit {{ $filters['limit'] }})</span>
        </div>
    </form>

    @if ($events->isEmpty())
        <div class="mt-6 rounded-2xl border border-white/5 bg-slate-900/60 p-6">
            <x-ui.empty-state title="No events match these filters" description="Widen the filters to find events to replay." icon="bolt" />
        </div>
    @else
        <form method="POST" action="{{ route('events.bulk-replay.store') }}" class="mt-6 space-y-4" onsubmit="return confirm('Replay the selected events to every matching active endpoint?')">
            @csrf
            @foreach (['q' => $filters['q'], 'source' => $filters['source'], 'type' => $filters['type'], 'status' => $filters['status'], 'from' => $filters['from'], 'to' => $filters['to'], 'limit' => $filters['limit']] as $name => $value)
                @if (filled($value))
                    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                @endif
            @endforeach
            @if ($filters['simulated'])
                <input type="hidden" name="simulated" value="1">
            @endif

            <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-white/5 bg-slate-900/60 px-4 py-3">
                <p class="text-xs text-slate-400">Select events to replay, or leave everything unchecked to replay all matching events up to the limit.</p>
                <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-indigo-500 px-3.5 py-2 text-sm font-semibold text-white shadow-lg shadow-indigo-900/30 transition hover:bg-indigo-400">
                    <x-ui.icon name="refresh" class="size-4" />
                    Replay selected
                </button>
            </div>

            <div class="overflow-hidden rounded-2xl border border-white/5 bg-slate-900/60 shadow-xl shadow-black/10">
                <div class="overflow-x-auto">
                    <table class="min-w-full text-left text-sm">
                        <thead class="bg-white/[0.02] text-[11px] uppercase tracking-wider text-slate-500">
                            <tr>
                                <th class="px-4 py-3 font-medium">
                                    <input type="checkbox" onclick="document.querySelectorAll('input[name=\'event_ids[]\']').forEach((box) => box.checked = this.checked)" class="rounded border-white/20 bg-slate-900 text-indigo-500">
                                </th>
                                <th class="px-4 py-3 font-medium">Event</th>
                                <th class="px-4 py-3 font-medium">Source</th>
                                <th class="px-4 py-3 font-medium">Deliveries</th>
                                <th class="px-4 py-3 font-medium">Status</th>
                                <th class="px-6 py-3 text-right font-medium">Received</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-white/5">
                            @foreach ($events as $event)
                                <tr class="transition hover:bg-white/[0.02]">
                                    <td class="px-4 py-3">
                                        <input type="checkbox" name="event_ids[]" value="{{ $event->id }}" class="rounded border-white/20 bg-slate-900 text-indigo-500">
                                    </td>
                                    <td class="px-4 py-3.5">
                                        <span class="font-medium text-slate-200">{{ $event->event_type }}</span>
                                        <span class="mt-0.5 block font-mono text-[11px] text-slate-500">{{ $event->uuid }}</span>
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
            </div>
        </form>
    @endif
</x-layouts.app>
