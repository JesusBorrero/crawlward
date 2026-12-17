import { afterEach, beforeEach, describe, expect, it } from "vitest";
import worker from "../src/index.js";
import { deleteOld } from "../src/store.js";
import { weekOf } from "../src/week.js";
import { freshDb } from "./db.js";

const DAY = 86400_000;

let db: D1Database;
let dispose: () => Promise<void>;

beforeEach(async () => {
  ({ db, dispose } = await freshDb());
});
afterEach(() => dispose());

async function insert(id: string, week: string) {
  await db
    .prepare(
      `INSERT INTO pings VALUES (?, ?, 0, '0.1.0', '6.7.1', '8.3.14', 'balanced', 0, 0, 'ok', '0', '2026.12.11-1')`,
    )
    .bind(id, week)
    .run();
}
const ids = async () =>
  (await db.prepare("SELECT install_id FROM pings").all<{ install_id: string }>()).results.map(
    (r) => r.install_id,
  );

describe("clean-up", () => {
  it("deletes weeks more than 730 days old", async () => {
    const now = Date.now();
    await insert("old", weekOf(now - 738 * DAY));
    await insert("kept", weekOf(now - 723 * DAY));
    expect(await deleteOld(db, now)).toBe(1);
    expect(await ids()).toEqual(["kept"]);
  });

  it("runs from the daily schedule", async () => {
    await insert("old", weekOf(Date.now() - 738 * DAY));
    const waiting: Promise<unknown>[] = [];
    const ctx = {
      waitUntil: (p: Promise<unknown>) => waiting.push(p),
      passThroughOnException: () => {},
    };
    await worker.scheduled(
      {} as ScheduledController,
      { DB: db },
      ctx as unknown as ExecutionContext,
    );
    await Promise.all(waiting);
    expect(await ids()).toEqual([]);
  });
});
