import { readFileSync } from "node:fs";
import { describe, expect, it } from "vitest";
import { ADMIN_REQUESTS, ADMIN_RESPONSES, WARNING_CODES } from "../src/admin.js";
import { ADMIN_SAMPLES } from "./fixtures/admin-samples.js";

interface RequestCase {
  schema: keyof typeof ADMIN_REQUESTS;
  name: string;
  valid: boolean;
  body: unknown;
}
const cases = JSON.parse(readFileSync(new URL("./fixtures/admin-request-cases.json", import.meta.url), "utf8")) as RequestCase[];

describe("admin responses", () => {
  const names = Object.keys(ADMIN_RESPONSES) as (keyof typeof ADMIN_RESPONSES)[];

  it.each(names)("%s accepts its sample and nothing extra", (name) => {
    const sample = ADMIN_SAMPLES[name] as Record<string, unknown>;
    const result = ADMIN_RESPONSES[name].safeParse(sample);
    expect(result.error?.issues ?? []).toEqual([]);
    expect(ADMIN_RESPONSES[name].safeParse({ ...sample, extra: 1 }).success).toBe(false);
  });

  it.each(names)("%s needs every key", (name) => {
    const sample = ADMIN_SAMPLES[name] as Record<string, unknown>;
    for (const key of Object.keys(sample)) {
      const { [key]: _omit, ...rest } = sample;
      expect(ADMIN_RESPONSES[name].safeParse(rest).success, key).toBe(false);
    }
  });

  it("knows the 17 warnings", () => {
    expect(new Set(WARNING_CODES).size).toBe(17);
  });
});

describe("admin requests", () => {
  it.each(cases.map((c) => [`${c.schema}: ${c.name}`, c] as const))("%s", (_name, c) => {
    expect(ADMIN_REQUESTS[c.schema].safeParse(c.body).success).toBe(c.valid);
  });

  it("has a valid and an invalid case for every body", () => {
    for (const schema of Object.keys(ADMIN_REQUESTS)) {
      const own = cases.filter((c) => c.schema === schema);
      expect(new Set(own.map((c) => c.valid)).size, schema).toBe(2);
    }
  });
});
