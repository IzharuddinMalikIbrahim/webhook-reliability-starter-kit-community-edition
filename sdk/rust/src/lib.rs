//! ReliaHook receiver SDK.
//!
//! Signature verification, idempotency, and event dispatch for ReliaHook
//! outbound webhook deliveries.
//!
//! The crate is dependency-free and uses only the Rust standard library.
//! A production sender implementation is out of scope; sign() exists for
//! tests and local development.

use std::collections::HashMap;
use std::sync::Mutex;
use std::time::{SystemTime, UNIX_EPOCH};

/// The signature is missing, malformed, stale, or does not match.
#[derive(Debug, Clone, PartialEq, Eq)]
pub struct SignatureError(pub String);

impl std::fmt::Display for SignatureError {
    fn fmt(&self, formatter: &mut std::fmt::Formatter<'_>) -> std::fmt::Result {
        write!(formatter, "{}", self.0)
    }
}

impl std::error::Error for SignatureError {}

/// The body is not a JSON object.
#[derive(Debug, Clone, PartialEq, Eq)]
pub struct PayloadError(pub String);

impl std::fmt::Display for PayloadError {
    fn fmt(&self, formatter: &mut std::fmt::Formatter<'_>) -> std::fmt::Result {
        write!(formatter, "{}", self.0)
    }
}

impl std::error::Error for PayloadError {}

/// Normalized inbound webhook event.
#[derive(Debug, Clone)]
pub struct WebhookEvent {
    pub event_type: String,
    pub idempotency_key: String,
    pub delivery_id: Option<String>,
    pub attempt: Option<u32>,
    pub replay: bool,
    pub timestamp: i64,
    pub raw_body: String,
}

/// Result of handling a webhook request.
#[derive(Debug, Clone, Copy, PartialEq, Eq)]
pub enum HandleStatus {
    Processed,
    Duplicate,
}

impl HandleStatus {
    pub fn http_status(&self) -> u16 {
        match self {
            HandleStatus::Processed => 202,
            HandleStatus::Duplicate => 200,
        }
    }
}

/// Persistent idempotency storage. Use Redis or a database in production.
pub trait IdempotencyStore: Send + Sync {
    /// Return true when the key is new and was stored.
    fn remember(&self, key: &str, expires_at: i64) -> bool;
}

/// Process-local idempotency store.
pub struct MemoryIdempotencyStore {
    ttl_seconds: i64,
    entries: Mutex<HashMap<String, i64>>,
}

impl MemoryIdempotencyStore {
    pub fn new(ttl_seconds: i64) -> Self {
        Self {
            ttl_seconds: ttl_seconds.max(1),
            entries: Mutex::new(HashMap::new()),
        }
    }
}

impl IdempotencyStore for MemoryIdempotencyStore {
    fn remember(&self, key: &str, expires_at: i64) -> bool {
        let now = now_seconds();
        let mut entries = self.entries.lock().expect("idempotency store poisoned");

        entries.retain(|_, expiry| *expiry > now);

        if entries.contains_key(key) {
            return false;
        }

        entries.insert(
            key.to_string(),
            if expires_at > now { expires_at } else { now + self.ttl_seconds },
        );

        true
    }
}

type Handler = Box<dyn Fn(&WebhookEvent) + Send + Sync>;

/// Verifies signatures, deduplicates, and dispatches events.
pub struct WebhookHandler {
    secret: String,
    tolerance_seconds: i64,
    idempotency_ttl_seconds: i64,
    store: Box<dyn IdempotencyStore>,
    handlers: HashMap<String, Vec<Handler>>,
}

impl WebhookHandler {
    pub fn new(secret: impl Into<String>, store: Box<dyn IdempotencyStore>) -> Self {
        Self {
            secret: secret.into(),
            tolerance_seconds: 300,
            idempotency_ttl_seconds: 24 * 60 * 60,
            store,
            handlers: HashMap::new(),
        }
    }

    pub fn with_tolerance(mut self, seconds: i64) -> Self {
        self.tolerance_seconds = seconds;
        self
    }

    pub fn on<F>(mut self, event_type: impl Into<String>, handler: F) -> Self
    where
        F: Fn(&WebhookEvent) + Send + Sync + 'static,
    {
        self.handlers
            .entry(event_type.into())
            .or_default()
            .push(Box::new(handler));
        self
    }

    pub fn on_any<F>(self, handler: F) -> Self
    where
        F: Fn(&WebhookEvent) + Send + Sync + 'static,
    {
        self.on("*", handler)
    }

