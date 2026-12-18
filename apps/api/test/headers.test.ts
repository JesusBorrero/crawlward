import { afterEach, beforeEach, expect, it } from "vitest";
import { app } from "../src/app.js";
import { freshDb } from "./db.js";
import { valid } from "./fixtures.js";

let db: D1Database;
let dispose: () => Promise<void>;

beforeEach(async () => {
  ({ db, dispose } = await freshDb());
});

afterEach(async () => {
  await dispose();
});

const HEADERS = {
  "strict-transport-security": "max-age=31536000; includeSubDomains",
  "x-content-type-options": "nosniff",
  "cache-control": "no-store",
  "content-security-policy": "default-src 'none'; frame-ancestors 'none'",
};

const post = (body: string) => app.request("/v1/ping", { method: "POST", body, headers: { "content-type": "application/json" } }, { DB: db });

it.each([
  ["a valid report", () => post(JSON.stringify(valid)), 204],
  ["an invalid report", () => post("{"), 400],
  ["an unknown path", () => app.request("/", {}, { DB: db }), 404],
  ["a wrong method", () => app.request("/v1/ping", {}, { DB: db }), 405],
] as const)("%s carries the security headers", async (_name, send, status) => {
  const res = await send();
  expect(res.status).toBe(status);
  for (const [name, value] of Object.entries(HEADERS)) expect(res.headers.get(name), name).toBe(value);
});
