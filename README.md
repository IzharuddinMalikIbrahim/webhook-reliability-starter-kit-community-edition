# HookRelay — Webhook Reliability Starter Kit

A production-minded Laravel starter kit for receiving, verifying, delivering, monitoring, and replaying webhooks.

Bring your own provider (Stripe, Shopify, GitHub, or a custom service), create a source, and HookRelay handles the reliability layer:

- **Signature verification** — HMAC SHA-256 with timestamp tolerance to block tampering and replay attacks.
- **Idempotency** — a stable key per source prevents duplicate processing, even under concurrent requests.
- **Automatic retries** — failed deliveries are scheduled with exponential backoff and an auditable attempt history.
- **Event logging** — every accepted webhook, payload, header, and signature is recorded.
- **Failed webhook monitoring** — exhausted deliveries, the retry queue, and endpoint health in one dashboard.
- **Webhook replay** — replay a single delivery, a whole event, or every failed delivery in bulk.
- **Dead letter queue** — permanently failed events are preserved with their payload, headers, response, and error type for investigation, export, and manual or bulk retry.
- **Webhook health dashboard** — delivery success and failure rates, average and P95/P99 latency, pending events, retry rate, queue depth, and per-endpoint health over configurable windows.
- **Queue & worker management** — priority queues, per-endpoint queues, multiple workers, heartbeat tracking, pause/resume, global concurrency, and recovery of deliveries stranded by a worker crash.
- **Rate limiting & circuit breaker** — per-endpoint requests-per-second and concurrency limits, automatic cool-down, and backpressure instead of overloading a failing destination.
- **Event ordering** — guarantees that events sharing an order key (for example `order.created → order.paid → order.shipped`) are delivered one at a time, in received order.
- **Request inspector** — per-attempt request headers, signed payload, response status/body/headers, duration, and network or exception stack, with sensitive values masked by default.
- **Webhook CLI** — `webhook init`, `listen`, `test`, `replay`, `logs`, and `inspect` commands for local development and incident response.
- **Multi-language SDKs** — ready-to-use Node.js/TypeScript, PHP/Laravel, Go, Python, and Rust receivers with signature verification, idempotency, and event handlers.
- **Webhook simulator** — send realistic signed events through the full ingestion pipeline without connecting a real provider.
- **Multi-tenancy & RBAC** — organizations own projects, and every source, endpoint, event, delivery, dead letter, and API key is isolated per project with Owner/Admin/Developer/Viewer roles.
- **Bulk replay** — replay a filtered batch of events (or a hand-picked selection) to every matching active endpoint.
- **Endpoint health scoring** — a weighted 0–100 score per endpoint from success rate, P95 latency, circuit state, dead letters, and retry pressure.
- **Usage quotas** — per-tenant monthly event/delivery quotas plus project, member, and endpoint limits, enforced on ingest and fan-out.
- **Alert management** — rules over failure rate, dead letters, circuits, latency, health score, and quota usage with log/webhook/Slack/email channels.
- **OpenTelemetry** — optional OTLP/HTTP tracing across ingest, queue publish, delivery HTTP calls, and retries, with `traceparent` propagation.

## Stack

- PHP 8.4 / Laravel 13
- MySQL
- Blade + Tailwind CSS v4 (Vite)
- Database queue and scheduler

## Quick start

```bash
composer install
cp .env.example .env
php artisan key:generate

# Configure DB_* in .env, then:
php artisan migrate --seed

npm install
npm run build
```

Start the app and its workers:

```bash
php artisan serve
php artisan queue:work --queue=webhooks.high,webhooks.normal,webhooks.low
php artisan schedule:work
```

Add one `queue:work` process per concurrent worker. High-priority queues are listed first so workers drain them before normal and low traffic. The scheduler runs retry recovery (`webhooks:process-due`) and stale-delivery recovery (`webhooks:recover-stale`) every minute.

Open the app and sign in with the seeded demo account:

```
Email:    demo@hookrelay.test
Password: password
```

The seeder creates two organizations with their own projects. The primary **Acme Commerce → Production** project has three sources, three endpoints, 30 events over the last seven days with mixed delivery outcomes, dead-letter entries, worker heartbeats, a coherent ordered event chain, sample API keys, alert rules and a log channel, usage counters, and computed endpoint health scores. A secondary **Globex Labs → Sandbox** project holds an isolated source, endpoint, and event to demonstrate tenant isolation. The demo operator is an Owner of Acme; `viewer@hookrelay.test` (password `password`) is a Viewer in Globex.

