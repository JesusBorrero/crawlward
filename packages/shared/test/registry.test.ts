import { describe, expect, it } from "vitest";
import { CATEGORIES, RegistrySchema } from "../src/registry.js";
import { validRegistry } from "./fixtures.js";

function issues(input: unknown): string[] {
  const r = RegistrySchema.safeParse(input);
  return r.success ? [] : r.error.issues.map((i) => `${i.path.join(".")}: ${i.message}`);
}

describe("RegistrySchema", () => {
  it("accepts a valid registry, including a robots-only bot with no ua_tokens", () => {
    expect(issues(validRegistry())).toEqual([]);
  });

  it("lists the six categories in spec order", () => {
    expect(CATEGORIES).toEqual(["training", "ai_search", "user_fetch", "seo_search", "ai_other", "scraper"]);
  });

  it("rejects duplicate bot ids", () => {
    const r = validRegistry();
    r.bots.push({ ...r.bots[0]! });
    expect(issues(r).some((m) => m.startsWith("bots") && m.includes("gptbot"))).toBe(true);
  });

  it("rejects duplicate operator ids", () => {
    const r = validRegistry();
    r.operators.push({ ...r.operators[0]! });
    expect(issues(r).some((m) => m.startsWith("operators") && m.includes("openai"))).toBe(true);
  });

  it("rejects a bot whose operator does not exist", () => {
    const r = validRegistry();
    r.bots[0]!.operator = "nobody";
    expect(issues(r).some((m) => m.includes("nobody"))).toBe(true);
  });

  it("rejects empty robots_tokens", () => {
    const r = validRegistry();
    r.bots[0]!.robots_tokens = [];
    expect(issues(r).length).toBeGreaterThan(0);
  });

  it("rejects a whitespace-only ua token", () => {
    const r = validRegistry();
    r.bots[0]!.ua_tokens = ["  "];
    expect(issues(r).length).toBeGreaterThan(0);
  });

  it("rejects an invalid CIDR in a bot's ip_ranges with its path", () => {
    const r = validRegistry();
    r.bots[0]!.ip_ranges = ["10.0.0.0/33"];
    expect(issues(r).some((m) => m.startsWith("bots.0.ip_ranges.0"))).toBe(true);
  });

  it("rejects an invalid CIDR in trusted_proxies", () => {
    const r = validRegistry();
    r.trusted_proxies.cloudflare = ["nope"];
    expect(issues(r).some((m) => m.startsWith("trusted_proxies.cloudflare.0"))).toBe(true);
  });

  it("rejects an unknown category", () => {
    const r = validRegistry() as unknown as { bots: { category: string }[] };
    r.bots[0]!.category = "marketing";
    expect(issues(r).length).toBeGreaterThan(0);
  });

  it("rejects ids that are not lowercase slugs", () => {
    const r = validRegistry();
    r.bots[0]!.id = "GPT Bot";
    expect(issues(r).length).toBeGreaterThan(0);
  });

  it("rejects an unsupported schema_version", () => {
    expect(issues({ ...validRegistry(), schema_version: 2 }).length).toBeGreaterThan(0);
  });
});
