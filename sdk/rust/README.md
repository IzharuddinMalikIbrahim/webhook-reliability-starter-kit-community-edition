# ReliaHook Rust SDK

A dependency-free receiver SDK for ReliaHook webhooks.

## Install

Add the crate to `Cargo.toml`:

```toml
[dependencies]
reliahook-sdk = { path = "path/to/sdk/rust" }
```

or publish it from this folder with `cargo publish`.

## Usage

```rust
use std::collections::HashMap;
use reliahook_sdk::{MemoryIdempotencyStore, WebhookHandler};

let handler = WebhookHandler::new(
    "whsec_your_secret",
    Box::new(MemoryIdempotencyStore::new(24 * 60 * 60)),
)
.on("order.created", |event| {
    println!("order.created key={}", event.idempotency_key);
})
.on("payment.success", |event| {
    println!("payment.success key={}", event.idempotency_key);
});

let mut headers = HashMap::new();
headers.insert("x-webhook-signature".to_string(), signature_header);

match handler.handle(&raw_body, &headers) {
    Ok((status, event)) => {
        // status.http_status() -> 202 for processed, 200 for duplicate
        println!("{:?} {}", status, event.idempotency_key);
    }
    Err(error) => {
        // Return 401 for SignatureError, 400 for PayloadError.
        eprintln!("rejected: {error}");
    }
}
```

## Lower-level API

```rust
use reliahook_sdk::{sign, verify_signature};

let signature = sign(raw_body, secret, timestamp);
verify_signature(raw_body, secret, Some(&signature), 300, now)?;
```

Implement `IdempotencyStore` with Redis or a database for multi-instance deployments. The included `MemoryIdempotencyStore` is process-local.

## Notes

- Pass the exact raw body bytes as a UTF-8 string; signatures cover the raw payload.
- The crate implements SHA-256 and HMAC-SHA256 locally, so it has no runtime dependencies.
- Timestamp tolerance defaults to 300 seconds and can be changed with `with_tolerance(seconds)`.