## How it works

```
Provider ──POST──▶ Source (verify signature + idempotency)
                       │
                       ▼
                  WebhookEvent
                       │  fan-out to matching active endpoints
                       ▼
                   Deliveries ──▶ Endpoint (signed outbound request)
                       │
                       ├── success ──▶ DeliveryAttempt (succeeded)
                       └── failure ──▶ retry with backoff ──▶ exhausted ──▶ monitoring / replay
```

### Inbound URL

Each source exposes:

```
POST /api/webhooks/{source-slug}
```

Requests are rate limited to 120 per minute per source and IP.

### Signing inbound events

Compute an HMAC SHA-256 over `<timestamp>.<raw-body>` using the source secret:

```bash
BODY='{"id":"evt_1001","type":"order.created","data":{"amount":128000}}'
SECRET='whsec_your_signing_secret'
TIMESTAMP=$(date +%s)
SIGNATURE=$(printf '%s' "$TIMESTAMP.$BODY" | openssl dgst -sha256 -hmac "$SECRET" | sed 's/^.* //')

curl -X POST "http://localhost:8000/api/webhooks/stripe" \
  -H "Content-Type: application/json" \
  -H "Idempotency-Key: evt_1001" \
  -H "X-Webhook-Signature: t=$TIMESTAMP,v1=$SIGNATURE" \
  --data "$BODY"
```

Also accepted:

- GitHub style: `X-Hub-Signature-256: sha256=<hex>`
- Plain 64-character hex digest of the raw body

Responses:

| Status | Meaning |
| --- | --- |
| `202` | New event accepted and deliveries queued |
| `200` | Duplicate idempotency key — original event returned with `duplicate: true` |
| `401` | Invalid or stale signature |
| `403` | Source is paused |
| `422` | Body is not a valid JSON object |

### Idempotency key resolution

1. Configured headers (`Idempotency-Key`, `X-Idempotency-Key`, `X-Event-Id`, `X-Webhook-Id`) — see `config/webhooks.php`
2. Payload fields (`id`, `event_id`, `eventId`, `idempotency_key`)
3. SHA-256 hash of the raw body

The database enforces a unique constraint on `(source_id, idempotency_key)`, closing the race between concurrent retries from the provider. Duplicate attempts are counted on the original event and surfaced in the UI.

### Outbound deliveries

Outbound requests are signed with the endpoint secret and include:

```
X-Webhook-Event
X-Webhook-Delivery
X-Webhook-Attempt
X-Webhook-Idempotency-Key
X-Webhook-Timestamp
X-Webhook-Replay
X-Webhook-Signature: t=<timestamp>,v1=<hmac>
```

Verify on the receiving side with the same `timestamp.body` HMAC scheme.

### Retries and replay

The default retry schedule is `10s, 60s, 300s, 900s, 3600s` and is configurable in `config/webhooks.php`. Each attempt records headers, response status, response body, duration, and error message.

`webhooks:process-due` runs every minute via the scheduler to recover deliveries whose retry time has passed.

- **Retry a delivery** from the delivery page or monitoring table.
- **Replay an event** to every currently matching active endpoint.
- **Retry all failed deliveries** from the monitoring page.

## Dead letter queue

Every delivery that exhausts its retries — or whose endpoint or event has been deleted — is snapshotted into `dead_letter_entries`. The snapshot keeps the event payload, inbound headers, endpoint response status and body, attempt count, failure timestamp, and a classified error type (`timeout`, `connection`, `http_4xx`, `http_5xx`, `missing_target`, `other`).

Open **Dead letters** in the sidebar to:

- Filter by error type, endpoint, source, state (open, requeued, resolved), or free-text search.
- Inspect a single entry with the preserved payload, headers, response, and links back to the delivery audit trail.
- Retry one entry or bulk-retry selected entries. A retry resets the delivery to pending, increments its replay count, marks `requeued_at` on the DLQ entry, and dispatches a fresh `DeliverWebhook` job.
- Mark an entry resolved without retrying, or resolve it automatically when a later attempt succeeds.
- Export the current filtered view as CSV for investigation or hand-off.

```php
// Terminal failure capture and success resolution are automatic.
app(DeadLetterService::class)->capture($delivery);
app(DeadLetterService::class)->resolveForDelivery($delivery);
```

## Webhook health dashboard

