import { readdirSync, readFileSync } from "node:fs";
import { join } from "node:path";
import { Miniflare, convertV4MiniflareOptions } from "miniflare";

// Paths as strings: the Workers and Node `URL` types differ.
const MIGRATIONS = join(import.meta.dirname, "..", "migrations");

/** Statements of a SQL file, without comments. */
export function statements(sql: string): string[] {
  return sql
    .split("\n")
    .filter((line) => !line.trimStart().startsWith("--"))
    .join("\n")
    .split(";")
    .map((s) => s.trim())
    .filter((s) => s !== "");
}

/** A real local D1 database with every migration applied, as Wrangler would. */
export async function freshDb(): Promise<{ db: D1Database; dispose(): Promise<void> }> {
  const mf = new Miniflare(
    convertV4MiniflareOptions({ modules: true, script: "export default {}", d1Databases: ["DB"] }),
  );
  const db = (await mf.getD1Database("DB")) as unknown as D1Database;
  for (const file of readdirSync(MIGRATIONS)
    .filter((f) => f.endsWith(".sql"))
    .sort()) {
    for (const sql of statements(readFileSync(join(MIGRATIONS, file), "utf8")))
      await db.prepare(sql).run();
  }
  return { db, dispose: () => mf.dispose() };
}
