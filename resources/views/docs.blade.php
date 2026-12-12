<x-layouts.app title="Integration guide">
    <x-ui.page-header
        eyebrow="Resources"
        title="Webhook integration guide"
        description="Everything your providers and consumers need to integrate with this reliability layer."
    >
        <a href="{{ $source ? route('sources.show', $source) : route('sources.create') }}" class="inline-flex items-center gap-2 rounded-xl bg-indigo-500 px-3.5 py-2 text-sm font-semibold text-white shadow-lg shadow-indigo-900/30 transition hover:bg-indigo-400">
            <x-ui.icon name="inbox" class="size-4" />
            {{ $source ? 'Open test console' : 'Create a source' }}
        </a>
    </x-ui.page-header>

    <div class="mt-7 grid grid-cols-1 gap-6 lg:grid-cols-[240px_minmax(0,1fr)]">
        <aside class="hidden self-start lg:sticky lg:top-24 lg:block">
            <nav class="rounded-2xl border border-white/5 bg-slate-900/60 p-4">
                <p class="px-2 text-[10px] font-semibold uppercase tracking-[0.18em] text-slate-600">On this page</p>
                <div class="mt-2 space-y-0.5 text-sm">
                    @foreach ([
                        ['inbound-url', '1. Inbound URL'],
                        ['send-event', '2. Send a signed event'],
                        ['verify-signature', '3. Verify signatures'],
                        ['idempotency', '4. Idempotency'],
                        ['retries', '5. Automatic retries'],
                        ['replay', '6. Replay'],
                        ['outbound-signature', '7. Verify outbound calls'],
                        ['operations', '8. Running the app'],
                        ['api-reference', '9. API reference'],
                    ] as [$anchor, $label])
                        <a href="#{{ $anchor }}" class="block rounded-lg px-2 py-1.5 text-xs text-slate-400 transition hover:bg-white/5 hover:text-white">{{ $label }}</a>
                    @endforeach
                </div>
            </nav>
        </aside>

        <div class="space-y-5">
            <section class="rounded-2xl border border-white/5 bg-slate-900/60 p-6 shadow-xl shadow-black/10">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    @foreach ([
                        ['1', 'Create a source', 'Each source gets an inbound URL and signing secret.'],
                        ['2', 'Point your provider', 'Configure the URL and secret in Stripe, Shopify, or your own service.'],
                        ['3', 'Watch deliveries', 'Events fan out to endpoints with automatic retries and replay.'],
                    ] as [$step, $title, $description])
                        <div class="rounded-xl border border-white/5 bg-white/[0.02] p-4">
                            <span class="grid size-7 place-items-center rounded-lg bg-indigo-500/15 text-xs font-semibold text-indigo-300">{{ $step }}</span>
                            <p class="mt-3 text-sm font-medium text-white">{{ $title }}</p>
                            <p class="mt-1 text-xs leading-5 text-slate-500">{{ $description }}</p>
                        </div>
                    @endforeach
                </div>
            </section>

            <section id="inbound-url" class="scroll-mt-24 rounded-2xl border border-white/5 bg-slate-900/60 p-6 shadow-xl shadow-black/10">
                <h2 class="text-base font-semibold text-white">1. Inbound URL</h2>
                <p class="mt-1 text-sm leading-6 text-slate-400">Send a <code class="rounded bg-white/5 px-1.5 py-0.5 font-mono text-xs text-slate-300">POST</code> request with a JSON body to your source URL. The source must be active, otherwise the request is rejected with HTTP 403.</p>

                <div class="mt-4 flex items-center gap-2 rounded-xl border border-white/5 bg-slate-950/70 py-2.5 pl-3.5 pr-2">
                    <code class="min-w-0 flex-1 truncate text-xs text-emerald-200">POST {{ $source ? route('webhooks.inbound', $source) : url('/api/webhooks/{source-slug}') }}</code>
                    @if ($source)
                        <button type="button" data-copy="#docs-inbound-url" class="inline-flex shrink-0 items-center gap-1.5 rounded-lg bg-white/5 px-2.5 py-1.5 text-[11px] text-slate-300 transition hover:bg-white/10 hover:text-white">
                            <x-ui.icon name="copy" class="size-3.5" /> Copy
                        </button>
                        <input id="docs-inbound-url" type="hidden" value="{{ route('webhooks.inbound', $source) }}">
                    @endif
                </div>

                @if ($source)
                    <p class="mt-2 text-xs text-slate-500">Currently showing the URL for <a href="{{ route('sources.show', $source) }}" class="text-indigo-300 hover:text-indigo-200">{{ $source->name }}</a>. Secrets are encrypted and never shown after creation — rotate them from the source edit screen.</p>
                @endif
            </section>

            <section id="send-event" class="scroll-mt-24 rounded-2xl border border-white/5 bg-slate-900/60 p-6 shadow-xl shadow-black/10">
                <h2 class="text-base font-semibold text-white">2. Send a signed event</h2>
                <p class="mt-1 text-sm leading-6 text-slate-400">Sign <code class="rounded bg-white/5 px-1.5 py-0.5 font-mono text-xs text-slate-300">&lt;timestamp&gt;.&lt;raw-body&gt;</code> with HMAC SHA-256 using the source secret. The timestamp prevents replay attacks outside the tolerance window.</p>

                <pre class="mt-4 overflow-x-auto rounded-xl border border-white/5 bg-slate-950/70 p-4 font-mono text-[11px] leading-6 text-slate-300"><code>BODY='{"id":"evt_1001","type":"order.created","data":{"order_id":"ord_1042","amount":128000}}'