The **Health** page reports on a configurable window (`1h`, `24h`, `7d`, `30d`) and refreshes live every 15 seconds:

- Delivery success rate and failed delivery rate over finished deliveries.
- Average response time plus P95 and P99 attempt latency.
- Pending deliveries, in-flight deliveries, pending events, and queue depth.
- Retry rate (deliveries that needed more than one attempt).
- Workers online and open circuit breakers.
- A 12-bucket success/failure timeline and a per-endpoint health table with success rate, average/P95 latency, queue, circuit state, and remaining cool-down.

Metrics are computed by `HealthMetricsService`; percentiles are calculated from stored `delivery_attempts.duration_ms` values, so the dashboard reflects real outbound HTTP latency.

## Queue & worker management

Endpoints are dispatched onto priority queues:

| Priority | Default queue |
| --- | --- |
| High | `webhooks.high` |
| Normal | `webhooks.normal` |
| Low | `webhooks.low` |

Each endpoint can also set a custom `queue_name` (for example `webhooks.analytics`) to isolate noisy destinations. `DeliverWebhook` places each job on the endpoint's queue.

The **Queues** page shows queue depth, reserved jobs, endpoint counts, online workers, and pause state. From there you can:

- Pause or resume any queue. Paused queues stop dispatching; due deliveries are skipped by the scheduler and in-flight jobs defer themselves with backpressure.
- Set the global concurrent-delivery limit. Deliveries that would exceed it are rescheduled instead of overloading the pool.
- Recover stale deliveries manually. The same recovery runs automatically every minute via `webhooks:recover-stale`.

Workers record a heartbeat on every processed delivery (`queue_worker_heartbeats`). Heartbeats older than `WEBHOOK_WORKER_OFFLINE_SECONDS` (default 120) disappear from the active worker list. If a worker crashes mid-delivery, the delivery remains `delivering`; after `WEBHOOK_STALE_DELIVERY_SECONDS` (default 300) recovery resets it to pending, stamps `last_recovered_at`, and reintroduces it to the queue.

```bash
php artisan webhooks:process-due --limit=100
php artisan webhooks:recover-stale --limit=100
php artisan webhooks:score-endpoints --window=24h
php artisan webhooks:evaluate-alerts
```

## Rate limiting & circuit breaker

Each endpoint carries its own reliability policy:

- **Max requests/second** — enforced with Laravel's atomic rate limiter per endpoint.
- **Max concurrent requests** — deliveries that would exceed the in-flight limit are deferred.
- **Circuit breaker** — after `circuit_failure_threshold` consecutive failures the circuit opens for `circuit_cooldown_seconds`. Further deliveries are deferred without calling the endpoint. When the cool-down expires the next probe runs in half-open state; a success closes the circuit and resets the failure count, a failure re-opens it.
- **Backpressure** — deferred deliveries increment `deferral_count`, set a future `next_attempt_at`, and are rescheduled for `WEBHOOK_BACKPRESSURE_DELAY` seconds later.

Circuit state is visible on the endpoint list, endpoint detail page, and health dashboard. Use **Reset circuit** on an endpoint to close it and clear the failure count immediately.

```env
WEBHOOK_MAX_REQUESTS_PER_SECOND=10
WEBHOOK_MAX_CONCURRENT_REQUESTS=10
WEBHOOK_CIRCUIT_FAILURE_THRESHOLD=5
WEBHOOK_CIRCUIT_COOLDOWN=60
WEBHOOK_MAX_CONCURRENT_DELIVERIES=25
WEBHOOK_BACKPRESSURE_DELAY=5
WEBHOOK_STALE_DELIVERY_SECONDS=300
WEBHOOK_WORKER_OFFLINE_SECONDS=120
```

## Event ordering

Enable **Enforce event ordering** on an endpoint and choose an ordering key path (default `data.order_id`). When an event is fanned out, the order key is extracted from the payload; events sharing the same endpoint and order key form a chain.

- The first delivery in a chain dispatches immediately.
- Later deliveries point at their predecessor through `waiting_on_delivery_id` and are held with `next_attempt_at = null`.
- When the predecessor succeeds (or exhausts retries), `OrderingService::releaseNext()` releases the next pending delivery in the chain.
- Different order keys are never blocked by each other.
- If a predecessor is stuck, **Release from ordering chain** on the delivery page force-releases it.

The resolved key is stored on `deliveries.order_key` and shown on delivery pages and tables. Fallback paths (`data.order.id`, `data.payment_id`, `data.id`) are configurable in `config/webhooks.php`.

