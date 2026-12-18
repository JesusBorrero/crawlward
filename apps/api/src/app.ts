import { PingPayloadSchema } from "@crawlward/shared";
import { Hono } from "hono";
import { savePing } from "./store.js";

/** The Workers Rate Limiting binding, as far as it is used here. */
export interface RateLimit {
  limit(options: { key: string }): Promise<{ success: boolean }>;
}

export type Env = { DB: D1Database; PING_LIMIT?: RateLimit };

/** A report is about 400 bytes. */
export const MAX_BODY = 2048;

export const app = new Hono<{ Bindings: Env }>();

/** Sent with every answer, errors and 404s included: https only, nothing to sniff, cache, frame or run. */
export const SECURITY_HEADERS = {
  "Strict-Transport-Security": "max-age=31536000; includeSubDomains",
  "X-Content-Type-Options": "nosniff",
  "Cache-Control": "no-store",
  "Content-Security-Policy": "default-src 'none'; frame-ancestors 'none'",
} as const;

app.use("*", async (c, next) => {
  await next();
  for (const [name, value] of Object.entries(SECURITY_HEADERS)) c.res.headers.set(name, value);
});

const invalid = { error: "invalid" } as const;

/** The body as text, or null when it is longer than MAX_BODY (read no further than that). */
async function readCapped(body: ReadableStream<Uint8Array> | null): Promise<string | null> {
  if (body === null) return "";
  const reader = body.getReader();
  const chunks: Uint8Array[] = [];
  let size = 0;
  for (;;) {
    const { done, value } = await reader.read();
    if (done) break;
    size += value.byteLength;
    if (size > MAX_BODY) {
      await reader.cancel();
      return null;
    }
    chunks.push(value);
  }
  const all = new Uint8Array(size);
  let at = 0;
  for (const chunk of chunks) {
    all.set(chunk, at);
    at += chunk.byteLength;
  }
  return new TextDecoder().decode(all);
}

app.post("/v1/ping", async (c) => {
  // The address only picks the limiter's bucket; it is never stored or logged.
  if (c.env.PING_LIMIT) {
    const { success } = await c.env.PING_LIMIT.limit({
      key: c.req.header("cf-connecting-ip") ?? "unknown",
    });
    if (!success) return c.body(null, 429);
  }
  if (Number(c.req.header("content-length") ?? 0) > MAX_BODY) return c.body(null, 413);
  const text = await readCapped(c.req.raw.body);
  if (text === null) return c.body(null, 413);

  let body: unknown;
  try {
    body = JSON.parse(text);
  } catch {
    return c.json(invalid, 400);
  }
  const parsed = PingPayloadSchema.safeParse(body);
  if (!parsed.success) return c.json(invalid, 400);
  await savePing(c.env.DB, parsed.data, Date.now());
  return c.body(null, 204);
});

app.all("/v1/ping", (c) => c.body(null, 405));
app.notFound((c) => c.body(null, 404));
