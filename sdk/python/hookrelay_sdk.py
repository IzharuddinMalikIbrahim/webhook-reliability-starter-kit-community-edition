"""HookRelay Python receiver SDK.

Signature verification, idempotency, and event dispatch for HookRelay
outbound webhook deliveries.
"""

from __future__ import annotations

import hashlib
import hmac
import json
import re
import time
from dataclasses import dataclass, field
from typing import Any, Callable, Mapping, MutableMapping

__all__ = [
    "SignatureError",
    "PayloadError",
    "WebhookEvent",
    "IdempotencyStore",
    "MemoryIdempotencyStore",
    "WebhookHandler",
    "sign",
    "verify_signature",
    "normalize_headers",
]

TIMESTAMP_PATTERN = re.compile(r"(?:^|,)\s*t=(\d+)")
V1_PATTERN = re.compile(r"(?:^|,)\s*v1=([a-f0-9]{64})", re.IGNORECASE)
GITHUB_PATTERN = re.compile(r"^sha256=([a-f0-9]{64})$", re.IGNORECASE)
PLAIN_PATTERN = re.compile(r"^[a-f0-9]{64}$", re.IGNORECASE)


class SignatureError(ValueError):
    """Raised when a signature is missing or invalid."""


class PayloadError(ValueError):
    """Raised when the webhook body is not a JSON object."""


def _to_bytes(raw_body: bytes | str) -> bytes:
    return raw_body if isinstance(raw_body, bytes) else raw_body.encode("utf-8")


def sign(raw_body: bytes | str, secret: str, timestamp: int | None = None) -> str:
    """Build a Stripe-style ``t=<timestamp>,v1=<hex hmac>`` signature."""
    timestamp = int(time.time()) if timestamp is None else int(timestamp)
    digest = hmac.new(
        secret.encode("utf-8"),
        str(timestamp).encode("utf-8") + b"." + _to_bytes(raw_body),
        hashlib.sha256,
    ).hexdigest()

    return f"t={timestamp},v1={digest}"


def _extract_digests(signature: str) -> list[str]:
    digests: list[str] = [match.lower() for match in V1_PATTERN.findall(signature)]

    github = GITHUB_PATTERN.match(signature)
    if github:
        digests.append(github.group(1).lower())

    if PLAIN_PATTERN.match(signature):
        digests.append(signature.lower())

    return list(dict.fromkeys(digests))


def verify_signature(
    raw_body: bytes | str,
    secret: str,
    signature: str | None,
    tolerance_seconds: int = 300,
    now: int | None = None,
) -> bool:
    """Verify a timestamped, GitHub-style, or plain HMAC signature."""
    signature = (signature or "").strip()

    if not signature or not secret:
        return False

    now = int(time.time()) if now is None else int(now)
    timestamp_match = TIMESTAMP_PATTERN.search(signature)
    timestamp = int(timestamp_match.group(1)) if timestamp_match else None

    if timestamp is not None and abs(now - timestamp) > tolerance_seconds:
        return False

    body = _to_bytes(raw_body)
    signed = str(timestamp).encode("utf-8") + b"." + body if timestamp is not None else body
    expected = hmac.new(secret.encode("utf-8"), signed, hashlib.sha256).hexdigest()

    return any(hmac.compare_digest(expected, digest) for digest in _extract_digests(signature))


def normalize_headers(headers: Mapping[str, Any]) -> dict[str, str]:
    normalized: dict[str, str] = {}

    for name, value in headers.items():
        if isinstance(value, (list, tuple)):
            normalized[name.lower()] = ", ".join(str(item) for item in value)
        elif value is not None:
            normalized[name.lower()] = str(value)

    return normalized


class IdempotencyStore:
    """Interface for a shared idempotency store (Redis, database, etc.)."""

    def remember(self, key: str, expires_at: float) -> bool:
        """Return True when the key is new and was stored."""
        raise NotImplementedError


class MemoryIdempotencyStore(IdempotencyStore):
    """Process-local idempotency store. Use a shared store in production."""

    def __init__(self, ttl_seconds: int = 24 * 60 * 60) -> None:
        self._entries: MutableMapping[str, float] = {}
        self._ttl_seconds = ttl_seconds

    def remember(self, key: str, expires_at: float) -> bool:
        now = time.time()

        for existing in [entry for entry, expiry in self._entries.items() if expiry <= now]:
            self._entries.pop(existing, None)

        if key in self._entries:
            return False

        self._entries[key] = max(now, expires_at if expires_at > 0 else now + self._ttl_seconds)

        return True

    def __len__(self) -> int:
        return len(self._entries)

    def clear(self) -> None:
        self._entries.clear()


