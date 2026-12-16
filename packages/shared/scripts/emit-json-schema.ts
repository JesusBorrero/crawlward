import { mkdirSync, writeFileSync } from "node:fs";
import { join, resolve } from "node:path";
import { fileURLToPath } from "node:url";
import { z } from "zod";
import { ADMIN_REQUESTS, ADMIN_RESPONSES } from "../src/admin.js";
import { PingPayloadSchema } from "../src/ping.js";
import { PRESETS, PolicySchema } from "../src/policy.js";
import { RegistrySchema } from "../src/registry.js";

const SCHEMAS = {
  "registry.schema.json": RegistrySchema,
  "policy.schema.json": PolicySchema,
  "ping.schema.json": PingPayloadSchema,
} as const;

/**
 * Writes one JSON Schema (draft 2020-12) per contract into `outDir`, plus `presets.json` (the policy
 * presets, so the PHP plugin's defaults are tested against them); returns the written paths.
 */
export function emitSchemas(outDir: string): string[] {
  mkdirSync(outDir, { recursive: true });
  const paths = Object.entries(SCHEMAS).map(([file, schema]) => {
    const path = join(outDir, file);
    writeFileSync(path, JSON.stringify(z.toJSONSchema(schema), null, 2) + "\n");
    return path;
  });
  const presets = join(outDir, "presets.json");
  writeFileSync(presets, JSON.stringify(PRESETS, null, 2) + "\n");
  return [...paths, presets];
}

/** Writes the admin API bodies to `<outDir>/admin/`; request bodies get a `request-` prefix. Returns the written paths. */
export function emitAdminSchemas(outDir: string): string[] {
  const dir = join(outDir, "admin");
  mkdirSync(dir, { recursive: true });
  const schemas: [string, z.ZodType][] = [
    ...Object.entries(ADMIN_RESPONSES),
    ...Object.entries(ADMIN_REQUESTS).map(([name, schema]): [string, z.ZodType] => [`request-${name}`, schema]),
  ];
  return schemas.map(([name, schema]) => {
    const path = join(dir, `${name}.schema.json`);
    writeFileSync(path, JSON.stringify(z.toJSONSchema(schema), null, 2) + "\n");
    return path;
  });
}

if (process.argv[1] && resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
  const out = process.argv[2] ?? "dist/schemas";
  for (const f of [...emitSchemas(out), ...emitAdminSchemas(out)]) console.log(`wrote ${f}`);
}
