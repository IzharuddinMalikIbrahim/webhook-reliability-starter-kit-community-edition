<x-layouts.app title="Deliveries">
    <x-ui.page-header
        eyebrow="Monitor"
        title="Delivery attempts"
        description="Track outbound delivery status, retry schedules, and endpoint responses."
    >
        <a href="{{ route('monitoring.index') }}" class="inline-flex items-center gap-2 rounded-xl border border-white/10 bg-white/[0.03] px-3.5 py-2 text-sm font-medium text-slate-300 transition hover:border-white/20 hover:text-white">
            <x-ui.icon name="alert" class="size-4 text-amber-300" />
            Monitoring
        </a>
    </x-ui.page-header>

    <form method="GET" action="{{ route('deliveries.index') }}" class="mt-6 rounded-2xl border border-white/5 bg-slate-900/60 p-4 shadow-xl shadow-black/10">
        <div class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-[1.5fr_1fr_1fr_auto]">
            <div>
                <label for="q" class="sr-only">Search</label>
                <input id="q" name="q" type="text" value="{{ request('q') }}" placeholder="Search delivery UUID or event type"
                       class="w-full rounded-xl border border-white/10 bg-slate-950/60 px-3.5 py-2 text-sm text-white placeholder:text-slate-600 focus:border-indigo-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/25">
            </div>

            <select name="status" class="rounded-xl border border-white/10 bg-slate-950/60 px-3 py-2 text-sm text-slate-300 focus:border-indigo-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/25">
                <option value="">All statuses</option>
                @foreach (\App\Enums\DeliveryStatus::cases() as $statusOption)
                    <option value="{{ $statusOption->value }}" @selected($status === $statusOption->value)>{{ $statusOption->label() }}</option>
                @endforeach
            </select>

            <select name="endpoint" class="rounded-xl border border-white/10 bg-slate-950/60 px-3 py-2 text-sm text-slate-300 focus:border-indigo-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/25">
                <option value="">All endpoints</option>
                @foreach ($endpoints as $endpointOption)
                    <option value="{{ $endpointOption->id }}" @selected((string) request('endpoint') === (string) $endpointOption->id)>{{ $endpointOption->name }}</option>
                @endforeach
            </select>

            <div class="flex items-center gap-2">
                <button type="submit" class="flex-1 rounded-xl bg-indigo-500 px-3.5 py-2 text-sm font-semibold text-white transition hover:bg-indigo-400">Filter</button>
                <a href="{{ route('deliveries.index') }}" class="rounded-xl border border-white/10 px-3 py-2 text-sm text-slate-400 transition hover:text-white">Reset</a>
            </div>
        </div>
    </form>

    <section class="mt-5 overflow-hidden rounded-2xl border border-white/5 bg-slate-900/60 shadow-xl shadow-black/10">
        @if ($deliveries->isEmpty())
            <div class="p-6">
                <x-ui.empty-state title="No deliveries match these filters" description="Deliveries are created when an event matches an active endpoint." icon="send" />
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full text-left text-sm">
                    <thead class="bg-white/[0.02] text-[11px] uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-6 py-3 font-medium">Event</th>
                            <th class="px-4 py-3 font-medium">Endpoint</th>
                            <th class="px-4 py-3 font-medium">Source</th>
                            <th class="px-4 py-3 font-medium">Order</th>
                            <th class="px-4 py-3 font-medium">Attempts</th>
                            <th class="px-4 py-3 font-medium">Status</th>
                            <th class="px-4 py-3 font-medium">Next retry</th>
                            <th class="px-6 py-3 text-right font-medium">Last attempt</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/5">
                        @foreach ($deliveries as $delivery)
                            <tr class="transition hover:bg-white/[0.02]">
                                <td class="px-6 py-3.5">
                                    <a href="{{ route('deliveries.show', $delivery) }}" class="font-medium text-slate-200 hover:text-white">{{ $delivery->event->event_type }}</a>
                                    <span class="mt-0.5 block font-mono text-[11px] text-slate-500">{{ $delivery->event->uuid }}</span>
                                </td>
                                <td class="px-4 py-3.5">
                                    <a href="{{ route('endpoints.show', $delivery->endpoint) }}" class="text-slate-300 hover:text-white">{{ $delivery->endpoint->name }}</a>
                                </td>
                                <td class="px-4 py-3.5 text-slate-400">{{ $delivery->event->source?->name ?? 'Test console' }}</td>
                                <td class="px-4 py-3.5 text-xs">
                                    @if ($delivery->order_key)
                                        <span class="block max-w-32 truncate font-mono text-[11px] text-slate-400" title="{{ $delivery->order_key }}">{{ $delivery->order_key }}</span>
                                        @if ($delivery->isOrderBlocked())
                                            <span class="mt-0.5 inline-flex rounded-full bg-amber-400/10 px-1.5 py-0.5 text-[9px] font-medium text-amber-300">Waiting</span>
                                        @endif
                                    @else
                                        <span class="text-slate-600">—</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3.5 text-slate-400">{{ $delivery->attempt_count }}/{{ $delivery->max_attempts }}</td>
                                <td class="px-4 py-3.5"><x-ui.status-badge :status="$delivery->status" /></td>
                                <td class="px-4 py-3.5 text-xs text-slate-400">{{ $delivery->next_attempt_at?->diffForHumans() ?? '—' }}</td>
                                <td class="px-6 py-3.5 text-right text-xs text-slate-500">{{ $delivery->last_attempt_at?->diffForHumans() ?? 'Queued' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $deliveries->links('components.pagination') }}
        @endif
    </section>
</x-layouts.app>
