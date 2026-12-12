# HookRelay SDKs

Ready-to-use receiver SDKs for the signature, idempotency, and event-handling contract used by HookRelay outbound deliveries.

| Language | Path | Runtime |
| --- | --- | --- |
| Node.js / TypeScript | `node/` | Node 18+ |
| PHP / Laravel | `php/` | PHP 8.2+ / Laravel 10+ |
| Go | `go/` | Go 1.22+ |
| Python | `python/` | Python 3.10+ |
| Rust | `rust/` | Rust 1.75+ |

## Shared protocol

Every outbound request contains:

```text
X-Webhook-Event: order.created
X-Webhook-Delivery: 3f6c...
X-Webhook-Attempt: 1
X-Webhook-Idempotency-Key: evt_1001
X-Webhook-Timestamp: 1760000000
X-Webhook-Replay: 0
X-Webhook-Signature: t=1760000000,v1=<hex hmac sha256>
```

The signature is computed as:

```text
HMAC-SHA256(secret, "<timestamp>.<raw body>")
```

Receivers must:

1. Read the **raw** request body before JSON parsing.
2. Parse `t=` and `v1=` from `X-Webhook-Signature`.
3. Reject requests whose timestamp is outside the tolerance (default 300 seconds).
4. Compare digests in constant time.
5. Treat `X-Webhook-Idempotency-Key` (falling back to `X-Webhook-Delivery`) as the deduplication key.
6. Acknowledge quickly, then process the event asynchronously if work is slow.

All five SDKs expose the same three building blocks:

- `verifySignature(rawBody, secret, signature, toleranceSeconds)`
- an idempotency store interface plus an in-memory implementation
- an event handler/router with `on(eventName, handler)` and `handle(request)` semantics

The SDKs are standalone packages. They are not installed as Composer/npm dependencies of the Laravel app; copy or publish them to your receiving services.
