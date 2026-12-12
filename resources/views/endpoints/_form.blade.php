@php
    $editing = isset($endpoint) && $endpoint->exists;
    $inputClass = 'mt-1.5 block w-full rounded-xl border border-white/10 bg-slate-950/60 px-3.5 py-2.5 text-sm text-white shadow-inner shadow-black/20 placeholder:text-slate-600 focus:border-indigo-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/25';
    $eventTypes = old('event_types', $editing ? implode(', ', $endpoint->event_types ?? []) : '');
@endphp

<div class="space-y-5">
    <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
        <div>
            <label for="name" class="block text-xs font-medium text-slate-300">Endpoint name</label>
            <input id="name" name="name" type="text" required value="{{ old('name', $endpoint->name ?? '') }}"
                   placeholder="CRM Sync"
                   class="{{ $inputClass }} @error('name') border-rose-400/60 @enderror">
        </div>

        <div>
            <label for="url" class="block text-xs font-medium text-slate-300">Destination URL</label>
            <input id="url" name="url" type="url" required value="{{ old('url', $endpoint->url ?? '') }}"
                   placeholder="https://crm.example.com/webhooks"
                   class="{{ $inputClass }} @error('url') border-rose-400/60 @enderror">
            <p class="mt-1 text-[11px] text-slate-500">Must respond with a 2xx status to be marked as delivered.</p>
        </div>

        <div>
            <label for="secret" class="block text-xs font-medium text-slate-300">
                Signing secret
                @if ($editing)
                    <span class="font-normal text-slate-500">(leave blank to keep)</span>
                @endif
            </label>
            <input id="secret" name="secret" type="password" autocomplete="new-password"
                   placeholder="{{ $editing ? 'Enter a new value to rotate the secret' : 'Leave blank to generate a secure secret' }}"
                   class="{{ $inputClass }} @error('secret') border-rose-400/60 @enderror">
            <p class="mt-1 text-[11px] text-slate-500">Used to sign outbound requests with <code class="font-mono text-slate-400">t=…,v1=…</code>.</p>
        </div>

        <div>
            <label for="event_types" class="block text-xs font-medium text-slate-300">Event types</label>
            <input id="event_types" name="event_types" type="text" value="{{ $eventTypes }}"
                   placeholder="order.created, payment.succeeded"
                   class="{{ $inputClass }} @error('event_types') border-rose-400/60 @enderror">
            <p class="mt-1 text-[11px] text-slate-500">Comma separated. Leave blank or use <code class="font-mono text-slate-400">*</code> to receive all events.</p>
        </div>

        <div>
            <label for="max_attempts" class="block text-xs font-medium text-slate-300">Max attempts</label>
            <input id="max_attempts" name="max_attempts" type="number" min="1" max="10" required
                   value="{{ old('max_attempts', $endpoint->max_attempts ?? config('webhooks.retry.default_max_attempts')) }}"
                   class="{{ $inputClass }} @error('max_attempts') border-rose-400/60 @enderror">
            <p class="mt-1 text-[11px] text-slate-500">Includes the initial attempt. Retry delays: {{ implode('s, ', config('webhooks.retry.delays')) }}s.</p>
        </div>

        <div>
            <label for="timeout_seconds" class="block text-xs font-medium text-slate-300">Request timeout (seconds)</label>
            <input id="timeout_seconds" name="timeout_seconds" type="number" min="2" max="60" required
                   value="{{ old('timeout_seconds', $endpoint->timeout_seconds ?? config('webhooks.retry.default_timeout_seconds')) }}"
                   class="{{ $inputClass }} @error('timeout_seconds') border-rose-400/60 @enderror">
        </div>
    </div>

    <div class="rounded-2xl border border-white/5 bg-white/[0.02] p-5">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h3 class="text-sm font-semibold text-white">Queue & rate controls</h3>
                <p class="mt-0.5 text-[11px] text-slate-500">Isolate this endpoint on its own queue and protect it with a circuit breaker.</p>
            </div>
            <span class="rounded-full bg-indigo-400/10 px-2.5 py-1 text-[10px] font-medium text-indigo-200 ring-1 ring-inset ring-indigo-400/20">Reliability</span>
        </div>

        <div class="mt-4 grid grid-cols-1 gap-5 md:grid-cols-2 xl:grid-cols-3">
            <div>
                <label for="queue_priority" class="block text-xs font-medium text-slate-300">Queue priority</label>
                <select id="queue_priority" name="queue_priority" class="{{ $inputClass }} @error('queue_priority') border-rose-400/60 @enderror">
                    @foreach (\App\Enums\QueuePriority::cases() as $priority)
                        <option value="{{ $priority->value }}" @selected(old('queue_priority', $editing ? ($endpoint->queue_priority?->value ?? 'normal') : 'normal') === $priority->value)>
                            {{ $priority->label() }} · {{ $priority->queueName() }}
                        </option>
                    @endforeach
                </select>
                <p class="mt-1 text-[11px] text-slate-500">High-priority queues should be consumed first by your workers.</p>
            </div>

            <div>
                <label for="queue_name" class="block text-xs font-medium text-slate-300">Custom queue name</label>
                <input id="queue_name" name="queue_name" type="text" value="{{ old('queue_name', $endpoint->queue_name ?? '') }}"
                       placeholder="e.g. webhooks.crm"
                       class="{{ $inputClass }} @error('queue_name') border-rose-400/60 @enderror">
                <p class="mt-1 text-[11px] text-slate-500">Optional. Per-endpoint queues isolate noisy destinations.</p>
            </div>

            <div>
                <label for="max_requests_per_second" class="block text-xs font-medium text-slate-300">Max requests / second</label>
                <input id="max_requests_per_second" name="max_requests_per_second" type="number" min="1" max="1000" required
                       value="{{ old('max_requests_per_second', $endpoint->max_requests_per_second ?? config('webhooks.rate_limit.max_requests_per_second')) }}"
                       class="{{ $inputClass }} @error('max_requests_per_second') border-rose-400/60 @enderror">
            </div>

            <div>
                <label for="max_concurrent_requests" class="block text-xs font-medium text-slate-300">Max concurrent requests</label>
                <input id="max_concurrent_requests" name="max_concurrent_requests" type="number" min="1" max="100" required
                       value="{{ old('max_concurrent_requests', $endpoint->max_concurrent_requests ?? config('webhooks.rate_limit.max_concurrent_requests')) }}"
                       class="{{ $inputClass }} @error('max_concurrent_requests') border-rose-400/60 @enderror">
                <p class="mt-1 text-[11px] text-slate-500">Excess work is deferred with backpressure instead of overloading the endpoint.</p>
            </div>

            <div>
                <label for="circuit_failure_threshold" class="block text-xs font-medium text-slate-300">Circuit failure threshold</label>
                <input id="circuit_failure_threshold" name="circuit_failure_threshold" type="number" min="1" max="100" required
                       value="{{ old('circuit_failure_threshold', $endpoint->circuit_failure_threshold ?? config('webhooks.circuit_breaker.failure_threshold')) }}"
                       class="{{ $inputClass }} @error('circuit_failure_threshold') border-rose-400/60 @enderror">
                <p class="mt-1 text-[11px] text-slate-500">Consecutive failures before the circuit opens.</p>
            </div>

            <div>
                <label for="circuit_cooldown_seconds" class="block text-xs font-medium text-slate-300">Circuit cooldown (seconds)</label>
                <input id="circuit_cooldown_seconds" name="circuit_cooldown_seconds" type="number" min="5" max="86400" required
                       value="{{ old('circuit_cooldown_seconds', $endpoint->circuit_cooldown_seconds ?? config('webhooks.circuit_breaker.cooldown_seconds')) }}"
                       class="{{ $inputClass }} @error('circuit_cooldown_seconds') border-rose-400/60 @enderror">
                <p class="mt-1 text-[11px] text-slate-500">While open, deliveries wait for the cooldown before probing again.</p>
            </div>
        </div>

        <div class="mt-5 grid grid-cols-1 gap-5 md:grid-cols-[auto_1fr]">
            <label class="flex items-center gap-3 rounded-xl border border-white/5 bg-slate-950/40 px-4 py-3">
                <input type="hidden" name="ordering_enabled" value="0">
                <input type="checkbox" name="ordering_enabled" value="1" @checked(old('ordering_enabled', $endpoint->ordering_enabled ?? false))
                       class="size-4 rounded border-white/15 bg-slate-950 text-indigo-500 focus:ring-indigo-500/30">
                <span>
                    <span class="block text-sm font-medium text-slate-200">Enforce event ordering</span>
                    <span class="block text-[11px] text-slate-500">Deliver events for the same key one at a time, in received order.</span>
                </span>
            </label>

            <div>
                <label for="ordering_key_path" class="block text-xs font-medium text-slate-300">Ordering key path</label>
                <input id="ordering_key_path" name="ordering_key_path" type="text" required
                       value="{{ old('ordering_key_path', $endpoint->ordering_key_path ?? config('webhooks.ordering.default_key_path')) }}"
                       placeholder="data.order_id"
                       class="{{ $inputClass }} @error('ordering_key_path') border-rose-400/60 @enderror">
                <p class="mt-1 text-[11px] text-slate-500">Dot notation into the JSON payload. Events with the same value form an ordered chain.</p>
            </div>
        </div>
    </div>

    <div>
        <label for="description" class="block text-xs font-medium text-slate-300">Description</label>
        <textarea id="description" name="description" rows="3"
                  placeholder="What consumes this webhook?"
                  class="{{ $inputClass }} @error('description') border-rose-400/60 @enderror">{{ old('description', $endpoint->description ?? '') }}</textarea>
    </div>

    <label class="flex items-center gap-3 rounded-xl border border-white/5 bg-white/[0.02] px-4 py-3">
        <input type="hidden" name="is_active" value="0">
        <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $endpoint->is_active ?? true))
               class="size-4 rounded border-white/15 bg-slate-950 text-indigo-500 focus:ring-indigo-500/30">
        <span>
            <span class="block text-sm font-medium text-slate-200">Enable deliveries</span>
            <span class="block text-[11px] text-slate-500">Paused endpoints are skipped when events fan out.</span>
        </span>
    </label>
</div>

<div class="mt-6 flex items-center justify-between gap-3 border-t border-white/5 pt-5">
    <a href="{{ $editing ? route('endpoints.show', $endpoint) : route('endpoints.index') }}" class="text-sm font-medium text-slate-400 transition hover:text-white">Cancel</a>
    <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-indigo-500 px-4 py-2 text-sm font-semibold text-white shadow-lg shadow-indigo-900/30 transition hover:bg-indigo-400">
        <x-ui.icon name="check" class="size-4" />
        {{ $editing ? 'Save changes' : 'Create endpoint' }}
    </button>
</div>