SECRET='whsec_your_signing_secret'
TIMESTAMP=$(date +%s)
SIGNATURE=$(printf '%s' "$TIMESTAMP.$BODY" | openssl dgst -sha256 -hmac "$SECRET" | sed 's/^.* //')

curl -X POST "{{ $source ? route('webhooks.inbound', $source) : url('/api/webhooks/stripe') }}" \
  -H "Content-Type: application/json" \
  -H "Idempotency-Key: evt_1001" \
  -H "X-Webhook-Signature: t=$TIMESTAMP,v1=$SIGNATURE" \
  --data "$BODY"</code></pre>

                <div class="mt-4 rounded-xl border border-indigo-400/10 bg-indigo-400/[0.04] p-4">
                    <p class="text-xs font-medium text-indigo-200">Test without curl</p>
                    <p class="mt-1 text-xs leading-5 text-slate-400">Open a source and use the <span class="text-slate-200">Send a signed test event</span> console. It signs the payload server-side, runs the same verification and ingestion pipeline, and fans out to matching endpoints.</p>
                </div>
            </section>

            <section id="verify-signature" class="scroll-mt-24 rounded-2xl border border-white/5 bg-slate-900/60 p-6 shadow-xl shadow-black/10">
                <h2 class="text-base font-semibold text-white">3. Verify signatures</h2>
                <p class="mt-1 text-sm leading-6 text-slate-400">This app already verifies inbound signatures before any payload is parsed or stored. Here is the exact logic, in case you need to mirror it in another service.</p>

                <div class="mt-4 grid grid-cols-1 gap-4 xl:grid-cols-2">
                    <div>
                        <p class="mb-2 text-[11px] font-semibold uppercase tracking-wider text-slate-500">PHP / Laravel</p>
                        <pre class="overflow-x-auto rounded-xl border border-white/5 bg-slate-950/70 p-4 font-mono text-[11px] leading-6 text-emerald-100"><code>$rawBody   = $request->getContent();
$signature = $request->header('X-Webhook-Signature');

preg_match('/t=(\d+),v1=([a-f0-9]{64})/', $signature, $matches);
$timestamp = $matches[1];
$digest    = $matches[2];

$expected = hash_hmac('sha256', $timestamp.'.'.$rawBody, $secret);
$fresh    = abs(time() - (int) $timestamp) &lt;= 300;

$valid = $fresh &amp;&amp; hash_equals($expected, $digest);</code></pre>
                    </div>

                    <div>
                        <p class="mb-2 text-[11px] font-semibold uppercase tracking-wider text-slate-500">Node.js</p>
                        <pre class="overflow-x-auto rounded-xl border border-white/5 bg-slate-950/70 p-4 font-mono text-[11px] leading-6 text-emerald-100"><code>const crypto = require('crypto');

