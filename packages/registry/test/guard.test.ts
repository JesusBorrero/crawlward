import { describe, expect, it } from "vitest";
import { NoFallbackError, SHRINK_THRESHOLD, STALE_DAYS, decideSource } from "../src/guard.js";

const now = new Date("2026-12-11T12:00:00Z");
const cidrs = (n: number) => Array.from({ length: n }, (_, i) => `10.${Math.floor(i / 256)}.${i % 256}.0/24`);
const ok = (n: number, creationTime: string | null = "2026-12-10T00:00:00.000000") => ({ ok: true as const, cidrs: cidrs(n), creationTime });

describe("decideSource", () => {
  it("exposes the agreed constants", () => {
    expect(SHRINK_THRESHOLD).toBe(0.5);
    expect(STALE_DAYS).toBe(180);
  });

  it("uses fresh data when it looks healthy", () => {
    expect(decideSource("s", ok(3), cidrs(3), now)).toEqual({ cidrs: cidrs(3), warnings: [] });
  });

  it("keeps previous data with a warning when the fetch failed", () => {
    const d = decideSource("openai-gptbot", { ok: false, error: "HTTP 503" }, cidrs(5), now);
    expect(d.cidrs).toEqual(cidrs(5));
    expect(d.warnings.join(" ")).toMatch(/openai-gptbot.*HTTP 503/);
  });

  it("treats zero ranges as a failure", () => {
    const d = decideSource("s", ok(0), cidrs(5), now);
    expect(d.cidrs).toEqual(cidrs(5));
    expect(d.warnings).toHaveLength(1);
  });

  it("rejects a shrink of more than 50%", () => {
    const d = decideSource("s", ok(40), cidrs(100), now);
    expect(d.cidrs).toEqual(cidrs(100));
    expect(d.warnings.join(" ")).toMatch(/shr/i);
  });

  it("accepts a shrink of exactly 50% or less", () => {
    expect(decideSource("s", ok(60), cidrs(100), now).cidrs).toHaveLength(60);
    expect(decideSource("s", ok(50), cidrs(100), now).cidrs).toHaveLength(50);
  });

  it("accepts growth and first-time data without previous", () => {
    expect(decideSource("s", ok(10), cidrs(2), now).cidrs).toHaveLength(10);
    expect(decideSource("s", ok(2), undefined, now).cidrs).toHaveLength(2);
  });

  it("throws NoFallbackError when unusable and there is no previous data", () => {
    expect(() => decideSource("s", { ok: false, error: "x" }, undefined, now)).toThrow(NoFallbackError);
    expect(() => decideSource("s", ok(0), [], now)).toThrow(NoFallbackError);
  });

  it("flags stale data (vendor microsecond timestamps without timezone) but still uses it", () => {
    const d = decideSource("bing-bingbot", ok(3, "2024-01-03T10:00:00.121331"), cidrs(3), now);
    expect(d.cidrs).toEqual(cidrs(3));
    expect(d.warnings.join(" ")).toMatch(/bing-bingbot.*stale/i);
  });

  it("does not flag missing or unparsable creationTime as stale", () => {
    expect(decideSource("s", ok(3, null), cidrs(3), now).warnings).toEqual([]);
    expect(decideSource("s", ok(3, "garbage"), cidrs(3), now).warnings).toEqual([]);
  });
});
