<x-layouts.app :title="$endpoint->name">
    <x-ui.page-header
        eyebrow="Endpoint"
        :title="$endpoint->name"
        :description="$endpoint->description ?: 'Outbound webhook destination'"
    >
        <a href="{{ route('endpoints.edit', $endpoint) }}" class="inline-flex items-center gap-2 rounded-xl border border-white/10 bg-white/[0.03] px-3.5 py-2 text-sm font-medium text-slate-300 transition hover:border-white/20 hover:text-white">
            <x-ui.icon name="code" class="size-4" />
            Edit
        </a>
        @if ($endpoint->is_active)
            <form method="POST" action="{{ route('endpoints.test', $endpoint) }}">
                @csrf
                <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-indigo-500 px-3.5 py-2 text-sm font-semibold text-white shadow-lg shadow-indigo-900/30 transition hover:bg-indigo-400">
                    <x-ui.icon name="send" class="size-4" />
                    Send test ping
                </button>
            </form>
        @endif
    </x-ui.page-header>

    @php
        $healthGrade = match ($health['grade']) {
            'healthy' => ['label' => 'Healthy', 'classes' => 'bg-emerald-400/10 text-emerald-300 ring-emerald-400/20'],
            'good' => ['label' => 'Good', 'classes' => 'bg-sky-400/10 text-sky-300 ring-sky-400/20'],
            'degraded' => ['label' => 'Degraded', 'classes' => 'bg-amber-400/10 text-amber-300 ring-amber-400/20'],
            default => ['label' => 'Critical', 'classes' => 'bg-rose-400/10 text-rose-300 ring-rose-400/20'],
        };
        $healthRing = match ($health['grade']) {
            'healthy' => 'from-emerald-500 to-emerald-300',
            'good' => 'from-sky-500 to-sky-300',
            'degraded' => 'from-amber-500 to-amber-300',
            default => 'from-rose-500 to-rose-300',
        };
    @endphp

    <section class="mt-6 rounded-2xl border border-white/5 bg-slate-900/60 p-6 shadow-xl shadow-black/10">
        <div class="flex flex-wrap items-center justify-between gap-6">
            <div class="flex items-center gap-4">
                <div class="grid size-16 place-items-center rounded-2xl bg-gradient-to-br {{ $healthRing }} text-2xl font-bold text-white shadow-lg">
                    {{ $health['score'] }}
                </div>
                <div>
                    <h2 class="text-base font-semibold text-white">Endpoint health score</h2>
                    <p class="mt-0.5 text-xs text-slate-500">
                        {{ $health['finished_deliveries'] }} finished deliveries · window {{ $health['window'] }} ·
                        scored {{ $health['computed_at']->diffForHumans() }}
                    </p>
                    <span class="mt-2 inline-flex rounded-full px-2.5 py-0.5 text-[11px] font-medium ring-1 ring-inset {{ $healthGrade['classes'] }}">{{ $healthGrade['label'] }}</span>
                </div>
            </div>

            <div class="grid flex-1 grid-cols-1 gap-3 sm:grid-cols-5">
                @foreach ($health['factors'] as $factor)
                    <div class="rounded-xl border border-white/5 bg-slate-950/40 p-3">
                        <p class="text-[10px] uppercase tracking-wider text-slate-500">{{ $factor['label'] }}</p>
                        <p class="mt-1 text-sm font-semibold text-white">{{ $factor['score'] }}<span class="text-[10px] font-normal text-slate-500"> /100</span></p>
                        <div class="mt-1.5 h-1 overflow-hidden rounded-full bg-slate-800">
                            <div class="h-full rounded-full {{ $factor['score'] >= 90 ? 'bg-emerald-400' : ($factor['score'] >= 60 ? 'bg-amber-400' : 'bg-rose-400') }}" style="width: {{ $factor['score'] }}%"></div>
                        </div>
                        <p class="mt-1 text-[10px] text-slate-500">{{ $factor['detail'] }} · weight {{ $factor['weight'] }}%</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    <div class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="rounded-2xl border border-white/5 bg-slate-900/60 p-5">
            <p class="text-[11px] uppercase tracking-wider text-slate-500">Delivered</p>
            <p class="mt-2 text-2xl font-semibold text-emerald-300">{{ number_format($deliveryStats[\App\Enums\DeliveryStatus::Succeeded->value] ?? 0) }}</p>
        </div>
        <div class="rounded-2xl border border-white/5 bg-slate-900/60 p-5">
            <p class="text-[11px] uppercase tracking-wider text-slate-500">Failed</p>
            <p class="mt-2 text-2xl font-semibold text-rose-300">{{ number_format($deliveryStats[\App\Enums\DeliveryStatus::Failed->value] ?? 0) }}</p>
        </div>
        <div class="rounded-2xl border border-white/5 bg-slate-900/60 p-5">
            <p class="text-[11px] uppercase tracking-wider text-slate-500">Pending / retrying</p>
            <p class="mt-2 text-2xl font-semibold text-amber-300">{{ number_format($deliveryStats[\App\Enums\DeliveryStatus::Pending->value] ?? 0) }}</p>
        </div>
        <div class="rounded-2xl border border-white/5 bg-slate-900/60 p-5">
            <p class="text-[11px] uppercase tracking-wider text-slate-500">Last success</p>
            <p class="mt-2 text-sm font-semibold text-white">{{ $endpoint->last_success_at?->diffForHumans() ?? 'Never' }}</p>
            <p class="mt-1 text-[11px] text-slate-500">Last failure: {{ $endpoint->last_failure_at?->diffForHumans() ?? '—' }}</p>
        </div>
    </div>

    <div class="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-3">
        <section class="rounded-2xl border border-white/5 bg-slate-900/60 p-6 shadow-xl shadow-black/10 xl:col-span-2">
            <h2 class="text-base font-semibold text-white">Destination</h2>
            <div class="mt-4 flex items-center gap-2 rounded-xl border border-white/5 bg-slate-950/60 py-2.5 pl-3.5 pr-2">
                <code class="min-w-0 flex-1 truncate text-xs text-slate-300">{{ $endpoint->url }}</code>
                <button type="button" data-copy="#endpoint-url" class="inline-flex shrink-0 items-center gap-1.5 rounded-lg bg-white/5 px-2.5 py-1.5 text-[11px] font-medium text-slate-300 transition hover:bg-white/10 hover:text-white">
                    <x-ui.icon name="copy" class="size-3.5" /> Copy
                </button>
                <input id="endpoint-url" type="hidden" value="{{ $endpoint->url }}">
            </div>

            <dl class="mt-5 grid grid-cols-1 gap-4 text-xs sm:grid-cols-3">
                <div class="rounded-xl border border-white/5 bg-white/[0.02] p-3.5">
                    <dt class="text-slate-500">Event filter</dt>
                    <dd class="mt-1 text-slate-300">{{ $endpoint->eventTypeList() }}</dd>
                </div>
                <div class="rounded-xl border border-white/5 bg-white/[0.02] p-3.5">
                    <dt class="text-slate-500">Retry policy</dt>
                    <dd class="mt-1 text-slate-300">{{ $endpoint->max_attempts }} attempts · {{ $endpoint->timeout_seconds }}s timeout</dd>
                </div>
                <div class="rounded-xl border border-white/5 bg-white/[0.02] p-3.5">
                    <dt class="text-slate-500">Outbound signing</dt>
                    <dd class="mt-1 text-slate-300">{{ $endpoint->secret ? 'HMAC SHA-256 enabled' : 'Not configured' }}</dd>
                </div>
            </dl>
        </section>

        <section class="rounded-2xl border border-white/5 bg-slate-900/60 p-6 shadow-xl shadow-black/10">
            <h2 class="text-base font-semibold text-white">Verifying deliveries</h2>
            <p class="mt-1 text-xs leading-5 text-slate-500">Recompute the HMAC over the timestamp and raw body, then compare in constant time.</p>
            <pre class="mt-4 overflow-x-auto rounded-xl border border-white/5 bg-slate-950/70 p-3.5 text-[11px] leading-5 text-emerald-200"><code>$timestamp = $request->header('X-Webhook-Timestamp');