function verify(rawBody, header, secret) {
  const parts = Object.fromEntries(
    header.split(',').map((part) =&gt; part.split('='))
  );

  const expected = crypto
    .createHmac('sha256', secret)
    .update(parts.t + '.' + rawBody)
    .digest('hex');

  const fresh = Math.abs(Date.now() / 1000 - Number(parts.t)) &lt;= 300;

  return fresh &amp;&amp; crypto.timingSafeEqual(
    Buffer.from(expected),
    Buffer.from(parts.v1)
  );
}</code></pre>
                    </div>
                </div>

                <p class="mt-4 text-xs leading-5 text-slate-500">Also accepted: a plain 64-character hex digest of the raw body, or GitHub's <code class="rounded bg-white/5 px-1 py-0.5 font-mono text-[10px] text-slate-300">sha256=…</code> header format. Always use a constant-time comparison.</p>
            </section>

            <section id="idempotency" class="scroll-mt-24 rounded-2xl border border-white/5 bg-slate-900/60 p-6 shadow-xl shadow-black/10">
                <h2 class="text-base font-semibold text-white">4. Idempotency</h2>
                <p class="mt-1 text-sm leading-6 text-slate-400">Every event gets a stable idempotency key scoped to its source. Re-delivery of the same key is acknowledged without creating a second event or fan-out.</p>

                <div class="mt-4 grid grid-cols-1 gap-4 xl:grid-cols-2">
                    <div class="rounded-xl border border-white/5 bg-white/[0.02] p-4">
                        <p class="text-xs font-medium text-white">Key resolution order</p>
                        <ol class="mt-2 space-y-1.5 text-xs text-slate-400">
                            @foreach (config('webhooks.idempotency.headers') as $header)
                                <li class="flex items-center gap-2"><span class="size-1.5 rounded-full bg-indigo-400"></span><code class="font-mono text-slate-300">{{ $header }}</code></li>
                            @endforeach
                            <li class="flex items-center gap-2"><span class="size-1.5 rounded-full bg-slate-600"></span><code class="font-mono text-slate-300">payload.id / payload.event_id</code></li>
                            <li class="flex items-center gap-2"><span class="size-1.5 rounded-full bg-slate-600"></span><code class="font-mono text-slate-300">SHA-256 of the raw body</code></li>
                        </ol>
                    </div>

                    <div class="rounded-xl border border-white/5 bg-white/[0.02] p-4">
                        <p class="text-xs font-medium text-white">Response behaviour</p>
                        <ul class="mt-2 space-y-2 text-xs text-slate-400">
                            <li><span class="font-mono text-emerald-300">202</span> — new event accepted and queued.</li>
                            <li><span class="font-mono text-sky-300">200</span> — duplicate key, original event returned with <code class="font-mono text-slate-300">duplicate: true</code>.</li>
                            <li><span class="font-mono text-rose-300">401</span> — invalid or stale signature.</li>
                            <li><span class="font-mono text-rose-300">403</span> — source is paused.</li>
                            <li><span class="font-mono text-amber-300">422</span> — body is not a valid JSON object.</li>
                        </ul>
                    </div>
                </div>

                <pre class="mt-4 overflow-x-auto rounded-xl border border-white/5 bg-slate-950/70 p-4 font-mono text-[11px] leading-6 text-slate-300"><code>{
  "received": true,
  "duplicate": false,
  "event": {
    "id": "0f4b2c1e-6a7d-4e9f-b3a2-1c8d7e6f5a4b",
    "type": "order.created",
    "status": "processing"
  },
  "deliveries_queued": 3
}</code></pre>

                <p class="mt-3 text-xs leading-5 text-slate-500">A database unique constraint on <code class="rounded bg-white/5 px-1 py-0.5 font-mono text-[10px] text-slate-300">(source_id, idempotency_key)</code> closes the race between concurrent requests. Duplicate hits are counted on the original event for monitoring.</p>
            </section>

            <section id="retries" class="scroll-mt-24 rounded-2xl border border-white/5 bg-slate-900/60 p-6 shadow-xl shadow-black/10">
                <h2 class="text-base font-semibold text-white">5. Automatic retries</h2>
                <p class="mt-1 text-sm leading-6 text-slate-400">Endpoints must return a 2xx status. Any other status, timeout, or connection error schedules the next attempt. Attempts are recorded individually with request headers, response body, status, and duration.</p>

                <div class="mt-4 overflow-hidden rounded-xl border border-white/5">
                    <table class="min-w-full text-left text-xs">
                        <thead class="bg-white/[0.03] text-[10px] uppercase tracking-wider text-slate-500">
                            <tr>
                                <th class="px-4 py-2.5 font-medium">Attempt</th>
                                <th class="px-4 py-2.5 font-medium">Scheduled after</th>
                                <th class="px-4 py-2.5 font-medium">Delay</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-white/5 text-slate-400">
                            <tr><td class="px-4 py-2.5">1</td><td class="px-4 py-2.5">Event fan-out</td><td class="px-4 py-2.5">Immediately</td></tr>
                            @foreach (config('webhooks.retry.delays') as $index => $delay)
                                <tr>
                                    <td class="px-4 py-2.5">{{ $index + 2 }}</td>
                                    <td class="px-4 py-2.5">Failure of attempt {{ $index + 1 }}</td>
                                    <td class="px-4 py-2.5">{{ $delay }} seconds</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <p class="mt-3 text-xs leading-5 text-slate-500">The final delay repeats when an endpoint allows more attempts than the configured schedule. After the last attempt the delivery becomes <span class="text-rose-300">failed</span> and appears in monitoring. Configure the schedule in <code class="rounded bg-white/5 px-1 py-0.5 font-mono text-[10px] text-slate-300">config/webhooks.php</code>.</p>
            </section>

            <section id="replay" class="scroll-mt-24 rounded-2xl border border-white/5 bg-slate-900/60 p-6 shadow-xl shadow-black/10">
                <h2 class="text-base font-semibold text-white">6. Replay</h2>
                <ul class="mt-3 space-y-3 text-sm leading-6 text-slate-400">
                    <li class="flex gap-3"><x-ui.icon name="refresh" class="mt-1 size-4 shrink-0 text-indigo-300" /><span><span class="font-medium text-slate-200">Retry a single delivery</span> from the delivery detail page or monitoring table. The attempt counter resets for the new replay window, while the full attempt history is preserved.</span></li>
                    <li class="flex gap-3"><x-ui.icon name="send" class="mt-1 size-4 shrink-0 text-indigo-300" /><span><span class="font-medium text-slate-200">Replay an entire event</span> from the event page. It re-fans out to every active endpoint that currently subscribes to the event type — including endpoints added after the original event.</span></li>
                    <li class="flex gap-3"><x-ui.icon name="alert" class="mt-1 size-4 shrink-0 text-indigo-300" /><span><span class="font-medium text-slate-200">Bulk retry</span> every exhausted delivery from the monitoring page when an outage is resolved. Each replay is queued as a fresh attempt with a new idempotency-safe delivery cycle.</span></li>
                </ul>
            </section>

            <section id="outbound-signature" class="scroll-mt-24 rounded-2xl border border-white/5 bg-slate-900/60 p-6 shadow-xl shadow-black/10">
                <h2 class="text-base font-semibold text-white">7. Verify outbound calls</h2>
                <p class="mt-1 text-sm leading-6 text-slate-400">Deliveries are signed with the endpoint secret. Verify on the receiving side before trusting the payload.</p>

                <div class="mt-4 grid grid-cols-1 gap-4 xl:grid-cols-2">
                    <div>
                        <p class="mb-2 text-[11px] font-semibold uppercase tracking-wider text-slate-500">Sent headers</p>
                        <pre class="overflow-x-auto rounded-xl border border-white/5 bg-slate-950/70 p-4 font-mono text-[11px] leading-6 text-slate-300"><code>X-Webhook-Event: order.created
