import { mkdtempSync, readFileSync, rmSync } from "node:fs";
import { tmpdir } from "node:os";
import { basename, join } from "node:path";
import { afterEach, describe, expect, it } from "vitest";
import { emitSchemas } from "../scripts/emit-json-schema.js";

const dirs: string[] = [];
afterEach(() => {
  for (const d of dirs.splice(0)) rmSync(d, { recursive: true, force: true });
});

function tempDir(): string {
  const d = mkdtempSync(join(tmpdir(), "cw-schemas-"));
  dirs.push(d);
  return d;
}

function read(file: string): Record<string, unknown> {
  return JSON.parse(readFileSync(file, "utf8")) as Record<string, unknown>;
}

describe("emitSchemas", () => {
  it("writes registry, policy and ping JSON Schemas", () => {
    const files = emitSchemas(tempDir());
    expect(files.map((f) => basename(f)).sort()).toEqual([
      "ping.schema.json",
      "policy.schema.json",
      "registry.schema.json",
    ]);
    for (const f of files) expect(read(f)).toHaveProperty("$schema");
  });

  it("marks the ping schema as closed to extra properties", () => {
    const ping = emitSchemas(tempDir()).find((f) => f.endsWith("ping.schema.json"))!;
    expect(read(ping).additionalProperties).toBe(false);
  });

  it("requires every category in the policy schema", () => {
    const policy = read(emitSchemas(tempDir()).find((f) => f.endsWith("policy.schema.json"))!);
    const categories = (policy.properties as Record<string, { required: string[] }>).categories;
    expect([...(categories?.required ?? [])].sort()).toEqual(
      ["ai_other", "ai_search", "scraper", "seo_search", "training", "user_fetch"],
    );
  });
});