```json
[
  { "type": "order.created",     "data": { "order_id": "ord_1" } },
  { "type": "payment.succeeded", "data": { "order_id": "ord_1" } },
  { "type": "shipment.updated",  "data": { "order_id": "ord_1" } }
]
```

The three events above are delivered strictly in that order to every ordering-enabled endpoint.

## Request inspector

Every delivery attempt stores the exact outbound request and the receiver's response. Open **Request inspector** from a delivery page or select an attempt from the attempt history:

- **Request headers** sent to the endpoint, including signature, event, delivery, attempt, and idempotency headers.
- **Request payload** exactly as signed and sent.
- **Response status, headers, and body**, retained up to `WEBHOOK_RESPONSE_BODY_LIMIT` characters (default 4,000).
- **Delivery duration** in milliseconds.
- **Network and delivery errors**, including the exception class and stack trace when the request failed before a response was recorded.

Sensitive values are masked by default:

- Header names such as `authorization`, `cookie`, `set-cookie`, `x-api-key`, and signature headers.
- Payload keys containing `password`, `secret`, `token`, `api_key`, `card_number`, `cvv`, `ssn`, and related names.
- Secret-looking values (`whsec_…`, `sk_live_…`, `pk_test_…`, `Bearer …`).

Use **Reveal sensitive data** to show clear values for the current request only; the confirmation is deliberate and the page is marked **Unmasked** while revealed. Masking is configured in `config/webhooks.php` under `masking`.

```php
app(SensitiveDataMasker::class)->maskHeaders($headers);
app(SensitiveDataMasker::class)->maskPayload($payload);
app(SensitiveDataMasker::class)->maskText($errorMessage);
```

## Webhook CLI

`bin/webhook` boots Laravel, so commands use the same database, models, signing service, and queue configuration as the app.

```bash
# Optional: expose the exact `webhook ...` command names in your shell
alias webhook='php /path/to/hookrelay/bin/webhook'
```

```bash
# Write .webhook.json with the default source and inbound URL
php bin/webhook init --source=stripe

# Tail events as they arrive (or print the latest batch once)
php bin/webhook listen --source=stripe --interval=2
php bin/webhook listen --once --limit=10

# Send a correctly signed event through the real inbound HTTP route
php bin/webhook test --event=order.created --payload='{"data":{"order_id":"ord_1","amount":150000}}'

# Replay an event to every matching active endpoint
php bin/webhook replay evt_123

# List recent events with filters
php bin/webhook logs --limit=20 --status=failed --type=order.created --simulated

# Inspect payload, headers, deliveries, and attempts
php bin/webhook inspect evt_123
php bin/webhook inspect evt_123 --reveal
```

The CLI resolves a source from `--source=<slug>` or `.webhook.json` and accepts an event UUID, idempotency key, or UUID prefix wherever an event is expected. `--json` produces machine-readable output for `logs` and `inspect`. `.webhook.json` is ignored by git.

## Multi-language SDKs

The `sdk/` directory contains standalone receiver packages for each supported runtime. They are not Composer/npm dependencies of this Laravel app; copy or publish them to your receiving services.

| Language | Path | Runtime |
| --- | --- | --- |
| Node.js / TypeScript | `sdk/node` | Node 18+ |
| PHP / Laravel | `sdk/php` | PHP 8.2+ / Laravel 10+ |
| Go | `sdk/go` | Go 1.22+ |
| Python | `sdk/python` | Python 3.10+ |
| Rust | `sdk/rust` | Rust 1.75+ |

Every SDK implements the same contract:

- `verifySignature(rawBody, secret, signature, toleranceSeconds)` with constant-time comparison and timestamp tolerance.
- An `IdempotencyStore` interface plus an in-memory implementation for local development.
- An event handler/router that dispatches verified, non-duplicate events to per-event and catch-all handlers.
- Framework glue where it matters: Express middleware for Node, Laravel middleware for PHP, `http.Handler` middleware for Go, a Flask view for Python, and a dependency-free handler for Rust.

```ts
// Node.js / TypeScript
const handler = new WebhookHandler({ secret: process.env.HOOKRELAY_SECRET! })
  .on("order.created", async (event) => {
    console.log(event.payload);
  });

app.post("/webhooks/hookrelay", express.raw({ type: "application/json" }), createExpressMiddleware(handler));
```