    /// Verify, parse, deduplicate, and dispatch.
    pub fn handle(
        &self,
        raw_body: &str,
        headers: &HashMap<String, String>,
    ) -> Result<(HandleStatus, WebhookEvent), Box<dyn std::error::Error>> {
        let headers = normalize_headers(headers);
        let signature = headers.get("x-webhook-signature").map(String::as_str);
        let now = now_seconds();

        verify_signature(raw_body, &self.secret, signature, self.tolerance_seconds, now)
            .map_err(|error| Box::new(error) as Box<dyn std::error::Error>)?;

        if !raw_body.trim_start().starts_with('{') || !raw_body.trim_end().ends_with('}') {
            return Err(Box::new(PayloadError(
                "Webhook body must be a JSON object".to_string(),
            )));
        }

        let idempotency_key = resolve_idempotency_key(&headers, raw_body);
        let event = WebhookEvent {
            event_type: resolve_event_type(&headers, raw_body),
            idempotency_key: idempotency_key.clone(),
            delivery_id: headers.get("x-webhook-delivery").cloned(),
            attempt: headers
                .get("x-webhook-attempt")
                .and_then(|value| value.parse::<u32>().ok()),
            replay: headers
                .get("x-webhook-replay")
                .and_then(|value| value.parse::<i64>().ok())
                .unwrap_or(0)
                > 0,
            timestamp: now,
            raw_body: raw_body.to_string(),
        };

        let is_new = self
            .store
            .remember(&idempotency_key, now + self.idempotency_ttl_seconds);

        if !is_new {
            return Ok((HandleStatus::Duplicate, event));
        }

        for handler in self
            .handlers
            .get(&event.event_type)
            .into_iter()
            .flatten()
            .chain(self.handlers.get("*").into_iter().flatten())
        {
            handler(&event);
        }

        Ok((HandleStatus::Processed, event))
    }
}

pub fn sign(raw_body: &str, secret: &str, timestamp: i64) -> String {
    let digest = hmac_sha256_hex(secret.as_bytes(), format!("{timestamp}.{raw_body}").as_bytes());
    format!("t={timestamp},v1={digest}")
}

pub fn verify_signature(
    raw_body: &str,
    secret: &str,
    signature: Option<&str>,
    tolerance_seconds: i64,
    now: i64,
) -> Result<(), SignatureError> {
    let signature = signature.unwrap_or("").trim();

    if signature.is_empty() || secret.is_empty() {
        return Err(SignatureError("Missing webhook signature or secret".to_string()));
    }

    let timestamp = extract_timestamp(signature);

    if let Some(timestamp) = timestamp {
        if (now - timestamp).abs() > tolerance_seconds {
            return Err(SignatureError("Webhook timestamp outside tolerance".to_string()));
        }
    }

    let digests = extract_digests(signature);

    if digests.is_empty() {
        return Err(SignatureError(
            "No supported signature digest found".to_string(),
        ));
    }

    let signed = match timestamp {
        Some(timestamp) => format!("{timestamp}.{raw_body}"),
        None => raw_body.to_string(),
    };
    let expected = hmac_sha256_hex(secret.as_bytes(), signed.as_bytes());

    if digests.iter().any(|digest| constant_time_eq(digest, &expected)) {
        return Ok(());
    }

    Err(SignatureError("Invalid webhook signature".to_string()))
}

fn extract_timestamp(signature: &str) -> Option<i64> {
    signature.split(',').find_map(|part| {
        let part = part.trim();

        part.strip_prefix("t=")
            .and_then(|value| value.trim().parse::<i64>().ok())
    })
}

fn extract_digests(signature: &str) -> Vec<String> {
    let mut digests = Vec::new();

    for part in signature.split(',') {
        let part = part.trim();

        if let Some(value) = part.strip_prefix("v1=") {
            if is_hex_digest(value) {
                digests.push(value.to_ascii_lowercase());
            }
        }
    }

    if let Some(value) = signature.trim().strip_prefix("sha256=") {
        if is_hex_digest(value) {
            digests.push(value.to_ascii_lowercase());
        }
    }

    if is_hex_digest(signature.trim()) {
        digests.push(signature.trim().to_ascii_lowercase());
    }

    digests.sort();
    digests.dedup();
    digests
}

fn is_hex_digest(value: &str) -> bool {
    value.len() == 64 && value.chars().all(|character| character.is_ascii_hexdigit())
}

fn constant_time_eq(left: &str, right: &str) -> bool {
    if left.len() != right.len() {
        return false;
    }

    left.bytes()
        .zip(right.bytes())
        .fold(0u8, |accumulator, (a, b)| accumulator | (a ^ b))
        == 0
}

pub fn normalize_headers(headers: &HashMap<String, String>) -> HashMap<String, String> {
    headers
        .iter()
        .map(|(name, value)| (name.to_ascii_lowercase(), value.clone()))
        .collect()
}

