import { PingPayloadSchema } from "@crawlward/shared";
import { Hono } from "hono";
import { savePing } from "./store.js";

export type Env = { DB: D1Database };

export const app = new Hono<{ Bindings: Env }>();

const invalid = { error: "invalid" } as const;

app.post("/v1/ping", async (c) => {
  let body: unknown;
  try {
    body = JSON.parse(await c.req.text());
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
