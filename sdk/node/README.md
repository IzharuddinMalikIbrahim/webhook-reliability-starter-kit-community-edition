# ReliaHook Node.js / TypeScript SDK

## Install

Copy this folder into your service (or publish it as a private package):

```bash
npm install
npm run build
```

## Verify and handle

```ts
import express from "express";
import { WebhookHandler, MemoryIdempotencyStore, createExpressMiddleware } from "@reliahook/sdk";

const handler = new WebhookHandler({
  secret: process.env.RELIAHOOK_SECRET!,
  store: new MemoryIdempotencyStore(24 * 60 * 60),
});

handler
  .on("order.created", async (event) => {
    console.log("new order", event.payload);
  })
  .on("payment.success", async (event) => {
    console.log("payment", event.payload);
  });

const app = express();

// Keep the raw body: signatures are computed over the exact bytes.
app.post(
  "/webhooks/reliahook",
  express.raw({ type: "application/json" }),
  (req, _res, next) => {
    (req as any).rawBody = req.body;
    next();
  },
  createExpressMiddleware(handler),
);
```

## Lower-level API

```ts
import { verifySignature, sign } from "@reliahook/sdk";

const signature = sign(rawBody, secret);
const valid = verifySignature(rawBody, secret, req.headers["x-webhook-signature"], 300);
```

`WebhookHandler.handle({ rawBody, headers })` returns:

```ts
{ status: "processed" | "duplicate", event, result }
```

The in-memory store is process-local. Use Redis, the database, or another shared store in multi-instance deployments by implementing `IdempotencyStore`.

## Notes

- Always pass the **raw** request body. Re-serialized JSON changes the signature.
- Reject `SignatureVerificationError` with HTTP 401.
- Return 2xx quickly and move heavy work to a queue.
