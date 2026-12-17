import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { app } from "../src/app.js";
import { weekOf } from "../src/week.js";
import { freshDb } from "./db.js";

export const valid = {
  install_id: "3f1c2b8e-9a4d-4e6f-8b7a-1c2d3e4f5a6b",
  plugin_version: "0.1.0",
  wp_version: "6.7.1",
  php_version: "8.3.14",
  preset: "balanced",
  policy_customized: false,
  blocking: true,
  coverage: "ok",
  bot_hits_bucket: "100-1k",
  registry_version: "2026.12.11-1",
};

const NOW = Date.UTC(2026, 11, 17, 12);

let db: D1Database;
let dispose: () => Promise<void>;

beforeEach(async () => {
  vi.useFakeTimers({ toFake: ["Date"] });
  vi.setSystemTime(NOW);
  ({ db, dispose } = await freshDb());
});

afterEach(async () => {
  vi.useRealTimers();
  await dispose();
});

const post = (body: string, path = "/v1/ping") =>
  app.request(
    path,
    { method: "POST", body, headers: { "content-type": "application/json" } },
    { DB: db },
  );
const rows = async () => (await db.prepare("SELECT * FROM pings ORDER BY week").all()).results;

describe("POST /v1/ping", () => {
  it("stores a valid report", async () => {
    const res = await post(JSON.stringify(valid));
    expect(res.status).toBe(204);
    expect(await rows()).toEqual([
      { ...valid, policy_customized: 0, blocking: 1, week: weekOf(NOW), received_at: NOW / 1000 },
    ]);
  });

  it("replaces the same site's row in the same week", async () => {
    await post(JSON.stringify(valid));
    vi.setSystemTime(NOW + 3600_000);
    expect((await post(JSON.stringify({ ...valid, preset: "strict" }))).status).toBe(204);
    const stored = await rows();
    expect(stored).toHaveLength(1);
    expect(stored[0]).toMatchObject({ preset: "strict", received_at: NOW / 1000 + 3600 });
  });

  it("keeps one row per week", async () => {
    await post(JSON.stringify(valid));
    vi.setSystemTime(NOW + 7 * 86400_000);
    await post(JSON.stringify(valid));
    expect((await rows()).map((r) => r.week)).toEqual(["2026-12-14", "2026-12-21"]);
  });

  const invalid: [string, string][] = [
    ["missing blocking", JSON.stringify({ ...valid, blocking: undefined })],
    ["an extra domain", JSON.stringify({ ...valid, domain: "example.com" })],
    ["a bad install id", JSON.stringify({ ...valid, install_id: "abc" })],
    ["a raw count", JSON.stringify({ ...valid, bot_hits_bucket: "5" })],
    ["an unknown coverage", JSON.stringify({ ...valid, coverage: "x" })],
    ["a custom preset", JSON.stringify({ ...valid, preset: "custom" })],
    ["blocking as text", JSON.stringify({ ...valid, blocking: "true" })],
    ["not JSON", "not json"],
    ["null", "null"],
    ["an array", "[]"],
    ["a string", '"x"'],
  ];

  it.each(invalid)("rejects %s", async (_name, body) => {
    const res = await post(body);
    expect(res.status).toBe(400);
    expect(await res.json()).toEqual({ error: "invalid" });
    expect(await rows()).toEqual([]);
  });

  it("allows only POST", async () => {
    expect((await app.request("/v1/ping", {}, { DB: db })).status).toBe(405);
  });

  it("knows no other path", async () => {
    expect((await post(JSON.stringify(valid), "/v1/other")).status).toBe(404);
    expect(await rows()).toEqual([]);
  });
});
