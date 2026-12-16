import { mkdtempSync, readFileSync, rmSync } from "node:fs";
import { tmpdir } from "node:os";
import { basename, join } from "node:path";
import { afterEach, describe, expect, it } from "vitest";
import { emitAdminSchemas, emitSchemas } from "../scripts/emit-json-schema.js";
import { ADMIN_REQUESTS, ADMIN_RESPONSES } from "../src/admin.js";
import { PRESETS, PolicySchema } from "../src/policy.js";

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
      "presets.json",
      "registry.schema.json",
    ]);
    for (const f of files.filter((x) => x.endsWith(".schema.json"))) expect(read(f)).toHaveProperty("$schema");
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

describe("emitted registry schema fidelity", () => {
  type Node = Record<string, unknown> & { properties?: Record<string, Node>; items?: Node; description?: string };
  function registrySchema(): Node {
    return read(emitSchemas(tempDir()).find((f) => f.endsWith("registry.schema.json"))!) as Node;
  }

  it("keeps a whitespace-rejecting pattern on tokens", () => {
    const bot = registrySchema().properties!.bots!.items!;
    expect(bot.properties!.ua_tokens!.items!.pattern).toBeTypeOf("string");
  });

  it("keeps a CIDR shape pattern and documents full CIDR validation as TS-only", () => {
    const item = registrySchema().properties!.trusted_proxies!.properties!.cloudflare!.items!;
    expect(item.pattern).toBeTypeOf("string");
    expect(item.description).toMatch(/CIDR/);
  });

  it("documents on the root that uniqueness and operator references are checked only in TypeScript", () => {
    expect(registrySchema().description).toMatch(/unique/i);
    expect(registrySchema().description).toMatch(/operator/i);
  });
});

describe("presets.json", () => {
  it("writes PRESETS as presets.json", () => {
    const file = emitSchemas(tempDir()).find((f) => f.endsWith("presets.json"))!;
    const presets = read(file);
    expect(presets).toEqual(PRESETS);
    for (const p of Object.values(presets)) expect(PolicySchema.safeParse(p).success).toBe(true);
  });
});

describe("admin API schemas", () => {
  it("writes one file per response and request under admin/", () => {
    const files = emitAdminSchemas(tempDir());
    const names = [...Object.keys(ADMIN_RESPONSES), ...Object.keys(ADMIN_REQUESTS).map((n) => `request-${n}`)];
    expect(files.map((f) => basename(f)).sort()).toEqual(names.map((n) => `${n}.schema.json`).sort());
    for (const f of files) expect(read(f)).toMatchObject({ additionalProperties: false });
  });
});