```php
// PHP / Laravel
$handler = new WebhookHandler(secret: config('services.hookrelay.secret'), store: $store);
$handler->on('order.created', fn ($event) => /* ... */);

Route::post('/webhooks/hookrelay', fn (Request $request) => $handler->handle($request->getContent(), $request->headers->all()))
    ->middleware(['hookrelay.signature', 'hookrelay.idempotency']);
```

All signatures use `HMAC-SHA256(secret, "<timestamp>.<raw-body>")`, so receivers must verify the raw request bytes before JSON parsing. See each SDK's `README.md` for install and framework examples.

## Webhook simulator

Open **Simulator** in the sidebar to create events without a real provider integration. The simulator validates a JSON payload, marks the event as simulated, and runs it through the normal ingestion pipeline: signature metadata, idempotency, endpoint fan-out, ordering, queues, retries, DLQ capture, and the request inspector.

```json
{
  "event": "payment.success",
  "data": {
    "transaction_id": "TRX-1001",
    "amount": 150000
  }
}
```

You can supply only the data fields; the simulator builds the `event`, `type`, `id`, `created_at`, and `simulated` envelope. Set an explicit idempotency key to test duplicate blocking, or leave it blank to generate one.

Simulated events are stored with `webhook_events.is_simulated = true`, shown with a **Simulated** badge in the event log and event detail page, and marked `[simulated]` by the CLI.

## Multi-tenancy & RBAC

Data is isolated by organization and project:

```
Organization
  ├── Project A
  │     ├── Endpoints
  │     ├── Sources
  │     └── Events & deliveries
  └── Project B
        ├── Endpoints
        ├── Sources
        └── Events & deliveries
```

Every source, endpoint, event, delivery, delivery attempt, and dead letter belongs to a project. The active project is resolved per request and stored in the session, so a user only ever sees the data of the project they are working in. Inbound webhooks keep the existing `POST /api/webhooks/{source-slug}` URL, and fan-out is scoped to the source's own project, so an event can never create deliveries for another tenant's endpoints.

### Roles

| Role | Permissions |
| --- | --- |
| Owner | Everything, including organization settings. |
| Admin | Projects, members, API keys, sources, endpoints, queues, and events. |
| Developer | View everything; manage and replay events. |
| Viewer | Read-only. |

Gates are registered from the permission enum and enforced by the `permission` middleware (for example `permission:manage-endpoints`). Read pages stay available to every role; mutations return `403` for roles that lack the permission.

### Switching projects

Use the organization/project switcher in the top bar. The `Organization` page (`/organization`) lets Owners and Admins:

- Create and delete projects (an organization always keeps at least one project).
- Invite existing users and change their role. The last owner cannot be demoted or removed.
- Create and revoke organization- and project-scoped API keys. The plaintext key is shown once and only its SHA-256 hash is stored.

### API keys

```php
[$apiKey, $plaintext] = ApiKey::generate($organization, $project, $user, 'CI pipeline');

ApiKey::findByPlaintext($request->header('X-Api-Key')); // updates last_used_at
$apiKey->revoke();
```

Keys are prefixed with `hrk_`, stored as a hash, and can be revoked or left to expire. They are scoped to an organization and optionally to a project.

### How scoping works

- `App\Models\Concerns\BelongsToProject` adds a `project` relation and a global scope that filters queries to the active project whenever a tenant context is present.
- `App\Http\Middleware\ResolveTenant` resolves the current organization/project/role, shares them with views, and runs before route model binding, so cross-project URLs return `404`.
- `App\Support\TenantContext` holds the active organization, project, and role.
- Console commands, queue workers, and inbound webhooks run without a tenant context, so they keep operating across projects. `WebhookIngestService` and `WebhookReplayService` explicitly scope matching endpoints to the event's project.
- `App\Support\DefaultTenant` provides a fallback organization/project for local development and tests.

> In production, users must be invited to an organization. The automatic fallback membership (and the model factories that use `DefaultTenant`) only applies when `APP_ENV` is `local` or `testing`.

## Bulk replay

Open **Events → Bulk replay** to replay a batch of events:

- Filter by search, source, event type, status, date range, and simulated-only.
- The page previews the matching events (capped at `limit`, max 500).
- Tick individual events and **Replay selected**, or leave the selection empty to replay every matching event up to the limit.

Replays reuse the normal replay path: matching active endpoints get a fresh queued delivery, the event's `replay_count`/`last_replayed_at` advance, ordering chains are respected, and replay usage is counted against the tenant quota. The action requires the `replay-events` permission.

