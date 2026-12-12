<x-layouts.app :title="'Delivery '.$delivery->uuid">
    <x-ui.page-header
        eyebrow="Delivery"
        :title="$delivery->event->event_type"
        :description="$delivery->uuid"
    >
        <a href="{{ route('deliveries.inspect', $delivery) }}" class="inline-flex items-center gap-2 rounded-xl border border-indigo-400/20 bg-indigo-400/10 px-3.5 py-2 text-sm font-medium text-indigo-200 transition hover:bg-indigo-400/20">
            <x-ui.icon name="code" class="size-4" />
            Request inspector
        </a>
        <a href="{{ route('events.show', $delivery->event) }}" class="inline-flex items-center gap-2 rounded-xl border border-white/10 px-3.5 py-2 text-sm font-medium text-slate-400 transition hover:border-white/20 hover:text-white">
            Back to event
        </a>
        @if ($delivery->isOrderBlocked())
            <form method="POST" action="{{ route('deliveries.release', $delivery) }}">
                @csrf
                <button type="submit" class="inline-flex items-center gap-2 rounded-xl border border-amber-400/20 bg-amber-400/10 px-3.5 py-2 text-sm font-medium text-amber-200 transition hover:bg-amber-400/20">
                    <x-ui.icon name="clock" class="size-4" />
                    Release from ordering chain
                </button>
            </form>
        @elseif ($delivery->canBeReplayed())
            <form method="POST" action="{{ route('deliveries.retry', $delivery) }}" onsubmit="return confirm('Queue this delivery for another attempt?')">
                @csrf
                <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-indigo-500 px-3.5 py-2 text-sm font-semibold text-white shadow-lg shadow-indigo-900/30 transition hover:bg-indigo-400">
                    <x-ui.icon name="refresh" class="size-4" />
                    Retry delivery
                </button>
            </form>
        @endif
    </x-ui.page-header>

    @if ($delivery->isOrderBlocked())
        <div class="mt-5 flex flex-wrap items-start justify-between gap-3 rounded-2xl border border-amber-400/20 bg-amber-400/10 px-4 py-3 text-sm text-amber-200">
            <div class="flex items-start gap-3">
                <x-ui.icon name="clock" class="mt-0.5 size-4 shrink-0" />
                <div>
                    <p class="font-medium">Held by event ordering</p>
                    <p class="mt-0.5 text-amber-200/90">
                        This delivery will run after
                        @if ($delivery->waitingOn)
                            <a href="{{ route('deliveries.show', $delivery->waitingOn) }}" class="font-mono text-xs underline decoration-amber-300/40 underline-offset-2 hover:text-white">{{ $delivery->waitingOn->event?->event_type ?? $delivery->waitingOn->uuid }}</a>
                        @else
                            an earlier delivery
                        @endif
                        completes for order key <span class="font-mono text-xs">{{ $delivery->order_key }}</span>.
                    </p>
                </div>
            </div>
        </div>
    @endif

    <div class="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-6">
        <div class="rounded-2xl border border-white/5 bg-slate-900/60 p-4">
            <p class="text-[10px] uppercase tracking-wider text-slate-500">Status</p>
            <div class="mt-2"><x-ui.status-badge :status="$delivery->status" /></div>
        </div>
        <div class="rounded-2xl border border-white/5 bg-slate-900/60 p-4">
            <p class="text-[10px] uppercase tracking-wider text-slate-500">Attempts</p>
            <p class="mt-1.5 text-xl font-semibold text-white">{{ $delivery->attempt_count }}<span class="text-sm text-slate-500">/{{ $delivery->max_attempts }}</span></p>
        </div>
        <div class="rounded-2xl border border-white/5 bg-slate-900/60 p-4">
            <p class="text-[10px] uppercase tracking-wider text-slate-500">Last response</p>
            <p class="mt-1.5 text-xl font-semibold {{ $delivery->status === \App\Enums\DeliveryStatus::Succeeded ? 'text-emerald-300' : 'text-rose-300' }}">
                {{ $delivery->response_status ? 'HTTP '.$delivery->response_status : '—' }}
            </p>
        </div>
        <div class="rounded-2xl border border-white/5 bg-slate-900/60 p-4">
            <p class="text-[10px] uppercase tracking-wider text-slate-500">Replays</p>
            <p class="mt-1.5 text-xl font-semibold text-white">{{ $delivery->replay_count }}</p>
        </div>
        <div class="rounded-2xl border border-white/5 bg-slate-900/60 p-4">
            <p class="text-[10px] uppercase tracking-wider text-slate-500">Next retry</p>
            <p class="mt-1.5 text-xs font-medium text-slate-200">{{ $delivery->next_attempt_at?->diffForHumans() ?? 'None' }}</p>
        </div>
        <div class="rounded-2xl border border-white/5 bg-slate-900/60 p-4">
            <p class="text-[10px] uppercase tracking-wider text-slate-500">Last attempt</p>
            <p class="mt-1.5 text-xs font-medium text-slate-200">{{ $delivery->last_attempt_at?->diffForHumans() ?? 'Queued' }}</p>
        </div>
    </div>

    @if ($delivery->error_message)
        <div class="mt-5 flex items-start gap-3 rounded-2xl border border-rose-400/20 bg-rose-400/10 px-4 py-3 text-sm text-rose-200">
            <x-ui.icon name="alert" class="mt-0.5 size-4 shrink-0" />
            <p>{{ $delivery->error_message }}</p>
        </div>
    @endif

    <div class="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-3">
        <section class="rounded-2xl border border-white/5 bg-slate-900/60 p-6 shadow-xl shadow-black/10">
            <h2 class="text-base font-semibold text-white">Endpoint</h2>
            <a href="{{ route('endpoints.show', $delivery->endpoint) }}" class="mt-3 block text-sm font-medium text-indigo-300 hover:text-indigo-200">{{ $delivery->endpoint->name }}</a>
            <p class="mt-1 break-all font-mono text-[11px] leading-5 text-slate-500">{{ $delivery->endpoint->url }}</p>

            <dl class="mt-5 space-y-3 border-t border-white/5 pt-4 text-xs">
                <div class="flex items-center justify-between gap-3">
                    <dt class="text-slate-500">Event type</dt>
                    <dd class="text-slate-300">{{ $delivery->event->event_type }}</dd>
                </div>
                <div class="flex items-center justify-between gap-3">
                    <dt class="text-slate-500">Source</dt>
                    <dd class="text-slate-300">{{ $delivery->event->source?->name ?? 'Test console' }}</dd>
                </div>
                <div class="flex items-center justify-between gap-3">
                    <dt class="text-slate-500">Idempotency key</dt>
                    <dd class="max-w-44 truncate font-mono text-[11px] text-slate-300" title="{{ $delivery->event->idempotency_key }}">{{ $delivery->event->idempotency_key }}</dd>
                </div>
                <div class="flex items-center justify-between gap-3">
                    <dt class="text-slate-500">Created</dt>
                    <dd class="text-slate-300">{{ $delivery->created_at->toDayDateTimeString() }}</dd>
                </div>
                <div class="flex items-center justify-between gap-3">
                    <dt class="text-slate-500">Queue</dt>
                    <dd class="font-mono text-[11px] text-slate-300">{{ $delivery->queueName() }}</dd>
                </div>
                <div class="flex items-center justify-between gap-3">
                    <dt class="text-slate-500">Order key</dt>
                    <dd class="max-w-44 truncate font-mono text-[11px] text-slate-300" title="{{ $delivery->order_key }}">{{ $delivery->order_key ?? 'Ungrouped' }}</dd>
                </div>
                <div class="flex items-center justify-between gap-3">
                    <dt class="text-slate-500">Deferrals</dt>
                    <dd class="text-slate-300">{{ $delivery->deferral_count }}</dd>
                </div>
                <div class="flex items-center justify-between gap-3">
                    <dt class="text-slate-500">Last recovered</dt>
                    <dd class="text-slate-300">{{ $delivery->last_recovered_at?->diffForHumans() ?? 'Never' }}</dd>
                </div>
            </dl>
        </section>

        @php($payloadPreview = $masker->pretty($masker->maskPayload($delivery->event->payload)))

        <section class="rounded-2xl border border-white/5 bg-slate-900/60 shadow-xl shadow-black/10 xl:col-span-2">
            <div class="flex items-center justify-between gap-3 border-b border-white/5 px-6 py-4">
                <div>
                    <h2 class="text-base font-semibold text-white">Event payload</h2>
                    <p class="mt-0.5 text-xs text-slate-500">The payload signed and sent on every attempt, masked for safe viewing.</p>
                </div>
                <button type="button" data-copy="#delivery-payload" class="inline-flex items-center gap-1.5 rounded-lg border border-white/10 px-2.5 py-1.5 text-[11px] text-slate-400 transition hover:text-white">
                    <x-ui.icon name="copy" class="size-3.5" /> Copy
                </button>
                <textarea id="delivery-payload" class="hidden">{{ $payloadPreview }}</textarea>
            </div>
            <pre class="max-h-80 overflow-auto px-6 py-5 font-mono text-xs leading-6 text-slate-300">{{ $payloadPreview }}</pre>
        </section>
    </div>

    <section class="mt-6 rounded-2xl border border-white/5 bg-slate-900/60 p-6 shadow-xl shadow-black/10">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-base font-semibold text-white">Attempt timeline</h2>
                <p class="mt-0.5 text-xs text-slate-500">Full audit log of every outbound HTTP request.</p>
            </div>
            <span class="rounded-full bg-white/5 px-2.5 py-1 text-[11px] text-slate-400">{{ $delivery->attempts->count() }} attempts recorded</span>
        </div>

        @if ($delivery->attempts->isEmpty())
            <div class="mt-5">
                <x-ui.empty-state title="No attempts yet" description="The queue worker will record an attempt when it processes this delivery." icon="clock" />
            </div>
        @else
            <ol class="mt-6 space-y-4 border-l border-white/10 pl-6">
                @foreach ($delivery->attempts->sortByDesc('attempt_number') as $attempt)
                    <li class="relative">
                        <span class="absolute -left-[31px] top-4 size-3 rounded-full ring-4 ring-slate-900 {{ $attempt->successful ? 'bg-emerald-400' : 'bg-rose-400' }}"></span>

                        <div class="rounded-xl border border-white/5 bg-slate-950/40 p-4">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex items-center gap-2">
                                    <span class="text-sm font-semibold text-white">Attempt #{{ $attempt->attempt_number }}</span>
                                    <span class="rounded-full px-2 py-0.5 text-[10px] font-medium {{ $attempt->successful ? 'bg-emerald-400/10 text-emerald-300 ring-1 ring-inset ring-emerald-400/20' : 'bg-rose-400/10 text-rose-300 ring-1 ring-inset ring-rose-400/20' }}">
                                        {{ $attempt->successful ? 'Success' : 'Failed' }}
                                    </span>
                                </div>
                                <div class="flex items-center gap-3 text-[11px] text-slate-500">
                                    <span>{{ $attempt->response_status ? 'HTTP '.$attempt->response_status : 'No response' }}</span>
                                    <span>{{ $attempt->duration_ms }} ms</span>
                                    <span>{{ $attempt->attempted_at->toDayDateTimeString() }}</span>
                                </div>
                            </div>

                            @if ($attempt->error_message)
                                <p class="mt-2 text-xs text-rose-300">{{ $masker->maskText($attempt->error_message) }}</p>
                            @endif

                            <div class="mt-3 flex flex-wrap gap-4 text-[11px]">
                                @if ($attempt->response_body)
                                    <details class="w-full">
                                        <summary class="cursor-pointer font-medium text-indigo-300 hover:text-indigo-200">Response body</summary>
                                        <pre class="mt-2 max-h-52 overflow-auto rounded-lg border border-white/5 bg-slate-950/70 p-3 font-mono text-[10px] leading-5 text-slate-400">{{ $masker->maskRawPayload($attempt->response_body) }}</pre>
                                    </details>
                                @endif
                                @if ($attempt->request_headers)
                                    <details class="w-full">
                                        <summary class="cursor-pointer font-medium text-slate-400 hover:text-slate-300">Signed request headers</summary>
                                        <pre class="mt-2 max-h-60 overflow-auto rounded-lg border border-white/5 bg-slate-950/70 p-3 font-mono text-[10px] leading-5 text-slate-400">{{ $masker->pretty($masker->maskHeaders($attempt->request_headers)) }}</pre>
                                    </details>
                                @endif
                                <a href="{{ route('deliveries.inspect', ['delivery' => $delivery, 'attempt' => $attempt->attempt_number]) }}" class="inline-flex items-center gap-1 font-medium text-indigo-300 hover:text-indigo-200">
                                    <x-ui.icon name="code" class="size-3.5" /> Inspect attempt
                                </a>
                            </div>
                        </div>
                    </li>
                @endforeach
            </ol>
        @endif
    </section>
</x-layouts.app>
