<x-layouts.app title="Webhook simulator">
    <x-ui.page-header
        eyebrow="Developer tools"
        title="Webhook simulator"
        description="Create and send realistic events without connecting a real provider. Simulated events pass through signature metadata, idempotency, endpoint fan-out, ordering, queues, retries, and the full inspector pipeline."
    >
        <a href="{{ route('events.index') }}" class="inline-flex items-center gap-2 rounded-xl border border-white/10 px-3.5 py-2 text-sm font-medium text-slate-300 transition hover:border-white/20 hover:text-white">
            <x-ui.icon name="bolt" class="size-4 text-indigo-300" />
            View events
        </a>
    </x-ui.page-header>

    @if ($sources->isEmpty())
        <div class="mt-6 rounded-2xl border border-white/5 bg-slate-900/60 p-6">
            <x-ui.empty-state title="Create a source first" description="Simulated events need a source so the app can sign, deduplicate, and fan out the payload." icon="inbox">
                <a href="{{ route('sources.create') }}" class="inline-flex items-center gap-1 rounded-lg bg-indigo-500 px-3 py-2 text-xs font-medium text-white">Create source</a>
            </x-ui.empty-state>
        </div>
    @else
        <div class="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-5">
            <section class="rounded-2xl border border-white/5 bg-slate-900/60 p-6 shadow-xl shadow-black/10 xl:col-span-3">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <h2 class="text-base font-semibold text-white">Compose an event</h2>
                        <p class="mt-0.5 text-xs text-slate-500">The event and data envelope is generated automatically if you only supply data fields.</p>
                    </div>
                    <span class="rounded-full bg-emerald-400/10 px-2.5 py-1 text-[10px] font-medium text-emerald-300 ring-1 ring-inset ring-emerald-400/20">No provider needed</span>
                </div>

                <form method="POST" action="{{ route('simulator.store') }}" class="mt-5 space-y-5">
                    @csrf

                    <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                        <div>
                            <label for="source_id" class="block text-xs font-medium text-slate-300">Source</label>
                            <select id="source_id" name="source_id" required
                                    class="mt-1.5 w-full rounded-xl border border-white/10 bg-slate-950/60 px-3.5 py-2.5 text-sm text-white focus:border-indigo-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/25 @error('source_id') border-rose-400/60 @enderror">
                                @foreach ($sources as $source)
                                    <option value="{{ $source->id }}" @selected((string) old('source_id', $sources->first()->id) === (string) $source->id)>
                                        {{ $source->name }} · {{ $source->slug }}
                                    </option>
                                @endforeach
                            </select>
                            <p class="mt-1 text-[11px] text-slate-500">The source controls idempotency scope and which endpoints match.</p>
                        </div>

                        <div>
                            <label for="event_type" class="block text-xs font-medium text-slate-300">Event type</label>
                            <input id="event_type" name="event_type" list="simulator-event-types" type="text" required
                                   value="{{ old('event_type', 'payment.success') }}"
                                   class="mt-1.5 w-full rounded-xl border border-white/10 bg-slate-950/60 px-3.5 py-2.5 text-sm text-white placeholder:text-slate-600 focus:border-indigo-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/25 @error('event_type') border-rose-400/60 @enderror">
                            <datalist id="simulator-event-types">
                                <option value="order.created"></option>
                                <option value="order.paid"></option>
                                <option value="order.shipped"></option>
                                <option value="payment.success"></option>
                                <option value="payment.failed"></option>
                                <option value="customer.created"></option>
                                <option value="shipment.updated"></option>
                            </datalist>
                        </div>
                    </div>

                    <div>
                        <label for="idempotency_key" class="block text-xs font-medium text-slate-300">Idempotency key <span class="font-normal text-slate-500">(optional)</span></label>
                        <input id="idempotency_key" name="idempotency_key" type="text" value="{{ old('idempotency_key') }}"
                               placeholder="Leave blank to generate one, or reuse a key to test duplicate blocking"
                               class="mt-1.5 w-full rounded-xl border border-white/10 bg-slate-950/60 px-3.5 py-2.5 text-sm text-white placeholder:text-slate-600 focus:border-indigo-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/25 @error('idempotency_key') border-rose-400/60 @enderror">
                    </div>

                    <div>
                        <div class="flex items-center justify-between gap-3">
                            <label for="payload" class="block text-xs font-medium text-slate-300">Event payload</label>
                            <span class="text-[11px] text-slate-500">JSON object</span>
                        </div>
                        <textarea id="payload" name="payload" rows="14" required spellcheck="false"
                                  class="mt-1.5 w-full rounded-xl border border-white/10 bg-slate-950/70 px-3.5 py-3 font-mono text-xs leading-5 text-slate-300 focus:border-indigo-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/25 @error('payload') border-rose-400/60 @enderror">{{ old('payload', $demoPayload) }}</textarea>
                        <p class="mt-1 text-[11px] text-slate-500">Use the <code class="font-mono text-slate-400">event</code> + <code class="font-mono text-slate-400">data</code> envelope, or just the data fields.</p>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-white/5 pt-5">
                        <p class="text-[11px] leading-5 text-slate-500">The simulated event is marked <span class="rounded bg-indigo-400/10 px-1.5 py-0.5 font-mono text-[10px] text-indigo-200">simulated</span> in the event log.</p>
                        <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-indigo-500 px-4 py-2.5 text-sm font-semibold text-white shadow-lg shadow-indigo-900/30 transition hover:bg-indigo-400">
                            <x-ui.icon name="send" class="size-4" />
                            Send simulated event
                        </button>
                    </div>
                </form>
            </section>

            <aside class="space-y-4 xl:col-span-2">
                <div class="rounded-2xl border border-white/5 bg-slate-900/60 p-5 shadow-xl shadow-black/10">
                    <h2 class="text-base font-semibold text-white">What happens next</h2>
                    <ol class="mt-4 space-y-3 text-xs text-slate-400">
                        <li class="flex gap-3">
                            <span class="grid size-5 shrink-0 place-items-center rounded-full bg-indigo-500/15 text-[10px] font-semibold text-indigo-300">1</span>
                            The payload is ingested with a stable idempotency key and stored as a simulated event.
                        </li>
                        <li class="flex gap-3">
                            <span class="grid size-5 shrink-0 place-items-center rounded-full bg-indigo-500/15 text-[10px] font-semibold text-indigo-300">2</span>
                            Active endpoints that subscribe to the event type receive a delivery on their queue.
                        </li>
                        <li class="flex gap-3">
                            <span class="grid size-5 shrink-0 place-items-center rounded-full bg-indigo-500/15 text-[10px] font-semibold text-indigo-300">3</span>
                            Ordering, rate limits, retries, DLQ capture, and the request inspector all behave exactly like production traffic.
                        </li>
                    </ol>
                </div>

                <div class="rounded-2xl border border-white/5 bg-slate-900/60 p-5 shadow-xl shadow-black/10">
                    <h2 class="text-base font-semibold text-white">Example envelope</h2>
                    <pre class="mt-3 overflow-x-auto rounded-xl border border-white/5 bg-slate-950/70 p-3 font-mono text-[10px] leading-5 text-emerald-200"><code>{
  "event": "payment.success",
  "data": {
    "transaction_id": "TRX-1001",
    "amount": 150000
  }
}</code></pre>
                    <p class="mt-2 text-[11px] leading-5 text-slate-500">A delivery is queued only when an active endpoint matches the event type.</p>
                </div>
            </aside>
        </div>
    @endif

    <section class="mt-6 overflow-hidden rounded-2xl border border-white/5 bg-slate-900/60 shadow-xl shadow-black/10">
        <div class="flex items-center justify-between gap-3 border-b border-white/5 px-6 py-4">
            <div>
                <h2 class="text-base font-semibold text-white">Recent simulated events</h2>
                <p class="mt-0.5 text-xs text-slate-500">Events created from this simulator are flagged so you can tell them apart from provider traffic.</p>
            </div>
            <span class="rounded-full bg-white/5 px-2.5 py-1 text-[11px] text-slate-400">{{ number_format($recent->count()) }} shown</span>
        </div>

        @if ($recent->isEmpty())
            <div class="p-6">
                <x-ui.empty-state title="No simulated events yet" description="Send your first event above. It will appear here and in the event log immediately." icon="bolt" />
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full text-left text-sm">
                    <thead class="bg-white/[0.02] text-[11px] uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-6 py-3 font-medium">Event</th>
                            <th class="px-4 py-3 font-medium">Source</th>
                            <th class="px-4 py-3 font-medium">Deliveries</th>
                            <th class="px-4 py-3 font-medium">Status</th>
                            <th class="px-6 py-3 text-right font-medium">Sent</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/5">
                        @foreach ($recent as $event)
                            <tr class="transition hover:bg-white/[0.02]">
                                <td class="px-6 py-3.5">
                                    <a href="{{ route('events.show', $event) }}" class="font-medium text-slate-200 hover:text-white">{{ $event->event_type }}</a>
                                    <span class="mt-0.5 block font-mono text-[11px] text-slate-500">{{ $event->uuid }}</span>
                                </td>
                                <td class="px-4 py-3.5 text-slate-400">{{ $event->source?->name ?? '—' }}</td>
                                <td class="px-4 py-3.5 text-slate-400">{{ $event->deliveries_count }}</td>
                                <td class="px-4 py-3.5"><x-ui.status-badge :status="$event->status" /></td>
                                <td class="px-6 py-3.5 text-right text-xs text-slate-500">{{ $event->created_at->diffForHumans() }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</x-layouts.app>