## Endpoint health scoring

Each endpoint gets a weighted **0–100 health score** (and a grade of `healthy`, `good`, `degraded`, or `critical`):

| Factor | Weight | Basis |
| --- | --- | --- |
| Success rate | 45 | Succeeded ÷ finished deliveries in the window. |
| Latency | 20 | P95 attempt duration versus `WEBHOOK_HEALTH_LATENCY_TARGET` / `_CEILING`. |
| Circuit | 15 | Closed 100, half-open 50, open 0. |
| Dead letters | 10 | Open dead letters for the endpoint (−20 each). |
| Retries | 10 | 100 − retry rate. |

Scores appear on the endpoint list, endpoint detail page, and health dashboard. They are recomputed every five minutes by `webhooks:score-endpoints` and stored on `endpoints.health_score`, `health_grade`, `health_scored_at`.

```bash
php artisan webhooks:score-endpoints --window=24h
```

## Usage quotas

Tenants can cap usage per calendar month and limit structure size. `null` means unlimited.

| Column (organizations) | Meaning |
| --- | --- |
| `monthly_event_quota` | Accepted inbound events per month. |
| `monthly_delivery_quota` | Outbound deliveries per month. |
| `max_projects` / `max_members` / `max_endpoints` | Structural limits. |

Usage is tracked per project and period in `usage_counters` (`events_count`, `deliveries_count`, `dlq_count`, `replay_count`). Enforcement:

- Inbound webhooks over the event quota return **429** with `{"quota":"events"}`.
- Fan-out stops creating deliveries once the delivery quota is reached (the event is still stored).
- Creating projects, members, or endpoints over their limit returns a validation error.

Owners manage quotas from the **Organization → Usage this month** panel. Percentages and warning/exceeded states are computed by `UsageQuotaService`.

```env
WEBHOOK_MONTHLY_EVENT_QUOTA=
WEBHOOK_MONTHLY_DELIVERY_QUOTA=
WEBHOOK_MAX_PROJECTS=
WEBHOOK_MAX_MEMBERS=
WEBHOOK_MAX_ENDPOINTS=
WEBHOOK_QUOTA_WARNING_PERCENT=80
```

## Alert management

The **Alerts** page manages rules and channels. Rules evaluate a metric over a window against a comparison/threshold and respect a cooldown:

| Metric | Description |
| --- | --- |
| `failure_rate` | Failed ÷ finished deliveries (%). |
| `failed_deliveries` | Count of failed deliveries in the window. |
| `dlq_open` | Open dead-letter entries. |
| `circuit_open` | Endpoints with an open circuit. |
| `avg_latency_ms` / `p95_latency_ms` | Attempt latency. |
| `health_score` | Lowest endpoint health score. |
| `quota_percent` | Highest quota usage percentage. |

Rules can target a single project or all projects in the organization. When a rule breaches, `AlertService` records an `alert_notifications` row and dispatches to every active channel:

- **log** — writes a warning to the application log.
- **webhook** — posts a JSON payload to a URL.
- **slack** — posts `{ "text": ... }` to a Slack-compatible webhook.
- **mail** — sends a plain-text email to the configured recipients.

`php artisan webhooks:evaluate-alerts` runs every five minutes and can also be triggered from the page with **Evaluate now**. Use **Test** on a channel to verify delivery.

```env
WEBHOOK_ALERTS_ENABLED=true
WEBHOOK_ALERT_COOLDOWN=30
```

## OpenTelemetry

Tracing is **disabled by default**; trace and span identifiers are still generated and stored (`webhook_events.trace_id`, `deliveries.trace_id`, `delivery_attempts.trace_id`) for correlation. Enable the OTLP/HTTP exporter to ship spans to any collector:

```env
WEBHOOK_TELEMETRY_ENABLED=true
OTEL_EXPORTER_OTLP_ENDPOINT=http://localhost:4318
OTEL_SERVICE_NAME=hookrelay
WEBHOOK_TELEMETRY_TIMEOUT=2
```

Spans are emitted for `webhook.ingest`, `webhook.queue.publish`, `webhook.delivery.http`, and retries, with attributes such as source, event id, endpoint, attempt, HTTP status, and queue name. Incoming `traceparent` headers are honoured, and outbound delivery requests carry a `traceparent` header so downstream receivers can continue the trace. Export failures are logged at debug level and never break a delivery.

