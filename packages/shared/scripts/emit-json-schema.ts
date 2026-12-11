import { mkdirSync, writeFileSync } from "node:fs";
import { join, resolve } from "node:path";
import { fileURLToPath } from "node:url";
import { z } from "zod";
import { PingPayloadSchema } from "../src/ping.js";
import { PolicySchema } from "../src/policy.js";
import { RegistrySchema } from "../src/registry.js";

const SCHEMAS = {
  "registry.schema.json": RegistrySchema,
  "policy.schema.json": PolicySchema,
  "ping.schema.json": PingPayloadSchema,
} as const;

/** Writes one JSON Schema (draft 2020-12) per contract into `outDir`; returns the written paths. */
export function emitSchemas(outDir: string): string[] {
  mkdirSync(outDir, { recursive: true });
  return Object.entries(SCHEMAS).map(([file, schema]) => {
    const path = join(outDir, file);
    writeFileSync(path, JSON.stringify(z.toJSONSchema(schema), null, 2) + "\n");
    return path;
  });
}

if (process.argv[1] && resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
  const out = process.argv[2] ?? "dist/schemas";
  for (const f of emitSchemas(out)) console.log(`wrote ${f}`);
}
