import { readFileSync } from "node:fs";
import { join } from "node:path";
import { afterEach, beforeEach, describe, expect, it } from "vitest";
import { weekOf } from "../src/week.js";
import { freshDb } from "./db.js";

/** The queries of sql/metrics.sql by their `-- name:` line. */
function queries(): Record<string, string> {
  const text = readFileSync(join(import.meta.dirname, "..", "sql", "metrics.sql"), "utf8");
  const found: Record<string, string> = {};
  for (const part of text.split(/^-- name: /m).slice(1)) {
    const [name = "", ...rest] = part.split("\n");
    found[name.trim()] = rest.join("\n").trim();
  }
  return found;
}

const DAY = 86400;

let db: D1Database;
let dispose: () => Promise<void>;

async function row(
  id: string,
  daysAgo: number,
  preset: string,
  customized: number,
  blocking: number,
) {
  const received = Math.floor(Date.now() / 1000) - daysAgo * DAY;
  await db
    .prepare(
      `INSERT INTO pings VALUES (?, ?, ?, '0.1.0', '6.7.1', '8.3.14', ?, ?, ?, 'ok', '1-100', '2026.12.11-1')`,
    )
    .bind(id, weekOf(received * 1000), received, preset, customized, blocking)
    .run();
}

beforeEach(async () => {
  ({ db, dispose } = await freshDb());
  await row("a", 1, "balanced", 0, 1);
  await row("b", 2, "strict", 0, 1);
  await row("c", 3, "balanced", 1, 0);
  await row("d", 20, "open", 0, 1); // Not heard from in 14 days: no longer active.
  await row("e", 9, "balanced", 0, 0); // Its latest report counts.
  await row("e", 2, "balanced", 0, 1);
});
afterEach(() => dispose());

const run = async (name: string) => {
  const sql = queries()[name];
  expect(sql, name).toBeTruthy();
  return (await db.prepare(sql!).all<Record<string, unknown>>()).results;
};

describe("sql/metrics.sql", () => {
  it("counts active sites by their latest report", async () => {
    expect(await run("active_sites")).toEqual([{ active: 4 }]);
  });

  it("gives G2: blocking on, and the stricter reading", async () => {
    expect(await run("g2")).toEqual([
      { active: 4, blocking: 3, blocking_pct: 75, changed: 1, changed_pct: 25 },
    ]);
  });

  it("breaks active sites down by policy", async () => {
    expect(await run("by_policy")).toContainEqual({
      preset: "strict",
      policy_customized: 0,
      blocking: 1,
      sites: 1,
    });
  });

  it("gives G2 per week", async () => {
    const weeks = new Set(
      (await db.prepare("SELECT DISTINCT week FROM pings").all<{ week: string }>()).results.map(
        (r) => r.week,
      ),
    );
    expect((await run("g2_by_week")).map((r) => r.week).sort()).toEqual([...weeks].sort());
  });

  it("runs every query in the file", async () => {
    const names = Object.keys(queries());
    expect(names).toEqual([
      "active_sites",
      "g2",
      "by_policy",
      "by_coverage",
      "by_bucket",
      "by_version",
      "g2_by_week",
      "retention",
    ]);
    for (const name of names) expect(Array.isArray(await run(name)), name).toBe(true);
  });
});
