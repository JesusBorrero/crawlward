import { z } from "zod";
import { PresetNameSchema } from "./policy.js";

export const BOT_HIT_BUCKETS = ["0", "1-100", "100-1k", "1k-10k", "10k+"] as const;
export const COVERAGE_STATES = ["ok", "cached", "error", "unknown"] as const;

const VersionSchema = z.string().min(1).max(64);

/**
 * Weekly opt-in usage ping (spec §4.11). Strict: unknown keys are rejected so the
 * plugin can never send anything beyond these fields (no domain, URLs, IPs or emails).
 */
export const PingPayloadSchema = z.strictObject({
  install_id: z.uuid(),
  plugin_version: VersionSchema,
  wp_version: VersionSchema,
  php_version: VersionSchema,
  /** Base preset the active policy started from. */
  preset: PresetNameSchema,
  policy_customized: z.boolean(),
  /** Whether rules are enforced at all (`enforce`); false while the site only watches. */
  blocking: z.boolean(),
  coverage: z.enum(COVERAGE_STATES),
  bot_hits_bucket: z.enum(BOT_HIT_BUCKETS),
  registry_version: VersionSchema,
});
export type PingPayload = z.infer<typeof PingPayloadSchema>;
