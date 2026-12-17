import type { PingPayload } from "@crawlward/shared";
import { weekOf } from "./week.js";

/** Stores a report as its site's row for the current week, replacing an earlier one of the same week. */
export async function savePing(db: D1Database, p: PingPayload, nowMs: number): Promise<void> {
  await db
    .prepare(
      `INSERT INTO pings (install_id, week, received_at, plugin_version, wp_version, php_version, preset, policy_customized,
        blocking, coverage, bot_hits_bucket, registry_version)
      VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
      ON CONFLICT (install_id, week) DO UPDATE SET received_at = excluded.received_at,
        plugin_version = excluded.plugin_version, wp_version = excluded.wp_version, php_version = excluded.php_version,
        preset = excluded.preset, policy_customized = excluded.policy_customized, blocking = excluded.blocking,
        coverage = excluded.coverage, bot_hits_bucket = excluded.bot_hits_bucket, registry_version = excluded.registry_version`,
    )
    .bind(
      p.install_id,
      weekOf(nowMs),
      Math.floor(nowMs / 1000),
      p.plugin_version,
      p.wp_version,
      p.php_version,
      p.preset,
      p.policy_customized ? 1 : 0,
      p.blocking ? 1 : 0,
      p.coverage,
      p.bot_hits_bucket,
      p.registry_version,
    )
    .run();
}
