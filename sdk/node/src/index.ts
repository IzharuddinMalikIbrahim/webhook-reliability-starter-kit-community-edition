import { createHmac, timingSafeEqual } from "node:crypto";

export const SIGNATURE_HEADER = "x-webhook-signature";
export const EVENT_HEADER = "x-webhook-event";
export const DELIVERY_HEADER = "x-webhook-delivery";
export const ATTEMPT_HEADER = "x-webhook-attempt";
export const IDEMPOTENCY_HEADER = "x-webhook-idempotency-key";
export const TIMESTAMP_HEADER = "x-webhook-timestamp";

export type HeaderMap = Record<string, string | string[] | undefined>;

export interface WebhookRequest {
  rawBody: string | Buffer;
  headers: HeaderMap;
  /** Unix timestamp in seconds. Defaults to Date.now(). */
  now?: number;
}

export interface WebhookEvent<T = unknown> {
  type: string;
  idempotencyKey: string;
  deliveryId?: string;
  attempt?: number;
  replay: boolean;
  timestamp: number;
  payload: T;
  headers: HeaderMap;
}

export class SignatureVerificationError extends Error {
  constructor(message = "Invalid webhook signature") {
    super(message);
    this.name = "SignatureVerificationError";
  }
}

export class HookRelayError extends Error {
  constructor(message: string) {
    super(message);
    this.name = "HookRelayError";
  }
}

export function sign(rawBody: string | Buffer, secret: string, timestamp = Math.floor(Date.now() / 1000)): string {
  const digest = createHmac("sha256", secret).update(`${timestamp}.`).update(toBuffer(rawBody)).digest("hex");
  return `t=${timestamp},v1=${digest}`;
}

export function verifySignature(
  rawBody: string | Buffer,
  secret: string,
  signature: string | undefined,
  toleranceSeconds = 300,
  now = Math.floor(Date.now() / 1000),
): boolean {
  if (!secret || !signature) {
    return false;
  }

  const header = signature.trim();
  const timestampMatch = header.match(/(?:^|,)\s*t=(\d+)/);
  const timestamp = timestampMatch ? Number(timestampMatch[1]) : undefined;

  if (timestamp !== undefined && Math.abs(now - timestamp) > toleranceSeconds) {
    return false;
  }

  const digests = extractDigests(header);
  const signedPayload = timestamp !== undefined ? `${timestamp}.${toBuffer(rawBody).toString("utf8")}` : toBuffer(rawBody).toString("utf8");
  const expected = createHmac("sha256", secret).update(signedPayload).digest();

  return digests.some((digest) => {
    const actual = Buffer.from(digest, "hex");
    return actual.length === expected.length && timingSafeEqual(actual, expected);
  });
}

export interface IdempotencyStore {
  has(key: string): boolean | Promise<boolean>;
  put(key: string, expiresAt: Date): void | Promise<void>;
}

export class MemoryIdempotencyStore implements IdempotencyStore {
  private readonly entries = new Map<string, number>();

  constructor(private readonly ttlSeconds = 24 * 60 * 60) {}

  has(key: string): boolean {
    const expiresAt = this.entries.get(key);

    if (expiresAt === undefined) {
      return false;
    }

    if (expiresAt <= Date.now()) {
      this.entries.delete(key);
      return false;
    }

    return true;
  }

  put(key: string, expiresAt: Date): void {
    this.entries.set(key, Math.max(Date.now(), expiresAt.getTime()));
  }

  clear(): void {
    this.entries.clear();
  }

  get size(): number {
    return this.entries.size;
  }
}

export type EventHandler<T = unknown> = (event: WebhookEvent<T>) => unknown | Promise<unknown>;

export interface HandleResult<T = unknown> {
  status: "processed" | "duplicate";
  event: WebhookEvent<T>;
  result?: unknown;
}

export interface WebhookHandlerOptions {
  secret: string;
  toleranceSeconds?: number;
  store?: IdempotencyStore;
  idempotencyTtlSeconds?: number;
}

/**
 * Framework-agnostic receiver: verifies, deduplicates, parses, dispatches.
 */
export class WebhookHandler {
  private readonly handlers = new Map<string, EventHandler[]>();
  private readonly store: IdempotencyStore;
  private readonly toleranceSeconds: number;
  private readonly idempotencyTtlSeconds: number;

  constructor(private readonly options: WebhookHandlerOptions) {
    this.store = options.store ?? new MemoryIdempotencyStore();
    this.toleranceSeconds = options.toleranceSeconds ?? 300;
    this.idempotencyTtlSeconds = options.idempotencyTtlSeconds ?? 24 * 60 * 60;
  }

  on<T = unknown>(eventType: string, handler: EventHandler<T>): this {
    const existing = this.handlers.get(eventType) ?? [];
    existing.push(handler as EventHandler);
    this.handlers.set(eventType, existing);
    return this;
  }

  onAny(handler: EventHandler): this {
    return this.on("*", handler);
  }

