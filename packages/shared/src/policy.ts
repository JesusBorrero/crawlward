import { z } from "zod";
import { type Category } from "./registry.js";

export const ActionSchema = z.enum(["allow", "block", "charge"]);
export type Action = z.infer<typeof ActionSchema>;

export const PresetNameSchema = z.enum(["open", "balanced", "strict", "custom"]);
export type PresetName = z.infer<typeof PresetNameSchema>;
export type BuiltInPreset = Exclude<PresetName, "custom">;

const BotIdSchema = z.string().regex(/^[a-z0-9]+(?:-[a-z0-9]+)*$/, "must be a lowercase slug");

export const PolicySchema = z.strictObject({
  schema_version: z.literal(1),
  preset: PresetNameSchema,
  /** One action per category; every category must be present. */
  categories: z.strictObject({
    training: ActionSchema,
    ai_search: ActionSchema,
    user_fetch: ActionSchema,
    seo_search: ActionSchema,
    ai_other: ActionSchema,
    scraper: ActionSchema,
  }) satisfies z.ZodType<Record<Category, Action>>,
  /** Per-bot overrides keyed by registry bot id. */
  overrides: z.record(BotIdSchema, ActionSchema),
  /** Block bots whose IP contradicts their claimed operator (subject to the plugin's 7-day verified-visit gate). */
  block_spoofed: z.boolean(),
  /** SEO safety rail: a `block` on `seo_search` only takes effect when this is true. */
  allow_seo_block: z.boolean(),
});
export type Policy = z.infer<typeof PolicySchema>;

function preset(name: BuiltInPreset, categories: Policy["categories"], blockSpoofed: boolean): Policy {
  return { schema_version: 1, preset: name, categories, overrides: {}, block_spoofed: blockSpoofed, allow_seo_block: false };
}

export const PRESETS: Readonly<Record<BuiltInPreset, Policy>> = Object.freeze({
  open: preset(
    "open",
    { training: "allow", ai_search: "allow", user_fetch: "allow", seo_search: "allow", ai_other: "allow", scraper: "allow" },
    false,
  ),
  balanced: preset(
    "balanced",
    { training: "block", ai_search: "allow", user_fetch: "allow", seo_search: "allow", ai_other: "allow", scraper: "block" },
    true,
  ),
  strict: preset(
    "strict",
    { training: "block", ai_search: "block", user_fetch: "block", seo_search: "allow", ai_other: "block", scraper: "block" },
    true,
  ),
});

/** A fresh, independently mutable copy of a built-in preset. */
export function policyFromPreset(name: BuiltInPreset): Policy {
  return structuredClone(PRESETS[name]);
}