## Data model additions

| Table | Purpose |
| --- | --- |
| `organizations` | Tenant root: name, slug, description. |
| `projects` | Organization-scoped projects that own sources, endpoints, events, and deliveries. |
| `organization_user` | Membership pivot with the member's role (`owner`, `admin`, `developer`, `viewer`). |
| `api_keys` | Organization/project API keys stored as SHA-256 hashes with prefix, abilities, last-used, and revocation. |
| `usage_counters` | Per-project, per-period event/delivery/DLQ/replay usage counters. |
| `alert_channels` | Log, webhook, Slack, and email destinations for alert notifications. |
| `alert_rules` | Metric, comparison, threshold, window, severity, and cooldown for each alert. |
| `alert_notifications` | Dispatched alerts with severity, context, channel types, and delivery status. |
| `dead_letter_entries` | Snapshot of permanently failed deliveries, including payload, headers, response, error type, and retry/resolution timestamps |
| `queue_controls` | Paused state and concurrency for each queue, plus the `*` global row |
| `queue_worker_heartbeats` | Worker identity, queue, jobs processed, start time, and last heartbeat |

New `project_id` columns (foreign keys to `projects`):

```text
sources, endpoints, webhook_events, deliveries, delivery_attempts, dead_letter_entries
```

New `trace_id` columns (32-char trace id for OpenTelemetry correlation):

```text
webhook_events, deliveries, delivery_attempts
```

New `organizations` quota columns:

```text
monthly_event_quota, monthly_delivery_quota, max_projects, max_members, max_endpoints
```

New `endpoints` health columns:

```text
health_score, health_grade, health_scored_at
```

New `webhook_events` column:

```text
is_simulated
```

New `delivery_attempts` columns:

```text
request_body, response_headers, exception_class, error_trace
```

New endpoint columns:

```text
queue_name, queue_priority, max_requests_per_second, max_concurrent_requests,
circuit_state, circuit_failure_threshold, circuit_cooldown_seconds,
consecutive_failures, circuit_opened_at, cooldown_until,
ordering_enabled, ordering_key_path
```

New delivery columns:

```text
order_key, waiting_on_delivery_id, deferral_count, last_recovered_at
```

## Project layout

| Path | Purpose |
| --- | --- |
| `app/Services/SignatureService.php` | Sign/verify inbound and outbound HMAC signatures |
| `app/Services/WebhookIngestService.php` | Idempotency, event persistence, endpoint fan-out, order-key extraction |
| `app/Services/WebhookDeliveryService.php` | HTTP delivery, queue/rate/circuit guards, retries, attempt audit, DLQ capture, ordering release |
| `app/Services/WebhookReplayService.php` | Event replay and delivery retry semantics |
| `app/Services/DeadLetterService.php` | DLQ capture, requeue, and resolution |
| `app/Services/HealthMetricsService.php` | Success rates, latency percentiles, timeline, per-endpoint health |
| `app/Services/QueueControlService.php` | Queue pause/resume, concurrency, backpressure, worker heartbeats, stale recovery |
| `app/Services/EndpointGuardService.php` | Per-endpoint rate limits, concurrency limits, circuit breaker state |
| `app/Services/OrderingService.php` | Order-key extraction, chain blocking, and release |
| `app/Services/SensitiveDataMasker.php` | Header, payload, and secret-value masking for the inspector and CLI |
| `app/Services/WebhookSimulatorService.php` | Simulated event envelope creation and ingestion |
| `app/Services/UsageQuotaService.php` | Per-tenant usage accounting, quota checks, and summaries |
| `app/Services/EndpointHealthService.php` | Weighted endpoint health scoring and persistence |
| `app/Services/AlertService.php` | Alert metric evaluation and channel dispatch |
| `app/Support/Telemetry/Telemetry.php` | Optional OTLP/HTTP tracer (no-op when disabled) |
| `app/Support/Telemetry/Span.php` | Span model with traceparent generation and OTLP JSON |
| `app/Http/Controllers/BulkReplayController.php` | Filtered and selected bulk event replay |
| `app/Http/Controllers/AlertController.php` | Alert rules, channels, test sends, and recent notifications |
| `app/Console/Commands/ScoreEndpointHealth.php` | `webhooks:score-endpoints` scheduled health scoring |
| `app/Console/Commands/EvaluateAlerts.php` | `webhooks:evaluate-alerts` scheduled alert evaluation |
| `app/Models/Organization.php` | Tenant root with projects, members, and API keys |
| `app/Models/Project.php` | Project that owns sources, endpoints, events, and deliveries |
| `app/Models/ApiKey.php` | Hashed API keys with generation, lookup, and revocation |
| `app/Models/Concerns/BelongsToProject.php` | Project relation, creating hook, and per-project global scope |
| `app/Support/TenantContext.php` | Active organization, project, and role |
| `app/Support/DefaultTenant.php` | Fallback tenant for local development, tests, and factories |
| `app/Http/Middleware/ResolveTenant.php` | Resolves and shares the active tenant before route model binding |
| `app/Http/Middleware/EnsurePermission.php` | Enforces role permissions on routes |
| `app/Http/Controllers/OrganizationController.php` | Organization settings: projects, members, roles, and API keys |
| `app/Console/WebhookCli.php` | Laravel-bootstrapped CLI implementation |
| `bin/webhook` | Executable CLI entry point |
| `sdk/` | Node.js/TypeScript, PHP/Laravel, Go, Python, and Rust receiver SDKs |
| `app/Jobs/DeliverWebhook.php` | Queued delivery job with per-endpoint queue and worker heartbeat |
| `app/Console/Commands/ProcessDueWebhookDeliveries.php` | Scheduled retry recovery, skips paused queues |
| `app/Console/Commands/RecoverStaleWebhookDeliveries.php` | Scheduled recovery of deliveries stranded by worker crashes |
| `app/Models/` | `Source`, `Endpoint`, `WebhookEvent`, `Delivery`, `DeliveryAttempt`, `DeadLetterEntry`, `QueueControl`, `QueueWorkerHeartbeat` |
| `config/webhooks.php` | Signature tolerance, idempotency headers, retry policy, queue, rate-limit, circuit-breaker, ordering, masking, and response-body settings |
| `database/seeders/DemoDataSeeder.php` | Demo sources, endpoints, events, deliveries, DLQ entries, queues, workers, and ordered chain |

