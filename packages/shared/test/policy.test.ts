import { describe, expect, it } from "vitest";
import { PRESETS, PolicySchema, policyFromPreset } from "../src/policy.js";

describe("presets", () => {
  it("balanced blocks training and scraper, allows the rest, blocks spoofed", () => {
    const p = PRESETS.balanced;
    expect(p.categories).toEqual({
      training: "block",
      ai_search: "allow",
      user_fetch: "allow",
      seo_search: "allow",
      ai_other: "allow",
      scraper: "block",
    });
    expect(p.block_spoofed).toBe(true);
    expect(p.preset).toBe("balanced");
  });

  it("strict allows only seo_search and blocks spoofed", () => {
    const p = PRESETS.strict;
    const allowed = Object.entries(p.categories).filter(([, a]) => a === "allow").map(([c]) => c);
    expect(allowed).toEqual(["seo_search"]);
    expect(p.block_spoofed).toBe(true);
  });

  it("open allows everything and only logs spoofed", () => {
    expect(Object.values(PRESETS.open.categories).every((a) => a === "allow")).toBe(true);
    expect(PRESETS.open.block_spoofed).toBe(false);
  });

  it("no preset uses charge or enables seo blocking, and all have no overrides", () => {
    for (const p of Object.values(PRESETS)) {
      expect(Object.values(p.categories)).not.toContain("charge");
      expect(p.allow_seo_block).toBe(false);
      expect(p.overrides).toEqual({});
    }
  });

  it("every preset is a valid policy", () => {
    for (const p of Object.values(PRESETS)) expect(PolicySchema.safeParse(p).success).toBe(true);
  });

  it("policyFromPreset returns an independent copy", () => {
    const p = policyFromPreset("balanced");
    p.categories.training = "allow";
    p.overrides["gptbot"] = "allow";
    expect(PRESETS.balanced.categories.training).toBe("block");
    expect(PRESETS.balanced.overrides).toEqual({});
  });
});

describe("PolicySchema", () => {
  it("rejects a policy missing a category", () => {
    const p = policyFromPreset("open") as unknown as { categories: Record<string, string> };
    delete p.categories.scraper;
    expect(PolicySchema.safeParse(p).success).toBe(false);
  });

  it("rejects an unknown action", () => {
    const p = policyFromPreset("open") as unknown as { categories: Record<string, string> };
    p.categories.training = "maybe";
    expect(PolicySchema.safeParse(p).success).toBe(false);
  });

  it("rejects an override keyed by a non-slug bot id", () => {
    const p = { ...policyFromPreset("open"), overrides: { "GPT Bot": "block" } };
    expect(PolicySchema.safeParse(p).success).toBe(false);
  });

  it("accepts a custom policy with charge and overrides", () => {
    const p = { ...policyFromPreset("balanced"), preset: "custom", overrides: { gptbot: "charge" } };
    expect(PolicySchema.safeParse(p).success).toBe(true);
  });
});

describe("PolicySchema strictness", () => {
  it("rejects unknown keys at the root and inside categories", () => {
    expect(PolicySchema.safeParse({ ...policyFromPreset("open"), extra: true }).success).toBe(false);
    const p = policyFromPreset("open") as unknown as { categories: Record<string, string> };
    p.categories.marketing = "allow";
    expect(PolicySchema.safeParse(p).success).toBe(false);
  });
});
