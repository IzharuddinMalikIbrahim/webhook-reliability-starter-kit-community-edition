<x-layouts.app :title="$event->event_type">
    <x-ui.page-header
        eyebrow="Event"
        :title="$event->event_type"
        :description="$event->uuid"
    >
        <a href="{{ route('events.index') }}" class="inline-flex items-center gap-2 rounded-xl border border-white/10 px-3.5 py-2 text-sm font-medium text-slate-400 transition hover:border-white/20 hover:text-white">
            Back to events
        </a>
        <form method="POST" action="{{ route('events.replay', $event) }}" onsubmit="return confirm('Replay this event to every matching endpoint?')">
            @csrf
            <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-indigo-500 px-3.5 py-2 text-sm font-semibold text-white shadow-lg shadow-indigo-900/30 transition hover:bg-indigo-400">
                <x-ui.icon name="refresh" class="size-4" />
                Replay event
            </button>
        </form>
    </x-ui.page-header>

    <div class="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-6">
        <div class="rounded-2xl border border-white/5 bg-slate-900/60 p-4">
            <p class="text-[10px] uppercase tracking-wider text-slate-500">Status</p>
            <div class="mt-2"><x-ui.status-badge :status="$event->status" /></div>
        </div>
        <div class="rounded-2xl border border-white/5 bg-slate-900/60 p-4">
            <p class="text-[10px] uppercase tracking-wider text-slate-500">Deliveries</p>
            <p class="mt-1.5 text-xl font-semibold text-white">{{ $event->deliveries->count() }}</p>
        </div>
        <div class="rounded-2xl border border-white/5 bg-slate-900/60 p-4">
            <p class="text-[10px] uppercase tracking-wider text-slate-500">Duplicates blocked</p>
            <p class="mt-1.5 text-xl font-semibold text-white">{{ $event->duplicate_attempts }}</p>
        </div>
        <div class="rounded-2xl border border-white/5 bg-slate-900/60 p-4">
            <p class="text-[10px] uppercase tracking-wider text-slate-500">Replays</p>
            <p class="mt-1.5 text-xl font-semibold text-white">{{ $event->replay_count }}</p>
        </div>
        <div class="rounded-2xl border border-white/5 bg-slate-900/60 p-4">
            <p class="text-[10px] uppercase tracking-wider text-slate-500">Signature</p>
            <p class="mt-2 inline-flex items-center gap-1.5 text-xs font-medium {{ $event->signature_valid ? 'text-emerald-300' : 'text-rose-300' }}">
                <x-ui.icon :name="$event->signature_valid ? 'check' : 'alert'" class="size-3.5" />
                {{ $event->signature_valid ? 'Verified' : 'Invalid' }}
            </p>
        </div>
        <div class="rounded-2xl border border-white/5 bg-slate-900/60 p-4">
            <p class="text-[10px] uppercase tracking-wider text-slate-500">Received</p>
            <p class="mt-1.5 text-xs font-medium text-slate-200">{{ $event->created_at->toDayDateTimeString() }}</p>
        </div>
    </div>

    <div class="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-3">
        <section class="rounded-2xl border border-white/5 bg-slate-900/60 shadow-xl shadow-black/10 xl:col-span-2">
            <div class="flex items-center justify-between gap-3 border-b border-white/5 px-6 py-4">
                <div>
                    <h2 class="text-base font-semibold text-white">Payload</h2>
                    <p class="mt-0.5 text-xs text-slate-500">JSON as received from the provider, with sensitive values masked.</p>
                </div>
                <button type="button" data-copy="#event-payload" class="inline-flex items-center gap-1.5 rounded-lg border border-white/10 px-2.5 py-1.5 text-[11px] text-slate-400 transition hover:text-white">
                    <x-ui.icon name="copy" class="size-3.5" /> Copy
                </button>
                <textarea id="event-payload" class="hidden">{{ $payloadPreview }}</textarea>
            </div>
            <pre class="max-h-[32rem] overflow-auto px-6 py-5 font-mono text-xs leading-6 text-slate-300">{{ $payloadPreview }}</pre>
        </section>

        <section class="space-y-4">
            <div class="rounded-2xl border border-white/5 bg-slate-900/60 p-5 shadow-xl shadow-black/10">
                <h2 class="text-base font-semibold text-white">Metadata</h2>
                <dl class="mt-4 space-y-3 text-xs">
                    <div class="flex items-start justify-between gap-3 border-b border-white/5 pb-3">
                        <dt class="text-slate-500">Source</dt>
                        <dd class="text-right text-slate-300">
                            @if ($event->source)
                                <a href="{{ route('sources.show', $event->source) }}" class="hover:text-white">{{ $event->source->name }}</a>
                            @else
                                Test console
                            @endif
                        </dd>
                    </div>
                    <div class="flex items-start justify-between gap-3 border-b border-white/5 pb-3">
                        <dt class="shrink-0 text-slate-500">Idempotency key</dt>
                        <dd class="min-w-0 break-all text-right font-mono text-[11px] text-slate-300">{{ $event->idempotency_key }}</dd>
                    </div>
                    <div class="flex items-start justify-between gap-3 border-b border-white/5 pb-3">
                        <dt class="text-slate-500">Client IP</dt>
                        <dd class="font-mono text-slate-300">{{ $event->ip_address ?? '—' }}</dd>
                    </div>
                    @if ($event->is_simulated)
                        <div class="flex items-start justify-between gap-3 border-b border-white/5 pb-3">
                            <dt class="text-slate-500">Origin</dt>
                            <dd><span class="rounded-full bg-indigo-400/10 px-2 py-0.5 text-[10px] font-medium text-indigo-300 ring-1 ring-inset ring-indigo-400/20">Simulated</span></dd>
                        </div>
                    @endif
                    <div class="flex items-start justify-between gap-3 border-b border-white/5 pb-3">
                        <dt class="text-slate-500">Last duplicate</dt>
                        <dd class="text-slate-300">{{ $event->last_duplicate_at?->diffForHumans() ?? 'None' }}</dd>
                    </div>
                    <div class="flex items-start justify-between gap-3">
                        <dt class="text-slate-500">Last replay</dt>
                        <dd class="text-slate-300">{{ $event->last_replayed_at?->diffForHumans() ?? 'Never' }}</dd>
                    </div>
                </dl>
            </div>

            <div class="rounded-2xl border border-white/5 bg-slate-900/60 p-5 shadow-xl shadow-black/10">
                <h2 class="text-base font-semibold text-white">Signature</h2>
                <p class="mt-1 break-all font-mono text-[10px] leading-5 text-slate-500">{{ $event->signature ?? 'No inbound signature recorded (test console)' }}</p>
                @if ($event->headers)
                    <details class="mt-4">
                        <summary class="cursor-pointer text-xs font-medium text-indigo-300 hover:text-indigo-200">View request headers</summary>
                        <pre class="mt-2 max-h-60 overflow-auto rounded-xl border border-white/5 bg-slate-950/70 p-3 text-[10px] leading-5 text-slate-400">{{ $headersPreview }}</pre>
                    </details>
                @endif
            </div>
        </section>
    </div>

    <section class="mt-6 overflow-hidden rounded-2xl border border-white/5 bg-slate-900/60 shadow-xl shadow-black/10">
        <div class="flex items-center justify-between gap-3 border-b border-white/5 px-6 py-4">
            <div>
                <h2 class="text-base font-semibold text-white">Fan-out & delivery attempts</h2>
                <p class="mt-0.5 text-xs text-slate-500">Retries run automatically. Replay an individual delivery or the whole event.</p>
            </div>
        </div>

        @if ($event->deliveries->isEmpty())
            <div class="p-6">
                <x-ui.empty-state title="No endpoints matched" description="Add an active endpoint that subscribes to this event type, then replay the event." icon="broadcast">
                    <a href="{{ route('endpoints.index') }}" class="inline-flex items-center gap-1 rounded-lg bg-indigo-500 px-3 py-2 text-xs font-medium text-white">Manage endpoints</a>
                </x-ui.empty-state>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full text-left text-sm">
                    <thead class="bg-white/[0.02] text-[11px] uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-6 py-3 font-medium">Endpoint</th>
                            <th class="px-4 py-3 font-medium">Attempts</th>
                            <th class="px-4 py-3 font-medium">Status</th>
                            <th class="px-4 py-3 font-medium">Latest response</th>
                            <th class="px-4 py-3 font-medium">Next retry</th>
                            <th class="px-6 py-3 text-right font-medium">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/5">
                        @foreach ($event->deliveries as $delivery)
                            <tr class="transition hover:bg-white/[0.02]">
                                <td class="px-6 py-4">
                                    <a href="{{ route('deliveries.show', $delivery) }}" class="font-medium text-slate-200 hover:text-white">{{ $delivery->endpoint->name }}</a>
                                    <span class="mt-0.5 block max-w-56 truncate font-mono text-[11px] text-slate-500">{{ $delivery->uuid }}</span>
                                </td>
                                <td class="px-4 py-4 text-slate-400">{{ $delivery->attempt_count }}/{{ $delivery->max_attempts }}</td>
                                <td class="px-4 py-4"><x-ui.status-badge :status="$delivery->status" /></td>
                                <td class="px-4 py-4 text-xs">
                                    @if ($delivery->latestAttempt)
                                        <span class="{{ $delivery->latestAttempt->successful ? 'text-emerald-300' : 'text-rose-300' }}">
                                            {{ $delivery->latestAttempt->response_status ? 'HTTP '.$delivery->latestAttempt->response_status : 'Connection error' }}
                                        </span>
                                        <span class="ml-1 text-slate-500">{{ $delivery->latestAttempt->duration_ms }} ms</span>
                                    @else
                                        <span class="text-slate-500">Not attempted</span>
                                    @endif
                                </td>
                                <td class="px-4 py-4 text-xs text-slate-400">{{ $delivery->next_attempt_at?->diffForHumans() ?? '—' }}</td>
                                <td class="px-6 py-4">
                                    <div class="flex items-center justify-end gap-2">
                                        <a href="{{ route('deliveries.show', $delivery) }}" class="rounded-lg border border-white/10 px-2.5 py-1.5 text-[11px] font-medium text-slate-300 transition hover:border-white/20 hover:text-white">Details</a>
                                        @if ($delivery->canBeReplayed())
                                            <form method="POST" action="{{ route('deliveries.retry', $delivery) }}">
                                                @csrf
                                                <button type="submit" class="inline-flex items-center gap-1 rounded-lg border border-white/10 px-2.5 py-1.5 text-[11px] font-medium text-slate-300 transition hover:border-indigo-400/40 hover:text-indigo-200">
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
        @endif
    </section>
</x-layouts.app>