## Testing

```bash
php artisan test
```

The suite covers signature verification, inbound ingestion and duplicate blocking, delivery success/failure/retry behavior, replay, retry endpoints, authentication, and dashboard rendering. It also covers each reliability feature:

- Dead letter capture, filtering, detail, manual/bulk retry, resolution, and CSV export.
- Health metrics, window filters, latency percentiles, and empty states.
- Queue pause/resume, global concurrency, stale recovery, and paused-queue scheduling.
- Circuit opening, half-open probing, open-circuit deferral, and manual reset.
- Per-endpoint rate limits, endpoint/global concurrency backpressure, and queue pausing.
- Ordered event chains, independent order keys, chain release, force release, and ordering UI state.
- Request inspector masking, reveal mode, response/error display, and attempt selection.
- Simulator ingestion, idempotency reuse, validation errors, and simulated-event marking.
- CLI help, logs, inspect masking/reveal, and signed test-event delivery.
- Project isolation: cross-project sources, endpoints, events, and deliveries are unreachable and filtered from lists.
- Tenant switching, API key generation/lookup/revocation, and organization management.
- RBAC: viewer, developer, and owner permissions across endpoints, sources, members, projects, and API keys, plus last-owner protection.
- Bulk replay by selection and by filter, including permission checks.
- Endpoint health scoring (healthy and degraded cases) and the scoring command.
- Usage quotas: event 429 blocking, delivery fan-out limiting, structural limits, and summaries.
- Alert rules: breach dispatch, cooldown suppression, webhook payloads, and RBAC.
- Telemetry: no-op default with trace ids recorded, plus OTLP export and `traceparent` propagation when enabled.

## Security notes

- Source and endpoint secrets are encrypted at rest and never rendered after creation.
- Sensitive inbound headers (`authorization`, `cookie`, `proxy-authorization`) are redacted from the stored event log.
- The request inspector masks sensitive headers, payload keys, and secret-looking values by default; revealing them requires an explicit per-request confirmation.
- Every tenant-scoped query is filtered to the active project, and cross-project route bindings return `404`.
- Role permissions are enforced server-side by middleware, not just hidden in the UI.
- Organization API keys are stored as SHA-256 hashes and shown in plaintext only once.
- OpenTelemetry spans carry identifiers and attributes (source, event, endpoint, attempt, status), never request or response payloads.
- Login is throttled to five attempts per minute.
- Inbound webhooks are verified before the payload is parsed or stored.
