import { afterEach, beforeEach, describe, expect, it } from "vitest";
import { app } from "../src/app.js";
import { freshDb } from "./db.js";
import { valid } from "./fixtures.js";

let db: D1Database;
let dispose: () => Promise<void>;

beforeEach(async () => {
  ({ db, dispose } = await freshDb());
});
afterEach(() => dispose());

const count = async () =>
  (await db.prepare("SELECT COUNT(*) AS n FROM pings").first<{ n: number }>())?.n;

/** A stand-in for the Workers rate limiter that remembers the keys it was asked about. */
function limiter(success: boolean) {
  const keys: string[] = [];
  return { keys, limit: async ({ key }: { key: string }) => (keys.push(key), { success }) };
}

describe("limits", () => {
  it("refuses when the limiter says no, keyed by the sending address", async () => {
    const PING_LIMIT = limiter(false);
    const res = await app.request(
      "/v1/ping",
      {
        method: "POST",
        body: JSON.stringify(valid),
        headers: { "cf-connecting-ip": "203.0.113.7" },
      },
      { DB: db, PING_LIMIT },
    );
    expect(res.status).toBe(429);
    expect(PING_LIMIT.keys).toEqual(["203.0.113.7"]);
    expect(await count()).toBe(0);
  });

  it.each([
    ["2001:db8:1:2::1", "2001:db8:1:2::/64"],
    ["2001:db8:1:2:ffff:ffff:ffff:ffff", "2001:db8:1:2::/64"],
    ["2001:0DB8:0001:0002:0:0:0:9", "2001:db8:1:2::/64"],
    ["::1", "0:0:0:0::/64"],
    ["::ffff:203.0.113.7", "203.0.113.7"],
    ["203.0.113.7", "203.0.113.7"],
    ["not an address", "not an address"],
  ])("an IPv6 sender is limited by its /64, which one customer holds: %s", async (address, key) => {
    const PING_LIMIT = limiter(true);
    await app.request("/v1/ping", { method: "POST", body: JSON.stringify(valid), headers: { "cf-connecting-ip": address } }, { DB: db, PING_LIMIT });
    expect(PING_LIMIT.keys).toEqual([key]);
  });

  it("uses one shared key when the address is missing", async () => {
    const PING_LIMIT = limiter(true);
    const res = await app.request(
      "/v1/ping",
      { method: "POST", body: JSON.stringify(valid) },
      { DB: db, PING_LIMIT },
    );
    expect(res.status).toBe(204);
    expect(PING_LIMIT.keys).toEqual(["unknown"]);
  });

  it("works without a limiter", async () => {
    expect(
      (await app.request("/v1/ping", { method: "POST", body: JSON.stringify(valid) }, { DB: db }))
        .status,
    ).toBe(204);
  });

  it("refuses a large body by its Content-Length", async () => {
    const res = await app.request(
      "/v1/ping",
      { method: "POST", body: JSON.stringify(valid), headers: { "content-length": "3000" } },
      { DB: db },
    );
    expect(res.status).toBe(413);
    expect(await count()).toBe(0);
  });

  it("refuses a large body sent without a Content-Length", async () => {
    const chunk = new TextEncoder().encode("x".repeat(1000));
    const body = new ReadableStream<Uint8Array>({
      start(controller) {
        for (let i = 0; i < 3; i++) controller.enqueue(chunk);
        controller.close();
      },
    });
    const res = await app.request(
      "/v1/ping",
      { method: "POST", body, duplex: "half" } as RequestInit,
      { DB: db },
    );
    expect(res.status).toBe(413);
    expect(await count()).toBe(0);
  });
});
