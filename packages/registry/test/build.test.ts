import { createHash } from "node:crypto";
import { RegistrySchema } from "@crawlward/shared";
import { describe, expect, it } from "vitest";
import { assertOneSourcePerBot, buildRegistry, computeVersion } from "../src/build.js";
import { NoFallbackError } from "../src/guard.js";
import { IP_SOURCES, UPSTREAM_URL } from "../src/sources.js";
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
    robots.Muse = { operator: "X", respect: "No", function: "AI Data Scrapers", frequency: "", description: "" };
    bodies.set(UPSTREAM_URL, { status: 200, body: JSON.stringify(robots) });
    const { report, registry } = await build(bodies);
    expect(report).toMatch(/## Robots-only \(generic name\)[\s\S]*- Muse/);
    expect(registry.bots.find((b) => b.id === "muse")?.ua_tokens).toEqual([]);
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
    const bodies = sourceBodies();
    const upstream = JSON.parse(bodies.get(UPSTREAM_URL)!.body) as Record<string, unknown>;
    upstream.ThirdBot = upstream.MysteryAgent;
    bodies.set(UPSTREAM_URL, { status: 200, body: JSON.stringify(upstream) });
    const previous = (await build(bodies)).registry;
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

describe("deferred minors from T02", () => {
  it("skips an upstream entry whose name is not usable and reports it, instead of failing the build", async () => {
    const bodies = sourceBodies();
    const upstream = JSON.parse(bodies.get(UPSTREAM_URL)!.body) as Record<string, unknown>;
    upstream["Bad\nBot"] = { operator: "Someone", respect: "No", function: "AI Data Scrapers" };
    upstream["!!!"] = { operator: "Someone", respect: "No", function: "AI Data Scrapers" };
    bodies.set(UPSTREAM_URL, { status: 200, body: JSON.stringify(upstream) });
    const { registry, report } = await build(bodies);
    expect(registry.bots.length).toBe((await build()).registry.bots.length);
    expect(report).toContain('skipped upstream entry "Bad\\nBot"');
    expect(report).toContain('skipped upstream entry "!!!"');
  });

  it("keeps curated respects_robots from the previous registry when the community list fails", async () => {
    const previous = (await build()).registry;
    const bodies = sourceBodies();
    bodies.set(UPSTREAM_URL, { status: 503, body: "" });
    const { registry } = await build(bodies, { previous });
    const before = new Map(previous.bots.map((b) => [b.id, b.respects_robots]));
    const changed = registry.bots.filter((b) => before.has(b.id) && before.get(b.id) !== b.respects_robots);
    expect(changed.map((b) => b.id)).toEqual([]);
    expect(previous.bots.some((b) => b.respects_robots !== null)).toBe(true);
  });

  it("refuses a source list where one bot gets ranges from two sources", () => {
    expect(() =>
      assertOneSourcePerBot([
        { id: "a", urls: ["https://a"], format: "plain-cidr", target: { bots: ["x"] } },
        { id: "b", urls: ["https://b"], format: "plain-cidr", target: { bots: ["x"] } },
      ]),
    ).toThrow(/x.*a.*b/);
    expect(() => assertOneSourcePerBot(IP_SOURCES)).not.toThrow();
  });

  it("builds the same registry from CRLF bodies as from LF bodies", async () => {
    const crlf = new Map([...sourceBodies()].map(([url, r]) => [url, { ...r, body: r.body.replace(/\n/g, "\r\n") }]));
    expect((await build(crlf)).json).toBe((await build()).json);
  });
});

describe("names that must not be in the list", () => {
  const entry = { operator: "Someone", respect: "No", function: "AI Data Scrapers", frequency: "", description: "" };

  it("leaves out excluded names and names inside another crawler's name", async () => {
    const bodies = sourceBodies();
    const upstream = JSON.parse(bodies.get(UPSTREAM_URL)!.body) as Record<string, unknown>;
    expect(upstream).toHaveProperty("facebookexternalhit");
    upstream.Spider = entry;
    upstream.edinb = { ...entry, operator: "Only Edinb" };
    bodies.set(UPSTREAM_URL, { status: 200, body: JSON.stringify(upstream) });
    const { registry, report } = await build(bodies);
    const ids = registry.bots.map((b) => b.id);
    for (const id of ["facebookexternalhit", "spider", "edinb"]) expect(ids).not.toContain(id);
    expect(registry.operators.map((o) => o.name)).not.toContain("Only Edinb");
    expect(report).toContain("- edinb (edinb): inside LinkedInBot; left out");
    expect(report).not.toMatch(/^- edinb$/m);
  });

  it("does not bring them back from the published list when the community list is down", async () => {
    const { registry } = await build();
    const old = registry.bots.find((b) => b.id === "newsearchbot")!;
    const previous = {
      ...registry,
      operators: [...registry.operators, { ...registry.operators[0]!, id: "only-old", name: "Only Old" }],
      bots: [
        ...registry.bots,
        { ...old, id: "facebookexternalhit", name: "facebookexternalhit", robots_tokens: ["facebookexternalhit"] },
        { ...old, id: "spider", name: "Spider", robots_tokens: ["Spider"], ua_tokens: [] },
        { ...old, id: "edinb", name: "edinb", operator: "only-old", robots_tokens: ["edinb"] },
      ],
    };
    const bodies = sourceBodies();
    bodies.set(UPSTREAM_URL, { status: 503, body: "" });
    const result = await build(bodies, { previous });
    expect(result.registry.bots.map((b) => b.id).sort()).toEqual(registry.bots.map((b) => b.id).sort());
    expect(result.registry.operators.map((o) => o.id)).not.toContain("only-old");
    expect(result.report).toContain("edinb (edinb): inside LinkedInBot; left out");
  });
});