X-Webhook-Delivery: 8c5e…
X-Webhook-Attempt: 2
X-Webhook-Idempotency-Key: evt_1001
X-Webhook-Timestamp: 1765432100
X-Webhook-Replay: 0
X-Webhook-Signature: t=1765432100,v1=9f86d0…</code></pre>
                    </div>

                    <div>
                        <p class="mb-2 text-[11px] font-semibold uppercase tracking-wider text-slate-500">Receiver verification (PHP)</p>
                        <pre class="overflow-x-auto rounded-xl border border-white/5 bg-slate-950/70 p-4 font-mono text-[11px] leading-6 text-emerald-100"><code>$timestamp = $request->header('X-Webhook-Timestamp');
$rawBody   = $request->getContent();

$expected = hash_hmac(
    'sha256',
    $timestamp.'.'.$rawBody,
    $endpointSecret
);

$provided = str($request->header('X-Webhook-Signature'))
    ->after('v1=')->toString();

abort_unless(hash_equals($expected, $provided), 401);</code></pre>
                    </div>
                </div>

                <p class="mt-3 text-xs leading-5 text-slate-500">Use <code class="rounded bg-white/5 px-1 py-0.5 font-mono text-[10px] text-slate-300">X-Webhook-Idempotency-Key</code> on the receiving side to make your consumer idempotent too. The delivery UUID is stable per event-endpoint pair.</p>
            </section>

            <section id="operations" class="scroll-mt-24 rounded-2xl border border-white/5 bg-slate-900/60 p-6 shadow-xl shadow-black/10">
                <h2 class="text-base font-semibold text-white">8. Running the app</h2>
                <div class="mt-4 grid grid-cols-1 gap-4 md:grid-cols-2">
                    <div class="rounded-xl border border-white/5 bg-white/[0.02] p-4">
                        <p class="text-xs font-medium text-slate-200">Local setup</p>
                        <pre class="mt-2 overflow-x-auto font-mono text-[11px] leading-6 text-slate-400"><code>composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