  async handle<T = unknown>(request: WebhookRequest): Promise<HandleResult<T>> {
    const headers = normalizeHeaders(request.headers);
    const signature = headers[SIGNATURE_HEADER];

    if (!verifySignature(request.rawBody, this.options.secret, signature, this.toleranceSeconds, request.now)) {
      throw new SignatureVerificationError();
    }

    const payload = parseJson<T>(request.rawBody);
    const idempotencyKey = resolveIdempotencyKey(headers, payload);
    const event: WebhookEvent<T> = {
      type: resolveEventType(headers, payload),
      idempotencyKey,
      deliveryId: headers[DELIVERY_HEADER],
      attempt: Number(headers[ATTEMPT_HEADER] ?? 0) || undefined,
      replay: headers["x-webhook-replay"] === "1" || Number(headers["x-webhook-replay"] ?? 0) > 0,
      timestamp: Number(headers[TIMESTAMP_HEADER] ?? 0) || Math.floor(Date.now() / 1000),
      payload,
      headers,
    };

    if (await this.store.has(idempotencyKey)) {
      return { status: "duplicate", event };
    }

    await this.store.put(idempotencyKey, new Date(Date.now() + this.idempotencyTtlSeconds * 1000));

    const handlers = [...(this.handlers.get(event.type) ?? []), ...(this.handlers.get("*") ?? [])];
    let result: unknown;

    for (const handler of handlers) {
      result = await handler(event);
    }

    return { status: "processed", event, result };
  }
}

/**
 * Express-style middleware. Mount with express.raw({ type: "application/json" })
 * and read req.rawBody (set by the host app) or req.body as a Buffer.
 */
export function createExpressMiddleware(handler: WebhookHandler) {
  return async (req: any, res: any): Promise<void> => {
    try {
      const rawBody = req.rawBody ?? (Buffer.isBuffer(req.body) ? req.body : JSON.stringify(req.body ?? {}));
      const result = await handler.handle({ rawBody, headers: req.headers ?? {} });
      res.status(result.status === "duplicate" ? 200 : 202).json({
        received: true,
        duplicate: result.status === "duplicate",
        event_id: result.event.idempotencyKey,
      });
    } catch (error) {
      if (error instanceof SignatureVerificationError) {
        res.status(401).json({ error: error.message });
        return;
      }

      res.status(500).json({ error: error instanceof Error ? error.message : "Webhook processing failed" });
    }
  };
}

export function normalizeHeaders(headers: HeaderMap): Record<string, string> {
  const normalized: Record<string, string> = {};

  for (const [key, value] of Object.entries(headers)) {
    if (Array.isArray(value)) {
      normalized[key.toLowerCase()] = value.join(", ");
    } else if (value !== undefined) {
      normalized[key.toLowerCase()] = String(value);
    }
  }

  return normalized;
}

export function resolveIdempotencyKey(headers: Record<string, string>, payload: unknown): string {
  const candidates = ["idempotency-key", IDEMPOTENCY_HEADER, "x-event-id", "x-webhook-id", DELIVERY_HEADER];

  for (const header of candidates) {
    const value = headers[header];

    if (typeof value === "string" && value.trim() !== "") {
      return value.trim();
    }
  }

  if (payload && typeof payload === "object") {
    const record = payload as Record<string, unknown>;

    for (const key of ["id", "event_id", "eventId", "idempotency_key"]) {
      const value = record[key];

      if (typeof value === "string" && value.trim() !== "") {
        return value.trim();
      }
    }
  }

  return `hash_${createHmac("sha256", "idempotency").update(JSON.stringify(payload)).digest("hex")}`;
}

export function resolveEventType(headers: Record<string, string>, payload: unknown): string {
  const candidates: Array<string | undefined> = [headers[EVENT_HEADER], headers["x-event-type"]];

  if (payload && typeof payload === "object") {
    const record = payload as Record<string, unknown>;
    candidates.push(
      typeof record.type === "string" ? record.type : undefined,
      typeof record.event === "string" ? record.event : undefined,
    );
  }

  for (const candidate of candidates) {
    if (typeof candidate === "string" && candidate.trim() !== "") {
      return candidate.trim();
    }
  }

  return "webhook.received";
}

function extractDigests(header: string): string[] {
  const digests: string[] = [];
  const v1 = header.matchAll(/(?:^|,)\s*v1=([a-f0-9]{64})/gi);

  for (const match of v1) {
    digests.push(match[1].toLowerCase());
  }

  const github = header.match(/^sha256=([a-f0-9]{64})$/i);

  if (github) {
    digests.push(github[1].toLowerCase());
  }

  if (/^[a-f0-9]{64}$/i.test(header)) {
    digests.push(header.toLowerCase());
  }

  return [...new Set(digests)];
}

function toBuffer(rawBody: string | Buffer): Buffer {
  return Buffer.isBuffer(rawBody) ? rawBody : Buffer.from(rawBody, "utf8");
}

function parseJson<T>(rawBody: string | Buffer): T {
  const text = toBuffer(rawBody).toString("utf8");

  try {
    return JSON.parse(text) as T;
  } catch {
    throw new HookRelayError("Webhook body is not valid JSON");
  }
}
