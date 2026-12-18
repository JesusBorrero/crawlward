import { mkdtempSync, readFileSync, rmSync } from "node:fs";
import { tmpdir } from "node:os";
import { join } from "node:path";
import { Ajv2020 } from "ajv/dist/2020.js";
import { afterAll, describe, expect, it } from "vitest";
import { emitAdminSchemas, emitSchemas } from "../scripts/emit-json-schema.js";

const dir = mkdtempSync(join(tmpdir(), "cw-fidelity-"));
afterAll(() => rmSync(dir, { recursive: true, force: true }));
const files = [...emitSchemas(dir), ...emitAdminSchemas(join(dir, "admin"))];

function validator(name: string) {
  const file = files.find((f) => f.replaceAll("\\", "/").endsWith(`/${name}`));
  if (!file) throw new Error(`no emitted schema ${name}`);
  const ajv = new Ajv2020({ strict: false, allErrors: true });
  return ajv.compile(JSON.parse(readFileSync(file, "utf8")) as object);
}

function cases<T>(file: string): T {
  return JSON.parse(readFileSync(new URL(`./fixtures/${file}`, import.meta.url), "utf8")) as T;
}

/** Rules the TypeScript schema checks in code (superRefine / refine) and JSON Schema cannot express; see its description. */
const TS_ONLY = new Set([
  "duplicate operator id",
  "duplicate bot id",
  "bot operator unknown",
  "token with leading no-break space",
  "ipv4 range with host bits",
  "ipv6 range with host bits",
  "cidr prefix 33",
  "cidr ipv4-mapped ipv6",
]);

describe("emitted JSON Schemas agree with the zod schemas on the shared cases", () => {
  const registry = cases<{ valid: { name: string; registry: unknown }[]; invalid: { name: string; registry: unknown }[] }>(
    "registry-cases.json",
  );
  const validRegistry = validator("registry.schema.json");

  it.each(registry.valid.map((c) => [c.name, c.registry]))("registry schema accepts %s", (_n, r) => {
    expect(validRegistry(r), JSON.stringify(validRegistry.errors)).toBe(true);
  });

  it.each(registry.invalid.filter((c) => !TS_ONLY.has(c.name)).map((c) => [c.name, c.registry]))(
    "registry schema rejects %s",
    (_n, r) => expect(validRegistry(r)).toBe(false),
  );

  it.each(registry.invalid.filter((c) => TS_ONLY.has(c.name)).map((c) => [c.name, c.registry]))(
    "%s is really left to the TypeScript schema",
    (_n, r) => expect(validRegistry(r)).toBe(true),
  );

  const policy = cases<{ valid: { name: string; policy: unknown }[]; invalid: { name: string; policy: unknown }[] }>(
    "policy-cases.json",
  );
  const validPolicy = validator("policy.schema.json");

  it.each(policy.valid.map((c) => [c.name, c.policy]))("policy schema accepts %s", (_n, p) => {
    expect(validPolicy(p), JSON.stringify(validPolicy.errors)).toBe(true);
  });

  it.each(policy.invalid.map((c) => [c.name, c.policy]))("policy schema rejects %s", (_n, p) => {
    expect(validPolicy(p)).toBe(false);
  });

  const requests = cases<{ schema: string; name: string; valid: boolean; body: unknown }[]>("admin-request-cases.json");
  it.each(requests.map((c) => [`${c.schema}: ${c.name}`, c]))("admin request schema agrees on %s", (_n, c) => {
    const validate = validator(`request-${c.schema}.schema.json`);
    expect(validate(c.body), JSON.stringify(validate.errors)).toBe(c.valid);
  });
});
