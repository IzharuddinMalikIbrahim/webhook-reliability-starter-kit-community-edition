<x-layouts.app :title="$source->name">
    <x-ui.page-header
        eyebrow="Source"
        :title="$source->name"
        :description="$source->description ?: 'Inbound webhook source'"
    >
        <a href="{{ route('sources.edit', $source) }}" class="inline-flex items-center gap-2 rounded-xl border border-white/10 bg-white/[0.03] px-3.5 py-2 text-sm font-medium text-slate-300 transition hover:border-white/20 hover:text-white">
            <x-ui.icon name="code" class="size-4" />
            Edit source
        </a>
        <a href="{{ route('sources.index') }}" class="inline-flex items-center gap-2 rounded-xl border border-white/10 px-3.5 py-2 text-sm font-medium text-slate-400 transition hover:border-white/20 hover:text-white">
            All sources
        </a>
    </x-ui.page-header>

    <div class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-3">
        <div class="rounded-2xl border border-white/5 bg-slate-900/60 p-5">
            <p class="text-[11px] uppercase tracking-wider text-slate-500">Events received</p>
            <p class="mt-2 text-2xl font-semibold text-white">{{ number_format($source->events_count) }}</p>
            <p class="mt-1 text-xs text-slate-500">{{ $source->duplicate_events_count }} events with duplicate attempts</p>
        </div>
        <div class="rounded-2xl border border-white/5 bg-slate-900/60 p-5">
            <p class="text-[11px] uppercase tracking-wider text-slate-500">Last event</p>
            <p class="mt-2 text-2xl font-semibold text-white">{{ $source->last_event_at?->diffForHumans() ?? 'None yet' }}</p>
            <p class="mt-1 text-xs text-slate-500">{{ $source->last_event_at?->toDayDateTimeString() ?? 'Waiting for the first webhook' }}</p>
        </div>
        <div class="rounded-2xl border border-white/5 bg-slate-900/60 p-5">
            <p class="text-[11px] uppercase tracking-wider text-slate-500">Source status</p>
            <div class="mt-3">
                @if ($source->is_active)
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-400/10 px-2.5 py-1 text-xs font-medium text-emerald-300 ring-1 ring-inset ring-emerald-400/20">
                        <span class="size-1.5 rounded-full bg-emerald-400"></span> Active
                    </span>
                @else
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-slate-500/10 px-2.5 py-1 text-xs font-medium text-slate-400 ring-1 ring-inset ring-slate-500/20">
                        <span class="size-1.5 rounded-full bg-slate-500"></span> Paused
                    </span>
                @endif
            </div>
            <p class="mt-2 text-xs text-slate-500">Secret stored encrypted · {{ $source->signatureHeaderName() }}</p>
        </div>
    </div>

    <div class="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-5">
        <section class="rounded-2xl border border-white/5 bg-slate-900/60 p-6 shadow-xl shadow-black/10 xl:col-span-3">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <h2 class="text-base font-semibold text-white">Inbound URL</h2>
                    <p class="mt-0.5 text-xs text-slate-500">Point your provider at this URL.</p>
                </div>
                <span class="rounded-full bg-slate-500/10 px-2 py-0.5 text-[10px] font-medium uppercase tracking-wider text-slate-400">POST</span>
            </div>

            <div class="mt-4 flex items-center gap-2 rounded-xl border border-white/5 bg-slate-950/60 py-2.5 pl-3.5 pr-2">
                <code class="min-w-0 flex-1 truncate text-xs text-slate-300">{{ route('webhooks.inbound', $source) }}</code>
                <button type="button" data-copy="#inbound-url" class="inline-flex shrink-0 items-center gap-1.5 rounded-lg bg-white/5 px-2.5 py-1.5 text-[11px] font-medium text-slate-300 transition hover:bg-white/10 hover:text-white">
                    <x-ui.icon name="copy" class="size-3.5" />
                    Copy
                </button>
                <input id="inbound-url" type="hidden" value="{{ route('webhooks.inbound', $source) }}">
            </div>

            <dl class="mt-5 grid grid-cols-1 gap-4 text-xs sm:grid-cols-2">
                <div class="rounded-xl border border-white/5 bg-white/[0.02] p-3.5">
                    <dt class="text-slate-500">Signature header</dt>
                    <dd class="mt-1 font-mono text-slate-300">{{ $source->signatureHeaderName() }}</dd>
                </div>
                <div class="rounded-xl border border-white/5 bg-white/[0.02] p-3.5">
                    <dt class="text-slate-500">Accepted signature formats</dt>
                    <dd class="mt-1 font-mono text-slate-300">t=…,v1=… · sha256=… · hex</dd>
                </div>
                <div class="rounded-xl border border-white/5 bg-white/[0.02] p-3.5">
                    <dt class="text-slate-500">Idempotency headers</dt>
                    <dd class="mt-1 font-mono text-slate-300">Idempotency-Key · X-Event-Id</dd>
                </div>
                <div class="rounded-xl border border-white/5 bg-white/[0.02] p-3.5">
                    <dt class="text-slate-500">Timestamp tolerance</dt>
                    <dd class="mt-1 font-mono text-slate-300">{{ config('webhooks.signature.timestamp_tolerance') }} seconds</dd>
                </div>
            </dl>
        </section>

        <section class="rounded-2xl border border-white/5 bg-slate-900/60 p-6 shadow-xl shadow-black/10 xl:col-span-2">
            <h2 class="text-base font-semibold text-white">Subscribed endpoints</h2>
            <p class="mt-0.5 text-xs text-slate-500">Events from this source fan out to endpoints whose filters match.</p>

            @if ($endpoints->isEmpty())
                <div class="mt-4">
                    <x-ui.empty-state title="No active endpoints" description="Add an endpoint to receive deliveries." icon="broadcast">
                        <a href="{{ route('endpoints.create') }}" class="inline-flex items-center gap-1 rounded-lg bg-indigo-500 px-2.5 py-1.5 text-[11px] font-medium text-white">Add endpoint</a>
                    </x-ui.empty-state>
                </div>
            @else
                <ul class="mt-4 divide-y divide-white/5">
                    @foreach ($endpoints as $endpoint)
                        <li class="flex items-start justify-between gap-3 py-3">
                            <div class="min-w-0">
                                <a href="{{ route('endpoints.show', $endpoint) }}" class="block truncate text-sm font-medium text-slate-200 hover:text-white">{{ $endpoint->name }}</a>
                                <p class="mt-0.5 truncate text-[11px] text-slate-500">{{ $endpoint->eventTypeList() }}</p>
                            </div>
                            <span class="shrink-0 rounded-full bg-emerald-400/10 px-2 py-0.5 text-[10px] text-emerald-300">Active</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>

    <section class="mt-6 rounded-2xl border border-white/5 bg-slate-900/60 p-6 shadow-xl shadow-black/10">
        <div class="flex flex-col gap-1 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <h2 class="text-base font-semibold text-white">Send a signed test event</h2>
                <p class="mt-0.5 text-xs text-slate-500">The payload is signed with this source's secret, verified, ingested, and fanned out to matching endpoints.</p>
            </div>
            <button type="button" data-copy="#test-payload" class="mt-2 inline-flex items-center gap-1.5 self-start rounded-lg border border-white/10 px-2.5 py-1.5 text-[11px] text-slate-400 transition hover:text-white sm:mt-0">
                <x-ui.icon name="copy" class="size-3.5" /> Copy payload
            </button>
        </div>

        <form method="POST" action="{{ route('sources.test', $source) }}" class="mt-5 grid grid-cols-1 gap-4 lg:grid-cols-[1fr_2fr]">
            @csrf
            <div>
                <label for="event_type" class="block text-xs font-medium text-slate-300">Event type</label>
                <input id="event_type" name="event_type" type="text" value="{{ old('event_type', 'order.created') }}" required
                       class="mt-1.5 w-full rounded-xl border border-white/10 bg-slate-950/60 px-3.5 py-2.5 text-sm text-white placeholder:text-slate-600 focus:border-indigo-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/25 @error('event_type') border-rose-400/60 @enderror">
                <p class="mt-1 text-[11px] text-slate-500">Leave the payload id stable to demonstrate duplicate blocking on a second click.</p>

                <button type="submit" class="mt-4 inline-flex w-full items-center justify-center gap-2 rounded-xl bg-indigo-500 px-4 py-2.5 text-sm font-semibold text-white shadow-lg shadow-indigo-900/30 transition hover:bg-indigo-400">
                    <x-ui.icon name="send" class="size-4" />
                    Send signed event
                </button>
            </div>
            <div>
                <label for="test-payload" class="block text-xs font-medium text-slate-300">JSON payload</label>
                <textarea id="test-payload" name="payload" rows="13" required spellcheck="false"
                          class="mt-1.5 w-full rounded-xl border border-white/10 bg-slate-950/70 px-3.5 py-3 font-mono text-xs leading-5 text-slate-300 focus:border-indigo-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/25 @error('payload') border-rose-400/60 @enderror">{{ old('payload', $demoPayload) }}</textarea>
            </div>
        </form>
    </section>

    <section class="mt-6 overflow-hidden rounded-2xl border border-white/5 bg-slate-900/60 shadow-xl shadow-black/10">
        <div class="flex items-center justify-between gap-3 border-b border-white/5 px-6 py-4">
            <div>
                <h2 class="text-base font-semibold text-white">Recent events</h2>
                <p class="mt-0.5 text-xs text-slate-500">Every accepted event is recorded with its payload and signature.</p>
            </div>
            <a href="{{ route('events.index', ['source' => $source->id]) }}" class="text-xs font-medium text-indigo-300 transition hover:text-indigo-200">View all</a>
        </div>

        @if ($events->isEmpty())
            <div class="p-6">
                <x-ui.empty-state title="No events yet" description="Send a signed test event above or wait for your provider to call the inbound URL." icon="bolt" />
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full text-left text-sm">
                    <thead class="bg-white/[0.02] text-[11px] uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-6 py-3 font-medium">Event</th>
                            <th class="px-4 py-3 font-medium">Idempotency key</th>
                            <th class="px-4 py-3 font-medium">Deliveries</th>
                            <th class="px-4 py-3 font-medium">Status</th>
                            <th class="px-6 py-3 text-right font-medium">Received</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/5">
                        @foreach ($events as $event)
                            <tr class="transition hover:bg-white/[0.02]">
                                <td class="px-6 py-3.5">
                                    <a href="{{ route('events.show', $event) }}" class="font-medium text-slate-200 hover:text-white">{{ $event->event_type }}</a>
                                    @if ($event->duplicate_attempts > 0)
                                        <span class="ml-2 rounded-full bg-sky-400/10 px-1.5 py-0.5 text-[10px] text-sky-300">{{ $event->duplicate_attempts }} dupes</span>
                                    @endif
                                </td>
                                <td class="max-w-56 truncate px-4 py-3.5 font-mono text-[11px] text-slate-500">{{ $event->idempotency_key }}</td>
                                <td class="px-4 py-3.5 text-slate-400">{{ $event->deliveries_count }}</td>
                                <td class="px-4 py-3.5"><x-ui.status-badge :status="$event->status" /></td>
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
