<x-layouts.app title="Events">
    <x-ui.page-header
        eyebrow="Monitor"
        title="Webhook events"
        description="Every verified inbound event, its idempotency key, fan-out status, and replay history."
    >
        <a href="{{ route('monitoring.index') }}" class="inline-flex items-center gap-2 rounded-xl border border-white/10 bg-white/[0.03] px-3.5 py-2 text-sm font-medium text-slate-300 transition hover:border-white/20 hover:text-white">
            <x-ui.icon name="alert" class="size-4 text-amber-300" />
            Failed deliveries
        </a>
        <a href="{{ route('events.bulk-replay') }}" class="inline-flex items-center gap-2 rounded-xl border border-white/10 bg-white/[0.03] px-3.5 py-2 text-sm font-medium text-slate-300 transition hover:border-white/20 hover:text-white">
            <x-ui.icon name="refresh" class="size-4 text-indigo-300" />
            Bulk replay
        </a>
    </x-ui.page-header>

    <form method="GET" action="{{ route('events.index') }}" class="mt-6 rounded-2xl border border-white/5 bg-slate-900/60 p-4 shadow-xl shadow-black/10">
        <div class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-[1.4fr_1fr_1fr_1fr_auto]">
            <div>
                <label for="q" class="sr-only">Search</label>
                <input id="q" name="q" type="text" value="{{ request('q') }}" placeholder="Search event type, UUID, or idempotency key"
                       class="w-full rounded-xl border border-white/10 bg-slate-950/60 px-3.5 py-2 text-sm text-white placeholder:text-slate-600 focus:border-indigo-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/25">
            </div>

            <select name="status" class="rounded-xl border border-white/10 bg-slate-950/60 px-3 py-2 text-sm text-slate-300 focus:border-indigo-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/25">
                <option value="">All statuses</option>
                @foreach (\App\Enums\WebhookEventStatus::cases() as $statusOption)
                    <option value="{{ $statusOption->value }}" @selected($status === $statusOption->value)>{{ $statusOption->label() }}</option>
                @endforeach
            </select>

            <select name="source" class="rounded-xl border border-white/10 bg-slate-950/60 px-3 py-2 text-sm text-slate-300 focus:border-indigo-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/25">
                <option value="">All sources</option>
                @foreach ($sources as $sourceOption)
                    <option value="{{ $sourceOption->id }}" @selected((string) request('source') === (string) $sourceOption->id)>{{ $sourceOption->name }}</option>
                @endforeach
            </select>

            <select name="type" class="rounded-xl border border-white/10 bg-slate-950/60 px-3 py-2 text-sm text-slate-300 focus:border-indigo-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/25">
                <option value="">All event types</option>
                @foreach ($types as $typeOption)
                    <option value="{{ $typeOption }}" @selected(request('type') === $typeOption)>{{ $typeOption }}</option>
                @endforeach
            </select>

            <div class="flex items-center gap-2">
                <button type="submit" class="flex-1 rounded-xl bg-indigo-500 px-3.5 py-2 text-sm font-semibold text-white transition hover:bg-indigo-400">Filter</button>
                <a href="{{ route('events.index') }}" class="rounded-xl border border-white/10 px-3 py-2 text-sm text-slate-400 transition hover:text-white">Reset</a>
            </div>
        </div>
    </form>

    <section class="mt-5 overflow-hidden rounded-2xl border border-white/5 bg-slate-900/60 shadow-xl shadow-black/10">
        @if ($events->isEmpty())
            <div class="p-6">
                <x-ui.empty-state title="No events match these filters" description="Try widening the search or send a signed test event from a source." icon="bolt">
                    <a href="{{ route('sources.index') }}" class="inline-flex items-center gap-1 rounded-lg bg-indigo-500 px-3 py-2 text-xs font-medium text-white">Go to sources</a>
                </x-ui.empty-state>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full text-left text-sm">
                    <thead class="bg-white/[0.02] text-[11px] uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-6 py-3 font-medium">Event</th>
                            <th class="px-4 py-3 font-medium">Source</th>
                            <th class="px-4 py-3 font-medium">Idempotency key</th>
                            <th class="px-4 py-3 font-medium">Deliveries</th>
                            <th class="px-4 py-3 font-medium">Status</th>
                            <th class="px-4 py-3 font-medium">Replays</th>
                            <th class="px-6 py-3 text-right font-medium">Received</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/5">
                        @foreach ($events as $event)
                            <tr class="transition hover:bg-white/[0.02]">
                                <td class="px-6 py-3.5">
                                    <a href="{{ route('events.show', $event) }}" class="font-medium text-slate-200 hover:text-white">{{ $event->event_type }}</a>
                                    <span class="mt-0.5 block font-mono text-[11px] text-slate-500">{{ $event->uuid }}</span>
                                </td>
                                <td class="px-4 py-3.5">
                                    @if ($event->source)
                                        <a href="{{ route('sources.show', $event->source) }}" class="text-slate-400 hover:text-slate-200">{{ $event->source->name }}</a>
                                    @else
                                        <span class="text-slate-500">Test console</span>
                                    @endif
                                </td>
                                <td class="max-w-56 truncate px-4 py-3.5 font-mono text-[11px] text-slate-500">{{ $event->idempotency_key }}</td>
                                <td class="px-4 py-3.5 text-slate-400">{{ $event->deliveries_count }}</td>
                                <td class="px-4 py-3.5">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <x-ui.status-badge :status="$event->status" />
                                        @if ($event->duplicate_attempts > 0)
                                            <span class="rounded-full bg-sky-400/10 px-2 py-0.5 text-[10px] font-medium text-sky-300 ring-1 ring-inset ring-sky-400/20">{{ $event->duplicate_attempts }} dupes</span>
                                        @endif
                                        @if ($event->is_simulated)
                                            <span class="rounded-full bg-indigo-400/10 px-2 py-0.5 text-[10px] font-medium text-indigo-300 ring-1 ring-inset ring-indigo-400/20">Simulated</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="px-4 py-3.5 text-slate-400">{{ $event->replay_count }}</td>
                                <td class="px-6 py-3.5 text-right text-xs text-slate-500">{{ $event->created_at->diffForHumans() }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $events->links('components.pagination') }}
        @endif
    </section>
</x-layouts.app>
