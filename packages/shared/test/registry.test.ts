import { describe, expect, it } from "vitest";
import { readFileSync } from "node:fs";
import { fileURLToPath } from "node:url";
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

  it("points a duplicate bot id at the second item", () => {
    const r = validRegistry();
    r.bots.push({ ...r.bots[0]! });
    const dup = RegistrySchema.safeParse(r);
    expect(dup.success).toBe(false);
    expect(dup.error!.issues.find((i) => i.message.includes("duplicate"))!.path).toEqual(["bots", r.bots.length - 1, "id"]);
  });

  it("points a duplicate operator id at the second item", () => {
    const r = validRegistry();
    r.operators.push({ ...r.operators[0]! });
    const dup = RegistrySchema.safeParse(r);
    expect(dup.error!.issues.find((i) => i.message.includes("duplicate"))!.path).toEqual(["operators", r.operators.length - 1, "id"]);
  });

  it("rejects an IP range with host bits set", () => {
    const r = validRegistry();
    r.trusted_proxies.cloudflare = ["10.0.0.1/8"];
    expect(issues(r).some((m) => m.startsWith("trusted_proxies.cloudflare.0"))).toBe(true);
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

describe("RegistrySchema strictness and fidelity", () => {
  it("rejects an unknown key on a bot (e.g. a typo of docs_url)", () => {
    const r = validRegistry() as unknown as { bots: Record<string, unknown>[] };
    r.bots[0]!.docs_ur1 = "https://example.com";
    expect(RegistrySchema.safeParse(r).success).toBe(false);
  });

  it("rejects unknown keys on operators, the root and trusted_proxies", () => {
    const op = validRegistry() as unknown as { operators: Record<string, unknown>[] };
    op.operators[0]!.extra = 1;
    expect(RegistrySchema.safeParse(op).success).toBe(false);
    expect(RegistrySchema.safeParse({ ...validRegistry(), extra: 1 }).success).toBe(false);
    const tp = validRegistry() as unknown as { trusted_proxies: Record<string, unknown> };
    tp.trusted_proxies.fastly = [];
    expect(RegistrySchema.safeParse(tp).success).toBe(false);
  });

  it("rejects tokens with surrounding whitespace instead of silently trimming them", () => {
    const r = validRegistry();
    r.bots[0]!.ua_tokens = [" GPTBot "];
    expect(RegistrySchema.safeParse(r).success).toBe(false);
  });

  it("returns input unchanged (no transforms)", () => {
    const input = validRegistry();
    expect(RegistrySchema.parse(input)).toEqual(input);
  });
});

describe("shared registry cases (also checked by the plugin's PHP Validator)", () => {
  const cases = JSON.parse(
    readFileSync(fileURLToPath(new URL("./fixtures/registry-cases.json", import.meta.url)), "utf8"),
  ) as { valid: { name: string; registry: unknown }[]; invalid: { name: string; registry: unknown }[] };

  it.each(cases.valid.map((c) => [c.name, c.registry]))("accepts %s", (_name, registry) => {
    expect(issues(registry)).toEqual([]);
  });

  it.each(cases.invalid.map((c) => [c.name, c.registry]))("rejects %s", (_name, registry) => {
    expect(issues(registry).length).toBeGreaterThan(0);
  });
});