@dataclass(slots=True)
class WebhookEvent:
    type: str
    idempotency_key: str
    payload: dict[str, Any]
    headers: dict[str, str] = field(default_factory=dict)
    delivery_id: str | None = None
    attempt: int | None = None
    replay: bool = False
    timestamp: int = 0


Handler = Callable[[WebhookEvent], Any]


class WebhookHandler:
    """Verify, deduplicate, parse, and dispatch HookRelay webhooks."""

    def __init__(
        self,
        secret: str,
        store: IdempotencyStore | None = None,
        tolerance_seconds: int = 300,
        idempotency_ttl_seconds: int = 24 * 60 * 60,
    ) -> None:
        self._secret = secret
        self._store = store or MemoryIdempotencyStore(idempotency_ttl_seconds)
        self._tolerance_seconds = tolerance_seconds
        self._idempotency_ttl_seconds = idempotency_ttl_seconds
        self._handlers: dict[str, list[Handler]] = {}

    def on(self, event_type: str, handler: Handler) -> "WebhookHandler":
        self._handlers.setdefault(event_type, []).append(handler)
        return self

    def on_any(self, handler: Handler) -> "WebhookHandler":
        return self.on("*", handler)

    def handle(
        self,
        raw_body: bytes | str,
        headers: Mapping[str, Any],
        now: float | None = None,
    ) -> tuple[str, WebhookEvent]:
        """Return ``("processed" | "duplicate", event)``.

        Raises ``SignatureError`` for an invalid signature and ``PayloadError``
        for a non-object JSON body.
        """
        normalized = normalize_headers(headers)

        if not verify_signature(
            raw_body,
            self._secret,
            normalized.get("x-webhook-signature"),
            self._tolerance_seconds,
            int(now if now is not None else time.time()),
        ):
            raise SignatureError("Invalid webhook signature")

        try:
            payload = json.loads(_to_bytes(raw_body))
        except (json.JSONDecodeError, UnicodeDecodeError) as error:
            raise PayloadError("Webhook body is not valid JSON") from error

        if not isinstance(payload, dict):
            raise PayloadError("Webhook body must be a JSON object")

        event = WebhookEvent(
            type=self.resolve_event_type(normalized, payload),
            idempotency_key=self.resolve_idempotency_key(normalized, payload),
            payload=payload,
            headers=normalized,
            delivery_id=normalized.get("x-webhook-delivery"),
            attempt=int(normalized["x-webhook-attempt"]) if normalized.get("x-webhook-attempt", "").isdigit() else None,
            replay=int(normalized.get("x-webhook-replay", "0") or 0) > 0,
            timestamp=int(now if now is not None else time.time()),
        )

        if not self._store.remember(event.idempotency_key, time.time() + self._idempotency_ttl_seconds):
            return "duplicate", event

        for handler in [*self._handlers.get(event.type, []), *self._handlers.get("*", [])]:
            handler(event)

        return "processed", event

    @staticmethod
    def resolve_event_type(headers: Mapping[str, str], payload: Mapping[str, Any]) -> str:
        candidates = [
            headers.get("x-webhook-event"),
            headers.get("x-event-type"),
            payload.get("type"),
            payload.get("event"),
        ]

        for candidate in candidates:
            if isinstance(candidate, str) and candidate.strip():
                return candidate.strip()

        return "webhook.received"

    @staticmethod
    def resolve_idempotency_key(headers: Mapping[str, str], payload: Mapping[str, Any]) -> str:
        for header in (
            "idempotency-key",
            "x-webhook-idempotency-key",
            "x-event-id",
            "x-webhook-id",
            "x-webhook-delivery",
        ):
            value = headers.get(header)

            if isinstance(value, str) and value.strip():
                return value.strip()

        for key in ("id", "event_id", "eventId", "idempotency_key"):
            value = payload.get(key)

            if isinstance(value, str) and value.strip():
                return value.strip()

        return "hash_" + hashlib.sha256(json.dumps(payload, sort_keys=True).encode("utf-8")).hexdigest()

    def flask_view(self) -> Callable[..., tuple[dict[str, Any], int]]:
        """Return a Flask-compatible view factory for ``app.post(...)``."""
        try:
            from flask import request
        except ImportError as error:  # pragma: no cover - optional dependency
            raise RuntimeError("Flask is not installed") from error

        def view() -> tuple[dict[str, Any], int]:
            try:
                status, event = self.handle(request.get_data(), dict(request.headers))
            except SignatureError as error:
                return {"error": str(error)}, 401
            except PayloadError as error:
                return {"error": str(error)}, 400

            return (
                {
                    "received": True,
                    "duplicate": status == "duplicate",
                    "event_id": event.idempotency_key,
                },
                200 if status == "duplicate" else 202,
            )

        return view
