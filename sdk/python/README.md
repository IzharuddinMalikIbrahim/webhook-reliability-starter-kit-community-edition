# ReliaHook Python SDK

## Install

Copy `reliahook_sdk.py` into your project, or package it as a module.

Requires Python 3.10+ and only the standard library.

## Flask usage

```python
from flask import Flask
from reliahook_sdk import MemoryIdempotencyStore, WebhookHandler

app = Flask(__name__)

handler = WebhookHandler(
    secret="whsec_your_secret",
    store=MemoryIdempotencyStore(24 * 60 * 60),
)

handler.on("order.created", lambda event: print("order", event.payload))
handler.on("payment.success", lambda event: print("payment", event.payload))

app.add_url_rule(
    "/webhooks/reliahook",
    view_func=handler.flask_view(),
    methods=["POST"],
)
```

## Framework-agnostic usage

```python
from reliahook_sdk import SignatureError, WebhookHandler

handler = WebhookHandler(secret="whsec_your_secret")
handler.on("order.created", lambda event: ...)

try:
    status, event = handler.handle(raw_body, headers)
except SignatureError:
    # return HTTP 401
    ...
```

- `status` is `"processed"` for new events and `"duplicate"` for repeats.
- `verify_signature(raw_body, secret, signature)` and `sign(raw_body, secret)` are available directly.
- Always pass the raw request bytes. Re-serialized JSON breaks the signature.
- Replace `MemoryIdempotencyStore` with a Redis or database-backed `IdempotencyStore` in production.
