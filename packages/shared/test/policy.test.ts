import { readFileSync } from "node:fs";
import { fileURLToPath } from "node:url";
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

  it("no preset uses charge, enables seo blocking, has overrides or is marked customized", () => {
    for (const p of Object.values(PRESETS)) {
      expect(p.customized).toBe(false);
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

  it("accepts a customized policy that keeps its base preset, with charge and overrides", () => {
    const p = { ...policyFromPreset("balanced"), customized: true, overrides: { gptbot: "charge" } };
    expect(PolicySchema.safeParse(p).success).toBe(true);
  });

  it("rejects preset \"custom\": customization is a flag, the base preset is kept", () => {
    expect(PolicySchema.safeParse({ ...policyFromPreset("open"), preset: "custom" }).success).toBe(false);
  });

  it("requires the customized flag", () => {
    const { customized: _c, ...rest } = policyFromPreset("open");
    expect(PolicySchema.safeParse(rest).success).toBe(false);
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

describe("shared policy cases (also read by the PHP unit tests)", () => {
  const cases = JSON.parse(
    readFileSync(fileURLToPath(new URL("./fixtures/policy-cases.json", import.meta.url)), "utf8"),
  ) as { valid: { name: string; policy: unknown }[]; invalid: { name: string; policy: unknown }[] };

  it.each(cases.valid)("accepts $name", ({ policy }) => {
    expect(PolicySchema.safeParse(policy).success).toBe(true);
  });

  it.each(cases.invalid)("rejects $name", ({ policy }) => {
    expect(PolicySchema.safeParse(policy).success).toBe(false);
  });
});