$payload   = $request->getContent();
$expected  = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);

hash_equals($expected, $digest);</code></pre>
            <a href="{{ route('docs') }}#outbound-signature" class="mt-4 inline-flex items-center gap-1 text-xs font-medium text-indigo-300 transition hover:text-indigo-200">
                Read the integration guide
                <x-ui.icon name="arrow-right" class="size-3.5" />
            </a>
        </section>
    </div>

    <section class="mt-6 rounded-2xl border border-white/5 bg-slate-900/60 p-6 shadow-xl shadow-black/10">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-base font-semibold text-white">Reliability controls</h2>
                <p class="mt-0.5 text-xs text-slate-500">Queue isolation, rate limits, circuit breaker, and event ordering for this destination.</p>
            </div>
            <div class="flex items-center gap-2">
                <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[11px] font-medium ring-1 ring-inset {{ $endpoint->circuit_state->badgeClasses() }}">
                    <span class="size-1.5 rounded-full {{ $endpoint->circuit_state->dotClasses() }}"></span>
                    Circuit {{ strtolower($endpoint->circuit_state->label()) }}
                </span>
                @if ($endpoint->circuit_state !== \App\Enums\CircuitState::Closed || $endpoint->consecutive_failures > 0)
                    <form method="POST" action="{{ route('endpoints.circuit.reset', $endpoint) }}">
                        @csrf
                        <button type="submit" class="rounded-lg border border-white/10 px-2.5 py-1.5 text-[11px] font-medium text-slate-300 transition hover:border-emerald-400/40 hover:text-emerald-200">Reset circuit</button>
                    </form>
                @endif
            </div>
        </div>

        <div class="mt-5 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <div class="rounded-xl border border-white/5 bg-white/[0.02] p-4">
                <p class="text-[10px] uppercase tracking-wider text-slate-500">Queue</p>
                <p class="mt-1.5 font-mono text-xs text-slate-200">{{ $endpoint->queueName() }}</p>
                <p class="mt-1 text-[11px] text-slate-500">{{ $endpoint->queue_priority?->label() ?? 'Normal' }} priority</p>
            </div>
            <div class="rounded-xl border border-white/5 bg-white/[0.02] p-4">
                <p class="text-[10px] uppercase tracking-wider text-slate-500">Rate limits</p>
                <p class="mt-1.5 text-xs text-slate-200">{{ $endpoint->max_requests_per_second }} req/s</p>
                <p class="mt-1 text-[11px] text-slate-500">{{ $endpoint->max_concurrent_requests }} concurrent max</p>
            </div>
            <div class="rounded-xl border border-white/5 bg-white/[0.02] p-4">
                <p class="text-[10px] uppercase tracking-wider text-slate-500">Circuit breaker</p>
                <p class="mt-1.5 text-xs text-slate-200">{{ $endpoint->consecutive_failures }}/{{ $endpoint->circuit_failure_threshold }} failures</p>
                <p class="mt-1 text-[11px] text-slate-500">
                    @if ($endpoint->cooldownRemainingSeconds() > 0)
                        Cooling down for {{ $endpoint->cooldownRemainingSeconds() }}s
                    @else
                        {{ $endpoint->circuit_cooldown_seconds }}s cooldown
                    @endif
                </p>
            </div>
            <div class="rounded-xl border border-white/5 bg-white/[0.02] p-4">
                <p class="text-[10px] uppercase tracking-wider text-slate-500">Event ordering</p>
                <p class="mt-1.5 text-xs text-slate-200">{{ $endpoint->ordering_enabled ? 'Enabled' : 'Disabled' }}</p>
                <p class="mt-1 text-[11px] text-slate-500">{{ $endpoint->ordering_enabled ? $endpoint->ordering_key_path : 'Events dispatch independently' }}</p>
            </div>
        </div>
    </section>

    <section class="mt-6 overflow-hidden rounded-2xl border border-white/5 bg-slate-900/60 shadow-xl shadow-black/10">
        <div class="flex items-center justify-between gap-3 border-b border-white/5 px-6 py-4">
            <div>
                <h2 class="text-base font-semibold text-white">Delivery history</h2>
                <p class="mt-0.5 text-xs text-slate-500">Each row is one event delivered to this endpoint.</p>
            </div>
        </div>

        @if ($deliveries->isEmpty())
            <div class="p-6">
                <x-ui.empty-state title="No deliveries yet" description="Send a test ping or wait for a matching event." icon="send" />
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full text-left text-sm">
                    <thead class="bg-white/[0.02] text-[11px] uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-6 py-3 font-medium">Event</th>
                            <th class="px-4 py-3 font-medium">Source</th>
                            <th class="px-4 py-3 font-medium">Attempts</th>
                            <th class="px-4 py-3 font-medium">Status</th>
                            <th class="px-6 py-3 text-right font-medium">Last attempt</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/5">
                        @foreach ($deliveries as $delivery)
                            <tr class="transition hover:bg-white/[0.02]">
                                <td class="px-6 py-3.5">
                                    <a href="{{ route('deliveries.show', $delivery) }}" class="font-medium text-slate-200 hover:text-white">{{ $delivery->event->event_type }}</a>
                                    <span class="mt-0.5 block font-mono text-[11px] text-slate-500">{{ $delivery->uuid }}</span>
                                </td>
                                <td class="px-4 py-3.5 text-slate-400">{{ $delivery->event->source?->name ?? 'Test console' }}</td>
                                <td class="px-4 py-3.5 text-slate-400">{{ $delivery->attempt_count }}/{{ $delivery->max_attempts }}</td>
                                <td class="px-4 py-3.5"><x-ui.status-badge :status="$delivery->status" /></td>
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