fn resolve_event_type(headers: &HashMap<String, String>, raw_body: &str) -> String {
    headers
        .get("x-webhook-event")
        .or_else(|| headers.get("x-event-type"))
        .filter(|value| !value.trim().is_empty())
        .cloned()
        .or_else(|| json_string_field(raw_body, "type"))
        .or_else(|| json_string_field(raw_body, "event"))
        .unwrap_or_else(|| "webhook.received".to_string())
}

fn resolve_idempotency_key(headers: &HashMap<String, String>, raw_body: &str) -> String {
    for header in [
        "idempotency-key",
        "x-webhook-idempotency-key",
        "x-event-id",
        "x-webhook-id",
        "x-webhook-delivery",
    ] {
        if let Some(value) = headers.get(header) {
            if !value.trim().is_empty() {
                return value.trim().to_string();
            }
        }
    }

    for key in ["id", "event_id", "eventId", "idempotency_key"] {
        if let Some(value) = json_string_field(raw_body, key) {
            return value;
        }
    }

    format!("hash_{}", fnv1a_hex(raw_body))
}

/// Minimal JSON string-field lookup so the crate stays dependency-free.
fn json_string_field(raw_body: &str, field: &str) -> Option<String> {
    let needle = format!("\"{field}\"");
    let start = raw_body.find(&needle)?;
    let rest = &raw_body[start + needle.len()..];
    let rest = rest.trim_start();
    let rest = rest.strip_prefix(':')?.trim_start();
    let rest = rest.strip_prefix('"')?;
    let end = rest.find('"')?;
    let value = &rest[..end];

    if value.is_empty() {
        return None;
    }

    Some(value.to_string())
}

fn fnv1a_hex(value: &str) -> String {
    let mut hash: u64 = 0xcbf29ce484222325;

    for byte in value.bytes() {
        hash ^= u64::from(byte);
        hash = hash.wrapping_mul(0x100000001b3);
    }

    format!("{hash:016x}")
}

fn now_seconds() -> i64 {
    SystemTime::now()
        .duration_since(UNIX_EPOCH)
        .map(|duration| duration.as_secs() as i64)
        .unwrap_or(0)
}

// --- Minimal SHA-256 / HMAC-SHA256 implementation -------------------------

fn hmac_sha256_hex(key: &[u8], message: &[u8]) -> String {
    let mut normalized_key = [0u8; 64];

    if key.len() > 64 {
        normalized_key[..32].copy_from_slice(&sha256(key));
    } else {
        normalized_key[..key.len()].copy_from_slice(key);
    }

    let mut inner_pad = [0x36u8; 64];
    let mut outer_pad = [0x5cu8; 64];

    for index in 0..64 {
        inner_pad[index] ^= normalized_key[index];
        outer_pad[index] ^= normalized_key[index];
    }

    let mut inner = inner_pad.to_vec();
    inner.extend_from_slice(message);
    let inner_hash = sha256(&inner);

    let mut outer = outer_pad.to_vec();
    outer.extend_from_slice(&inner_hash);

    sha256(&outer).iter().map(|byte| format!("{byte:02x}")).collect()
}

