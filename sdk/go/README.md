# ReliaHook Go SDK

## Install

```bash
go get github.com/reliahook/sdk-go
```

## Usage

```go
package main

import (
	"log"
	"net/http"
	"time"

	reliahook "github.com/reliahook/sdk-go"
)

func main() {
	handler := reliahook.NewHandler(
		"whsec_your_secret",
		reliahook.NewMemoryIdempotencyStore(24*time.Hour),
	)

	handler.On("order.created", func(event reliahook.Event) error {
		log.Printf("order.created: %v", event.Payload)
		return nil
	})

	handler.On("payment.success", func(event reliahook.Event) error {
		log.Printf("payment.success: %v", event.Payload)
		return nil
	})

	mux := http.NewServeMux()
	mux.Handle("/webhooks/reliahook", handler.Middleware(nil))

	log.Fatal(http.ListenAndServe(":8080", mux))
}
```

`Handle(rawBody, headers)` returns `(status, event, err)`:

- `202 Accepted` for a new, processed event.
- `200 OK` when the idempotency key was already seen.
- `401 Unauthorized` for an invalid signature.
- `400 Bad Request` for a non-object JSON body.

## Lower-level API

```go
err := reliahook.VerifySignature(rawBody, secret, signature, 300*time.Second, time.Now())
signature := reliahook.Sign(rawBody, secret, time.Now().Unix())
```

Implement `IdempotencyStore` with Redis, Postgres, or another shared store for multi-instance deployments.

## Notes

- Pass the exact raw bytes to verification; `json.Unmarshal` only after verification.
- Always use `hmac.Equal` (the SDK already does) for constant-time comparison.