npm install &amp;&amp; npm run build</code></pre>
                    </div>
                    <div class="rounded-xl border border-white/5 bg-white/[0.02] p-4">
                        <p class="text-xs font-medium text-slate-200">Workers</p>
                        <pre class="mt-2 overflow-x-auto font-mono text-[11px] leading-6 text-slate-400"><code>php artisan queue:work
php artisan schedule:work</code></pre>
                        <p class="mt-2 text-[11px] leading-5 text-slate-500">The scheduler runs <code class="font-mono text-slate-400">webhooks:process-due</code> every minute to recover pending retries.</p>
                    </div>
                </div>
            </section>

            <section id="api-reference" class="scroll-mt-24 rounded-2xl border border-white/5 bg-slate-900/60 p-6 shadow-xl shadow-black/10">
                <h2 class="text-base font-semibold text-white">9. API reference</h2>
                <div class="mt-4 space-y-3">
                    <div class="flex flex-col gap-1.5 rounded-xl border border-white/5 bg-white/[0.02] p-4 sm:flex-row sm:items-center sm:gap-4">
                        <span class="w-fit rounded-lg bg-emerald-400/10 px-2.5 py-1 font-mono text-[11px] font-semibold text-emerald-300">POST</span>
                        <code class="min-w-0 flex-1 break-all font-mono text-xs text-slate-300">/api/webhooks/{source-slug}</code>
                        <span class="text-[11px] text-slate-500">Ingest a signed webhook event</span>
                    </div>
                    <div class="flex flex-col gap-1.5 rounded-xl border border-white/5 bg-white/[0.02] p-4 sm:flex-row sm:items-center sm:gap-4">
                        <span class="w-fit rounded-lg bg-sky-400/10 px-2.5 py-1 font-mono text-[11px] font-semibold text-sky-300">GET</span>
                        <code class="min-w-0 flex-1 break-all font-mono text-xs text-slate-300">/up</code>
                        <span class="text-[11px] text-slate-500">Health check</span>
                    </div>
                </div>

                <p class="mt-4 text-xs leading-5 text-slate-500">The dashboard, events, deliveries, monitoring, sources, and endpoints pages are session-authenticated. The inbound API is rate limited to 120 requests per minute per source and IP.</p>
            </section>
        </div>
    </div>
</x-layouts.app>