fn sha256(data: &[u8]) -> [u8; 32] {
    const K: [u32; 64] = [
        0x428a2f98, 0x71374491, 0xb5c0fbcf, 0xe9b5dba5, 0x3956c25b, 0x59f111f1, 0x923f82a4,
        0xab1c5ed5, 0xd807aa98, 0x12835b01, 0x243185be, 0x550c7dc3, 0x72be5d74, 0x80deb1fe,
        0x9bdc06a7, 0xc19bf174, 0xe49b69c1, 0xefbe4786, 0x0fc19dc6, 0x240ca1cc, 0x2de92c6f,
        0x4a7484aa, 0x5cb0a9dc, 0x76f988da, 0x983e5152, 0xa831c66d, 0xb00327c8, 0xbf597fc7,
        0xc6e00bf3, 0xd5a79147, 0x06ca6351, 0x14292967, 0x27b70a85, 0x2e1b2138, 0x4d2c6dfc,
        0x53380d13, 0x650a7354, 0x766a0abb, 0x81c2c92e, 0x92722c85, 0xa2bfe8a1, 0xa81a664b,
        0xc24b8b70, 0xc76c51a3, 0xd192e819, 0xd6990624, 0xf40e3585, 0x106aa070, 0x19a4c116,
        0x1e376c08, 0x2748774c, 0x34b0bcb5, 0x391c0cb3, 0x4ed8aa4a, 0x5b9cca4f, 0x682e6ff3,
        0x748f82ee, 0x78a5636f, 0x84c87814, 0x8cc70208, 0x90befffa, 0xa4506ceb, 0xbef9a3f7,
        0xc67178f2,
    ];

    let mut state: [u32; 8] = [
        0x6a09e667, 0xbb67ae85, 0x3c6ef372, 0xa54ff53a, 0x510e527f, 0x9b05688c, 0x1f83d9ab,
        0x5be0cd19,
    ];

    let mut message = data.to_vec();
    let bit_length = (data.len() as u64) * 8;
    message.push(0x80);

    while message.len() % 64 != 56 {
        message.push(0);
    }

    message.extend_from_slice(&bit_length.to_be_bytes());

    for chunk in message.chunks_exact(64) {
        let mut schedule = [0u32; 64];

        for (index, word) in chunk.chunks_exact(4).enumerate() {
            schedule[index] = u32::from_be_bytes([word[0], word[1], word[2], word[3]]);
        }

        for index in 16..64 {
            let s0 = schedule[index - 15].rotate_right(7)
                ^ schedule[index - 15].rotate_right(18)
                ^ (schedule[index - 15] >> 3);
            let s1 = schedule[index - 2].rotate_right(17)
                ^ schedule[index - 2].rotate_right(19)
                ^ (schedule[index - 2] >> 10);
            schedule[index] = schedule[index - 16]
                .wrapping_add(s0)
                .wrapping_add(schedule[index - 7])
                .wrapping_add(s1);
        }

        let mut working = state;

        for index in 0..64 {
            let s1 = working[4].rotate_right(6)
                ^ working[4].rotate_right(11)
                ^ working[4].rotate_right(25);
            let choice = (working[4] & working[5]) ^ (!working[4] & working[6]);
            let temp1 = working[7]
                .wrapping_add(s1)
                .wrapping_add(choice)
                .wrapping_add(K[index])
                .wrapping_add(schedule[index]);
            let s0 = working[0].rotate_right(2)
                ^ working[0].rotate_right(13)
                ^ working[0].rotate_right(22);
            let majority = (working[0] & working[1]) ^ (working[0] & working[2]) ^ (working[1] & working[2]);
            let temp2 = s0.wrapping_add(majority);

            working[7] = working[6];
            working[6] = working[5];
            working[5] = working[4];
            working[4] = working[3].wrapping_add(temp1);
            working[3] = working[2];
            working[2] = working[1];
            working[1] = working[0];
            working[0] = temp1.wrapping_add(temp2);
        }

        for index in 0..8 {
            state[index] = state[index].wrapping_add(working[index]);
        }
    }

    let mut digest = [0u8; 32];

    for (index, word) in state.iter().enumerate() {
        digest[index * 4..index * 4 + 4].copy_from_slice(&word.to_be_bytes());
    }

    digest
}

#[cfg(test)]
mod tests {
    use super::*;

    fn headers(pairs: &[(&str, &str)]) -> HashMap<String, String> {
        pairs
            .iter()
            .map(|(name, value)| (name.to_string(), value.to_string()))
            .collect()
    }

    #[test]
    fn signs_and_verifies_a_timestamped_payload() {
        let body = r#"{"event":"order.created"}"#;
        let signature = sign(body, "whsec_test", 1_760_000_000);

        assert!(verify_signature(body, "whsec_test", Some(&signature), 300, 1_760_000_100).is_ok());
        assert!(verify_signature(body, "whsec_test", Some(&signature), 300, 1_760_100_000).is_err());
        assert!(verify_signature(body, "wrong", Some(&signature), 300, 1_760_000_100).is_err());
    }

    #[test]
    fn processes_then_deduplicates_an_event() {
        use std::sync::atomic::{AtomicUsize, Ordering};
        use std::sync::Arc;

        let body = r#"{"id":"evt_1","type":"order.created","data":{"amount":150000}}"#;
        let signature = sign(body, "whsec_test", now_seconds());
        let received = Arc::new(AtomicUsize::new(0));
        let counter = Arc::clone(&received);
        let handler = WebhookHandler::new("whsec_test", Box::new(MemoryIdempotencyStore::new(3600)));

        let handler = handler.on("order.created", move |_| {
            counter.fetch_add(1, Ordering::SeqCst);
        });

        let request_headers = headers(&[("x-webhook-signature", signature.as_str())]);
        let (status, event) = handler.handle(body, &request_headers).expect("valid request");

        assert_eq!(status, HandleStatus::Processed);
        assert_eq!(event.event_type, "order.created");
        assert_eq!(event.idempotency_key, "evt_1");

        let (status, _) = handler.handle(body, &request_headers).expect("duplicate request");
        assert_eq!(status, HandleStatus::Duplicate);
        assert_eq!(received.load(Ordering::SeqCst), 1);
    }

    #[test]
    fn rejects_invalid_signatures() {
        let body = r#"{"event":"order.created"}"#;
        let handler = WebhookHandler::new("whsec_test", Box::new(MemoryIdempotencyStore::new(3600)));
        let request_headers = headers(&[("x-webhook-signature", "t=1,v1=deadbeef")]);

        assert!(handler.handle(body, &request_headers).is_err());
    }
}
