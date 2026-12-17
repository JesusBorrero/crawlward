import { describe, expect, it } from "vitest";
import { BOT_HIT_BUCKETS, COVERAGE_STATES, PingPayloadSchema } from "../src/ping.js";

const valid = {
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

describe("PingPayloadSchema", () => {
  it("accepts a valid payload", () => {
    expect(PingPayloadSchema.safeParse(valid).success).toBe(true);
  });

  it("rejects any extra key, so nothing beyond the spec can leak", () => {
    expect(PingPayloadSchema.safeParse({ ...valid, domain: "example.com" }).success).toBe(false);
  });

  it("reports the base preset, so \"custom\" is not a valid value", () => {
    expect(PingPayloadSchema.safeParse({ ...valid, preset: "custom" }).success).toBe(false);
  });

  it("rejects a non-uuid install_id", () => {
    expect(PingPayloadSchema.safeParse({ ...valid, install_id: "example.com" }).success).toBe(false);
  });

  it("rejects a raw count instead of a bucket", () => {
    expect(PingPayloadSchema.safeParse({ ...valid, bot_hits_bucket: "5" }).success).toBe(false);
  });

  it("rejects a missing field", () => {
    const { coverage: _omit, ...rest } = valid;
    expect(PingPayloadSchema.safeParse(rest).success).toBe(false);
  });

  it("requires blocking as a boolean", () => {
    const { blocking: _omit, ...rest } = valid;
    expect(PingPayloadSchema.safeParse(rest).success).toBe(false);
    expect(PingPayloadSchema.safeParse({ ...valid, blocking: "yes" }).success).toBe(false);
    expect(PingPayloadSchema.safeParse({ ...valid, blocking: false }).success).toBe(true);
  });

  it("rejects overlong version strings", () => {
    expect(PingPayloadSchema.safeParse({ ...valid, wp_version: "x".repeat(65) }).success).toBe(false);
  });

  it("exposes the exact bucket and coverage values from the spec", () => {
    expect(BOT_HIT_BUCKETS).toEqual(["0", "1-100", "100-1k", "1k-10k", "10k+"]);
    expect(COVERAGE_STATES).toEqual(["ok", "cached", "error", "unknown"]);
  });
});
