<x-layouts.app :title="'Inspector '.$delivery->uuid">
    <x-ui.page-header
        eyebrow="Request inspector"
        :title="$delivery->event->event_type"
        :description="$delivery->uuid"
    >
        <a href="{{ route('deliveries.show', $delivery) }}" class="inline-flex items-center gap-2 rounded-xl border border-white/10 px-3.5 py-2 text-sm font-medium text-slate-400 transition hover:border-white/20 hover:text-white">
            Back to delivery
        </a>
        @if ($reveal)
            <a href="{{ route('deliveries.inspect', ['delivery' => $delivery, 'attempt' => $attempt?->attempt_number]) }}" class="inline-flex items-center gap-2 rounded-xl border border-amber-400/20 bg-amber-400/10 px-3.5 py-2 text-sm font-medium text-amber-200 transition hover:bg-amber-400/20">
                <x-ui.icon name="shield" class="size-4" />
                Mask sensitive data
            </a>
        @else
            <a href="{{ route('deliveries.inspect', ['delivery' => $delivery, 'attempt' => $attempt?->attempt_number, 'reveal' => 1]) }}" onclick="return confirm('Reveal sensitive values? Make sure nobody else can see this screen.')" class="inline-flex items-center gap-2 rounded-xl border border-white/10 bg-white/[0.03] px-3.5 py-2 text-sm font-medium text-slate-300 transition hover:border-white/20 hover:text-white">
                <x-ui.icon name="shield" class="size-4 text-amber-300" />
                Reveal sensitive data
            </a>
        @endif
    </x-ui.page-header>

    <div class="mt-5 flex flex-wrap items-start justify-between gap-3 rounded-2xl border px-4 py-3 text-sm {{ $reveal ? 'border-amber-400/20 bg-amber-400/10 text-amber-200' : 'border-emerald-400/20 bg-emerald-400/10 text-emerald-200' }}">
        <div class="flex items-start gap-3">
            <x-ui.icon :name="$reveal ? 'alert' : 'shield'" class="mt-0.5 size-4 shrink-0" />
            <div>
                <p class="font-medium">{{ $reveal ? 'Sensitive values are visible' : 'Sensitive values are masked' }}</p>
                <p class="mt-0.5 {{ $reveal ? 'text-amber-200/90' : 'text-emerald-200/90' }}">
                    {{ $reveal
                        ? 'Authorization headers, cookies, API keys, tokens, and secret-looking payload fields are shown in clear text for this request only.'
                        : 'Header names such as authorization, cookie, and x-api-key are hidden, along with payload keys like password, token, secret, and card number.' }}
                </p>
            </div>
        </div>
        <span class="rounded-full bg-black/10 px-2.5 py-1 text-[10px] font-medium uppercase tracking-wider">{{ $reveal ? 'Unmasked' : 'Masked' }}</span>
    </div>

    @if ($delivery->attempts->isEmpty())
        <div class="mt-6 rounded-2xl border border-white/5 bg-slate-900/60 p-6">
            <x-ui.empty-state title="No request attempts yet" description="The inspector is populated when a queue worker sends this delivery. You can still inspect the stored event payload below." icon="clock" />
        </div>
    @endif

    <div class="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-6">
        <div class="rounded-2xl border border-white/5 bg-slate-900/60 p-4">
            <p class="text-[10px] uppercase tracking-wider text-slate-500">Method</p>
            <p class="mt-1.5 font-mono text-sm font-semibold text-indigo-300">POST</p>
        </div>
        <div class="rounded-2xl border border-white/5 bg-slate-900/60 p-4">
            <p class="text-[10px] uppercase tracking-wider text-slate-500">Response status</p>
            <p class="mt-1.5 text-xl font-semibold {{ $attempt?->successful ? 'text-emerald-300' : 'text-rose-300' }}">{{ $attempt?->response_status ? 'HTTP '.$attempt->response_status : '—' }}</p>
        </div>
        <div class="rounded-2xl border border-white/5 bg-slate-900/60 p-4">
            <p class="text-[10px] uppercase tracking-wider text-slate-500">Duration</p>
            <p class="mt-1.5 text-xl font-semibold text-white">{{ $attempt?->duration_ms !== null ? number_format($attempt->duration_ms).' ms' : '—' }}</p>
        </div>
        <div class="rounded-2xl border border-white/5 bg-slate-900/60 p-4">
            <p class="text-[10px] uppercase tracking-wider text-slate-500">Attempt</p>
            <p class="mt-1.5 text-xl font-semibold text-white">{{ $attempt?->attempt_number ? '#'.$attempt->attempt_number : '—' }}</p>
        </div>
        <div class="rounded-2xl border border-white/5 bg-slate-900/60 p-4">
            <p class="text-[10px] uppercase tracking-wider text-slate-500">Attempted</p>
            <p class="mt-1.5 text-xs font-medium text-slate-200">{{ $attempt?->attempted_at?->toDayDateTimeString() ?? 'Not attempted' }}</p>
        </div>
        <div class="rounded-2xl border border-white/5 bg-slate-900/60 p-4">
            <p class="text-[10px] uppercase tracking-wider text-slate-500">Endpoint</p>
            <p class="mt-1.5 truncate text-xs font-medium text-slate-200" title="{{ $delivery->endpoint->name }}">{{ $delivery->endpoint->name }}</p>
        </div>
    </div>

    @if ($delivery->attempts->isNotEmpty())
        <section class="mt-6 rounded-2xl border border-white/5 bg-slate-900/60 p-4 shadow-xl shadow-black/10">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="text-sm font-semibold text-white">Attempt history</h2>
                    <p class="mt-0.5 text-[11px] text-slate-500">Select an attempt to inspect its exact request and response.</p>
                </div>
                <span class="rounded-full bg-white/5 px-2.5 py-1 text-[11px] text-slate-400">{{ $delivery->attempts->count() }} attempts</span>
            </div>

            <div class="mt-3 flex flex-wrap gap-2">
                @foreach ($attempts as $option)
                    <a href="{{ route('deliveries.inspect', ['delivery' => $delivery, 'attempt' => $option->attempt_number, 'reveal' => $reveal ? 1 : null]) }}"
                       class="inline-flex items-center gap-2 rounded-lg border px-3 py-1.5 text-xs font-medium transition {{ $attempt?->id === $option->id ? 'border-indigo-400/40 bg-indigo-400/10 text-indigo-200' : 'border-white/10 text-slate-400 hover:border-white/20 hover:text-white' }}">
                        <span class="size-1.5 rounded-full {{ $option->successful ? 'bg-emerald-400' : 'bg-rose-400' }}"></span>
                        Attempt #{{ $option->attempt_number }}
                        <span class="text-[10px] opacity-70">{{ $option->response_status ? 'HTTP '.$option->response_status : 'error' }}</span>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    @if ($errorMessage || $errorTrace)
        <section class="mt-6 rounded-2xl border border-rose-400/20 bg-rose-400/10 p-5 text-sm text-rose-200 shadow-xl shadow-black/10">
            <div class="flex items-start gap-3">
                <x-ui.icon name="alert" class="mt-0.5 size-4 shrink-0" />
                <div class="min-w-0">
                    <p class="font-medium">Network or delivery error</p>
                    <p class="mt-1">{{ $errorMessage ?? 'The request failed before a response was recorded.' }}</p>
                    @if ($attempt?->exception_class)
                        <p class="mt-2 font-mono text-[11px] text-rose-300/80">{{ $attempt->exception_class }}</p>
                    @endif
                    @if ($errorTrace)
                        <details class="mt-3">
                            <summary class="cursor-pointer text-xs font-medium text-rose-100 hover:text-white">View error stack</summary>
                            <pre class="mt-2 max-h-72 overflow-auto rounded-xl border border-rose-400/20 bg-slate-950/70 p-3 font-mono text-[10px] leading-5 text-rose-200/80">{{ $errorTrace }}</pre>
                        </details>
                    @endif
                </div>
            </div>
        </section>
    @endif

    <div class="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-2">
        <section class="overflow-hidden rounded-2xl border border-white/5 bg-slate-900/60 shadow-xl shadow-black/10">
            <div class="flex items-center justify-between gap-3 border-b border-white/5 px-6 py-4">
                <div>
                    <h2 class="text-base font-semibold text-white">Request headers</h2>
                    <p class="mt-0.5 text-xs text-slate-500">Headers sent to <span class="font-mono">{{ $delivery->endpoint->url }}</span>.</p>
                </div>
                <button type="button" data-copy="#inspector-request-headers" class="inline-flex items-center gap-1.5 rounded-lg border border-white/10 px-2.5 py-1.5 text-[11px] text-slate-400 transition hover:text-white">
                    <x-ui.icon name="copy" class="size-3.5" /> Copy
                </button>
                <textarea id="inspector-request-headers" class="hidden">{{ $masker->pretty($requestHeaders) }}</textarea>
            </div>
            <pre class="max-h-80 overflow-auto px-6 py-5 font-mono text-[11px] leading-5 text-slate-300">{{ $masker->pretty($requestHeaders) }}</pre>
        </section>

        <section class="overflow-hidden rounded-2xl border border-white/5 bg-slate-900/60 shadow-xl shadow-black/10">
            <div class="flex items-center justify-between gap-3 border-b border-white/5 px-6 py-4">
                <div>
                    <h2 class="text-base font-semibold text-white">Request payload</h2>
                    <p class="mt-0.5 text-xs text-slate-500">Exact JSON body signed with the endpoint secret.</p>
                </div>
                <button type="button" data-copy="#inspector-request-body" class="inline-flex items-center gap-1.5 rounded-lg border border-white/10 px-2.5 py-1.5 text-[11px] text-slate-400 transition hover:text-white">
                    <x-ui.icon name="copy" class="size-3.5" /> Copy
                </button>
                <textarea id="inspector-request-body" class="hidden">{{ $requestBody }}</textarea>
            </div>
            <pre class="max-h-80 overflow-auto px-6 py-5 font-mono text-[11px] leading-5 text-slate-300">{{ $requestBody }}</pre>
        </section>

        <section class="overflow-hidden rounded-2xl border border-white/5 bg-slate-900/60 shadow-xl shadow-black/10">
            <div class="flex items-center justify-between gap-3 border-b border-white/5 px-6 py-4">
                <div>
                    <h2 class="text-base font-semibold text-white">Response headers</h2>
                    <p class="mt-0.5 text-xs text-slate-500">Headers returned by the receiving endpoint.</p>
                </div>
                <button type="button" data-copy="#inspector-response-headers" class="inline-flex items-center gap-1.5 rounded-lg border border-white/10 px-2.5 py-1.5 text-[11px] text-slate-400 transition hover:text-white">
                    <x-ui.icon name="copy" class="size-3.5" /> Copy
                </button>
                <textarea id="inspector-response-headers" class="hidden">{{ $masker->pretty($responseHeaders) }}</textarea>
            </div>
            <pre class="max-h-80 overflow-auto px-6 py-5 font-mono text-[11px] leading-5 text-slate-300">{{ $masker->pretty($responseHeaders) }}</pre>
        </section>

        <section class="overflow-hidden rounded-2xl border border-white/5 bg-slate-900/60 shadow-xl shadow-black/10">
            <div class="flex items-center justify-between gap-3 border-b border-white/5 px-6 py-4">
                <div>
                    <h2 class="text-base font-semibold text-white">Response body</h2>
                    <p class="mt-0.5 text-xs text-slate-500">First {{ number_format((int) config('webhooks.delivery.response_body_limit', 4000)) }} characters are retained.</p>
                </div>
                <button type="button" data-copy="#inspector-response-body" class="inline-flex items-center gap-1.5 rounded-lg border border-white/10 px-2.5 py-1.5 text-[11px] text-slate-400 transition hover:text-white">
                    <x-ui.icon name="copy" class="size-3.5" /> Copy
                </button>
                <textarea id="inspector-response-body" class="hidden">{{ $responseBody }}</textarea>
            </div>
            <pre class="max-h-80 overflow-auto px-6 py-5 font-mono text-[11px] leading-5 text-slate-300">{{ $responseBody ?: 'No response body recorded.' }}</pre>
        </section>
    </div>
</x-layouts.app>
