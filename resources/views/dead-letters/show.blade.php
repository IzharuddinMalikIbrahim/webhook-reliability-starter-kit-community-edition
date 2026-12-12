<x-layouts.app :title="'Dead letter '.$deadLetter->uuid">
    <x-ui.page-header
        eyebrow="Dead letter"
        :title="$deadLetter->event_type"
        :description="$deadLetter->uuid"
    >
        <a href="{{ route('dead-letters.index') }}" class="inline-flex items-center gap-2 rounded-xl border border-white/10 px-3.5 py-2 text-sm font-medium text-slate-400 transition hover:border-white/20 hover:text-white">
            Back to dead letters
        </a>
        @if (! $deadLetter->resolved_at)
            <form method="POST" action="{{ route('dead-letters.resolve', $deadLetter) }}">
                @csrf
                <button type="submit" class="inline-flex items-center gap-2 rounded-xl border border-white/10 bg-white/[0.03] px-3.5 py-2 text-sm font-medium text-slate-300 transition hover:border-white/20 hover:text-white">
                    <x-ui.icon name="check" class="size-4" />
                    Mark resolved
                </button>
            </form>
            <form method="POST" action="{{ route('dead-letters.retry', $deadLetter) }}" onsubmit="return confirm('Requeue this dead letter for another delivery attempt?')">
                @csrf
                <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-indigo-500 px-3.5 py-2 text-sm font-semibold text-white shadow-lg shadow-indigo-900/30 transition hover:bg-indigo-400">
                    <x-ui.icon name="refresh" class="size-4" />
                    Retry from DLQ
                </button>
            </form>
        @endif
    </x-ui.page-header>

    <div class="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-6">
        <div class="rounded-2xl border border-white/5 bg-slate-900/60 p-4">
            <p class="text-[10px] uppercase tracking-wider text-slate-500">Error type</p>
            <div class="mt-2">
                <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[10px] font-medium ring-1 ring-inset {{ $deadLetter->error_type->badgeClasses() }}">
                    <span class="size-1.5 rounded-full {{ $deadLetter->error_type->dotClasses() }}"></span>
                    {{ $deadLetter->error_type->label() }}
                </span>
            </div>
        </div>
        <div class="rounded-2xl border border-white/5 bg-slate-900/60 p-4">
            <p class="text-[10px] uppercase tracking-wider text-slate-500">Response</p>
            <p class="mt-1.5 text-xl font-semibold text-rose-300">{{ $deadLetter->response_status ? 'HTTP '.$deadLetter->response_status : '—' }}</p>
        </div>
        <div class="rounded-2xl border border-white/5 bg-slate-900/60 p-4">
            <p class="text-[10px] uppercase tracking-wider text-slate-500">Attempts</p>
            <p class="mt-1.5 text-xl font-semibold text-white">{{ $deadLetter->attempt_count }}</p>
        </div>
        <div class="rounded-2xl border border-white/5 bg-slate-900/60 p-4">
            <p class="text-[10px] uppercase tracking-wider text-slate-500">DLQ retries</p>
            <p class="mt-1.5 text-xl font-semibold text-white">{{ $deadLetter->retry_count }}</p>
        </div>
        <div class="rounded-2xl border border-white/5 bg-slate-900/60 p-4">
            <p class="text-[10px] uppercase tracking-wider text-slate-500">Failed at</p>
            <p class="mt-1.5 text-xs font-medium text-slate-200">{{ $deadLetter->failed_at?->toDayDateTimeString() }}</p>
        </div>
        <div class="rounded-2xl border border-white/5 bg-slate-900/60 p-4">
            <p class="text-[10px] uppercase tracking-wider text-slate-500">State</p>
            <p class="mt-1.5 text-xs font-medium {{ $deadLetter->resolved_at ? 'text-emerald-300' : ($deadLetter->requeued_at ? 'text-amber-300' : 'text-rose-300') }}">
                {{ $deadLetter->resolved_at ? 'Resolved' : ($deadLetter->requeued_at ? 'Requeued '.$deadLetter->requeued_at->diffForHumans() : 'Open') }}
            </p>
        </div>
    </div>

    @if ($deadLetter->error_message)
        <div class="mt-5 flex items-start gap-3 rounded-2xl border border-rose-400/20 bg-rose-400/10 px-4 py-3 text-sm text-rose-200">
            <x-ui.icon name="alert" class="mt-0.5 size-4 shrink-0" />
            <div>
                <p class="font-medium">{{ $deadLetter->error_type->label() }}</p>
                <p class="mt-0.5 text-rose-200/90">{{ $deadLetter->error_message }}</p>
            </div>
        </div>
    @endif

    <div class="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-3">
        <section class="rounded-2xl border border-white/5 bg-slate-900/60 p-6 shadow-xl shadow-black/10">
            <h2 class="text-base font-semibold text-white">Failure context</h2>
            <dl class="mt-4 space-y-3 text-xs">
                <div class="flex items-start justify-between gap-3 border-b border-white/5 pb-3">
                    <dt class="text-slate-500">Source</dt>
                    <dd class="text-right text-slate-300">{{ $deadLetter->source_name ?? 'Unknown' }}</dd>
                </div>
                <div class="flex items-start justify-between gap-3 border-b border-white/5 pb-3">
                    <dt class="text-slate-500">Endpoint</dt>
                    <dd class="max-w-48 text-right text-slate-300">{{ $deadLetter->endpoint_name ?? 'Missing' }}</dd>
                </div>
                <div class="flex items-start justify-between gap-3 border-b border-white/5 pb-3">
                    <dt class="text-slate-500">Event type</dt>
                    <dd class="text-right text-slate-300">{{ $deadLetter->event_type }}</dd>
                </div>
                <div class="flex items-start justify-between gap-3 border-b border-white/5 pb-3">
                    <dt class="text-slate-500">Delivery</dt>
                    <dd class="text-right">
                        @if ($deadLetter->delivery)
                            <a href="{{ route('deliveries.show', $deadLetter->delivery) }}" class="font-mono text-[11px] text-indigo-300 hover:text-indigo-200">{{ $deadLetter->delivery->uuid }}</a>
                        @else
                            <span class="text-slate-500">Deleted</span>
                        @endif
                    </dd>
                </div>
                <div class="flex items-start justify-between gap-3 border-b border-white/5 pb-3">
                    <dt class="text-slate-500">Requeued</dt>
                    <dd class="text-right text-slate-300">{{ $deadLetter->requeued_at?->toDayDateTimeString() ?? 'Never' }}</dd>
                </div>
                <div class="flex items-start justify-between gap-3">
                    <dt class="text-slate-500">Resolved</dt>
                    <dd class="text-right text-slate-300">{{ $deadLetter->resolved_at?->toDayDateTimeString() ?? 'Open' }}</dd>
                </div>
            </dl>

            @if ($deadLetter->delivery)
                <a href="{{ route('deliveries.show', $deadLetter->delivery) }}" class="mt-5 inline-flex w-full items-center justify-center gap-2 rounded-xl border border-white/10 bg-white/[0.03] px-3 py-2 text-xs font-medium text-slate-300 transition hover:border-white/20 hover:text-white">
                    Open delivery audit trail
                    <x-ui.icon name="arrow-right" class="size-3.5" />
                </a>
            @endif
        </section>

        <section class="rounded-2xl border border-white/5 bg-slate-900/60 shadow-xl shadow-black/10 xl:col-span-2">
            <div class="flex items-center justify-between gap-3 border-b border-white/5 px-6 py-4">
                <div>
                    <h2 class="text-base font-semibold text-white">Preserved payload</h2>
                    <p class="mt-0.5 text-xs text-slate-500">The exact JSON body captured when the delivery was exhausted.</p>
                </div>
                <button type="button" data-copy="#dead-letter-payload" class="inline-flex items-center gap-1.5 rounded-lg border border-white/10 px-2.5 py-1.5 text-[11px] text-slate-400 transition hover:text-white">
                    <x-ui.icon name="copy" class="size-3.5" /> Copy
                </button>
                <textarea id="dead-letter-payload" class="hidden">{{ $deadLetter->prettyPayload() }}</textarea>
            </div>
            <pre class="max-h-96 overflow-auto px-6 py-5 font-mono text-xs leading-6 text-slate-300">{{ $deadLetter->prettyPayload() }}</pre>
        </section>
    </div>

    <div class="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-2">
        <section class="rounded-2xl border border-white/5 bg-slate-900/60 shadow-xl shadow-black/10">
            <div class="border-b border-white/5 px-6 py-4">
                <h2 class="text-base font-semibold text-white">Inbound headers</h2>
                <p class="mt-0.5 text-xs text-slate-500">Sensitive headers were redacted at ingestion.</p>
            </div>
            <pre class="max-h-80 overflow-auto px-6 py-5 font-mono text-[11px] leading-5 text-slate-400">{{ json_encode($deadLetter->headers ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
        </section>

        <section class="rounded-2xl border border-white/5 bg-slate-900/60 shadow-xl shadow-black/10">
            <div class="border-b border-white/5 px-6 py-4">
                <h2 class="text-base font-semibold text-white">Endpoint response</h2>
                <p class="mt-0.5 text-xs text-slate-500">The last response returned by the receiving endpoint.</p>
            </div>
            <pre class="max-h-80 overflow-auto px-6 py-5 font-mono text-[11px] leading-5 text-slate-400">{{ $deadLetter->response_body ?: 'No response body captured.' }}</pre>
        </section>
    </div>

    @if ($deadLetter->delivery && $deadLetter->delivery->attempts->isNotEmpty())
        <section class="mt-6 rounded-2xl border border-white/5 bg-slate-900/60 p-6 shadow-xl shadow-black/10">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <h2 class="text-base font-semibold text-white">Attempt history</h2>
                    <p class="mt-0.5 text-xs text-slate-500">Every attempt before the delivery was moved to the dead letter queue.</p>
                </div>
                <span class="rounded-full bg-white/5 px-2.5 py-1 text-[11px] text-slate-400">{{ $deadLetter->delivery->attempts->count() }} attempts</span>
            </div>

            <ol class="mt-6 space-y-4 border-l border-white/10 pl-6">
                @foreach ($deadLetter->delivery->attempts->sortByDesc('attempt_number') as $attempt)
                    <li class="relative">
                        <span class="absolute -left-[31px] top-4 size-3 rounded-full ring-4 ring-slate-900 {{ $attempt->successful ? 'bg-emerald-400' : 'bg-rose-400' }}"></span>
                        <div class="rounded-xl border border-white/5 bg-slate-950/40 p-4">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="text-sm font-semibold text-white">Attempt #{{ $attempt->attempt_number }}</span>
                                <div class="flex items-center gap-3 text-[11px] text-slate-500">
                                    <span>{{ $attempt->response_status ? 'HTTP '.$attempt->response_status : 'No response' }}</span>
                                    <span>{{ $attempt->duration_ms }} ms</span>
                                    <span>{{ $attempt->attempted_at->toDayDateTimeString() }}</span>
                                </div>
                            </div>
                            @if ($attempt->error_message)
                                <p class="mt-2 text-xs text-rose-300">{{ $attempt->error_message }}</p>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ol>
        </section>
    @endif
</x-layouts.app>
