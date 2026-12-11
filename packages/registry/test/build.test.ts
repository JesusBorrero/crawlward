import { createHash } from "node:crypto";
import { RegistrySchema } from "@crawlward/shared";
import { describe, expect, it } from "vitest";
import { buildRegistry, computeVersion } from "../src/build.js";
import { NoFallbackError } from "../src/guard.js";
import { UPSTREAM_URL } from "../src/sources.js";
import { fakeFetch, fixture, sourceBodies } from "./fake-fetch.js";

const now = new Date("2026-12-11T03:17:00Z");
const build = (bodies = sourceBodies(), opts: { now?: Date; previous?: Parameters<typeof buildRegistry>[0]["previous"] } = {}) =>
  buildRegistry({ fetch: fakeFetch(bodies), now: opts.now ?? now, previous: opts.previous });

describe("buildRegistry", () => {
  it("builds a schema-valid registry offline", async () => {
    const { registry, json, sha256 } = await build();
    expect(RegistrySchema.safeParse(registry).success).toBe(true);
    expect(registry.bots.find((b) => b.id === "gptbot")?.ip_ranges).toEqual(["132.196.86.0/24", "74.7.244.0/25"]);
    expect(registry.trusted_proxies.cloudflare).toContain("2400:cb00::/32");
    expect(registry.generated_at).toBe("2026-12-11T03:17:00.000Z");
    expect(json.endsWith("\n")).toBe(true);
    expect(json.includes("\r")).toBe(false);
    expect(sha256).toBe(createHash("sha256").update(json, "utf8").digest("hex"));
  });

  it("is byte-identical for identical inputs", async () => {
    const a = await build();
    const b = await build();
    expect(b.json).toBe(a.json);
    expect(b.sha256).toBe(a.sha256);
  });

  it("keeps the same version hash suffix when only the build time changes", async () => {
    const a = await build();
    const b = await build(sourceBodies(), { now: new Date("2026-12-12T03:17:00Z") });
    expect(a.registry.version).toMatch(/^2026\.12\.11-[0-9a-f]{8}$/);
    expect(b.registry.version).toMatch(/^2026\.12\.12-[0-9a-f]{8}$/);
    expect(b.registry.version.slice(-8)).toBe(a.registry.version.slice(-8));
  });

  it("keeps previous ranges when a source fails, and reports it", async () => {
    const previous = (await build()).registry;
    const bodies = sourceBodies();
    bodies.set("https://openai.com/gptbot.json", { status: 503, body: "" });
    const { registry, report } = await build(bodies, { previous });
    expect(registry.bots.find((b) => b.id === "gptbot")?.ip_ranges).toEqual(["132.196.86.0/24", "74.7.244.0/25"]);
    expect(report).toMatch(/openai-gptbot/);
  });

  it("treats an HTML error page served with 200 as a failure", async () => {
    const previous = (await build()).registry;
    const bodies = sourceBodies();
    bodies.set("https://openai.com/gptbot.json", { status: 200, body: fixture("html-error.html") });
    const { registry, report } = await build(bodies, { previous });
    expect(registry.bots.find((b) => b.id === "gptbot")?.ip_ranges).toHaveLength(2);
    expect(report).toMatch(/openai-gptbot/);
  });

  it("refuses to build when a source fails and nothing was published before", async () => {
    const bodies = sourceBodies();
    bodies.set("https://openai.com/gptbot.json", { status: 500, body: "" });
    await expect(build(bodies)).rejects.toBeInstanceOf(NoFallbackError);
  });

  it("reuses previously published uncurated bots when the community list fails", async () => {
    const previous = (await build()).registry;
    const bodies = sourceBodies();
    bodies.set(UPSTREAM_URL, { status: 200, body: "<html>oops</html>" });
    const { registry, report } = await build(bodies, { previous });
    expect(registry.bots.find((b) => b.id === "newsearchbot")).toMatchObject({ category: "ai_search" });
    expect(report).toMatch(/community list/i);
  });

  it("refuses to build when the community list fails on a first build", async () => {
    const bodies = sourceBodies();
    bodies.set(UPSTREAM_URL, { status: 404, body: "" });
    await expect(build(bodies)).rejects.toBeInstanceOf(NoFallbackError);
  });

  it("treats a network exception like a failed fetch", async () => {
    const previous = (await build()).registry;
    const base = fakeFetch(sourceBodies());
    const throwing = async (url: string) => {
      if (url === "https://openai.com/gptbot.json") throw new Error("ECONNRESET");
      return base(url);
    };
    const { report } = await buildRegistry({ fetch: throwing, now, previous });
    expect(report).toMatch(/ECONNRESET/);
  });

  it("lists uncurated bots and counts in the report", async () => {
    const { report } = await build();
    expect(report).toMatch(/## Uncurated bots/);
    expect(report).toMatch(/NewSearchBot/);
    expect(report).toMatch(/## Counts/);
  });
});

describe("computeVersion", () => {
  it("formats the UTC date and an 8-hex content hash", () => {
    expect(computeVersion({ a: 1 }, new Date("2026-01-05T23:59:00Z"))).toMatch(/^2026\.01\.05-[0-9a-f]{8}$/);
    expect(computeVersion({ a: 1 }, now).slice(-8)).not.toBe(computeVersion({ a: 2 }, now).slice(-8));
  });
});

describe("report: generic names", () => {
  it("lists uncurated names shipped as robots-only", async () => {
    const bodies = sourceBodies();
    const robots = JSON.parse(bodies.get(UPSTREAM_URL)!.body) as Record<string, unknown>;
    robots.Spider = { operator: "X", respect: "No", function: "AI Data Scrapers", frequency: "", description: "" };
    bodies.set(UPSTREAM_URL, { status: 200, body: JSON.stringify(robots) });
    const { report, registry } = await build(bodies);
    expect(report).toMatch(/## Robots-only \(generic name\)[\s\S]*- Spider/);
    expect(registry.bots.find((b) => b.id === "spider")?.ua_tokens).toEqual([]);
  });
});

describe("review fixes", () => {
  it("fails a multi-URL source when one URL returns an empty 200 (keeps previous Cloudflare v6)", async () => {
    const previous = (await build()).registry;
    const bodies = sourceBodies();
    bodies.set("https://www.cloudflare.com/ips-v6", { status: 200, body: "" });
    const { registry, report } = await build(bodies, { previous });
    expect(registry.trusted_proxies.cloudflare).toContain("2400:cb00::/32");
    expect(report).toMatch(/cloudflare/);
  });

  it("falls back when the community list parses to zero bots", async () => {
    const previous = (await build()).registry;
    const bodies = sourceBodies();
    bodies.set(UPSTREAM_URL, { status: 200, body: '{"__meta":{}}' });
    const { registry, report } = await build(bodies, { previous });
    expect(registry.bots.find((b) => b.id === "newsearchbot")).toBeDefined();
    expect(report).toMatch(/community list/i);
  });

  it("falls back when the community list shrinks by more than half", async () => {
    const previous = (await build()).registry;
    const bodies = sourceBodies();
    bodies.set(UPSTREAM_URL, {
      status: 200,
      body: JSON.stringify({ OnlyBot: { operator: "X", respect: "No", function: "AI Agents", frequency: "", description: "" } }),
    });
    const { registry, report } = await build(bodies, { previous });
    expect(registry.bots.find((b) => b.id === "newsearchbot")).toBeDefined();
    expect(report).toMatch(/community list.*shr/i);
  });

  it("refuses a first build whose community list is empty", async () => {
    const bodies = sourceBodies();
    bodies.set(UPSTREAM_URL, { status: 200, body: "{}" });
    await expect(build(bodies)).rejects.toBeInstanceOf(NoFallbackError);
  });

  it("drops uncurated tokens that match curated bots' real user agents and reports them", async () => {
    const bodies = sourceBodies();
    const robots = JSON.parse(bodies.get(UPSTREAM_URL)!.body) as Record<string, unknown>;
    const entry = { operator: "X", respect: "No", function: "AI Agents", frequency: "", description: "" };
    robots.OpenAI = entry;
    robots["MistralAI-User/1.0"] = { ...entry, operator: "Mistral AI" };
    bodies.set(UPSTREAM_URL, { status: 200, body: JSON.stringify(robots) });
    const { registry, report } = await build(bodies);
    expect(registry.bots.find((b) => b.id === "openai")?.ua_tokens).toEqual([]);
    expect(registry.bots.find((b) => b.id === "mistralai-user-1-0")?.ua_tokens).toEqual([]);
    expect(report).toMatch(/## Token collisions[\s\S]*OpenAI/);
  });

  it("lists overlapping tokens that the plugin must resolve by longest match", async () => {
    const bodies = sourceBodies();
    const robots = JSON.parse(bodies.get(UPSTREAM_URL)!.body) as Record<string, unknown>;
    robots["Diffbot-User"] = { operator: "Diffbot", respect: "No", function: "AI Agents", frequency: "", description: "" };
    bodies.set(UPSTREAM_URL, { status: 200, body: JSON.stringify(robots) });
    const { report } = await build(bodies);
    expect(report).toMatch(/## Overlapping tokens[\s\S]*Diffbot.*Diffbot-User/);
  });
});
