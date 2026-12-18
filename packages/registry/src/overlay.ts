import { readFileSync } from "node:fs";
import { CategorySchema, OperatorSchema, type Operator } from "@crawlward/shared";
import { z } from "zod";
import { isExcluded, type Exclusion } from "./names.js";
import { slugify } from "./parse.js";

const Slug = z.string().regex(/^[a-z0-9]+(?:-[a-z0-9]+)*$/);
const Token = z.string().regex(/^\S(?:.*\S)?$/);

/** A curated bot. `key` is the bot's name as used upstream and in robots.txt. */
export const OverlayBotSchema = z.strictObject({
  key: Token,
  id: Slug.optional(),
  name: z.string().min(1).optional(),
  operator: Slug,
  category: CategorySchema,
  robots_tokens: z.array(Token).min(1).optional(),
  ua_tokens: z.array(Token).optional(),
  respects_robots: z.boolean().nullable().optional(),
  docs_url: z.url().optional(),
});
export type OverlayBot = z.infer<typeof OverlayBotSchema>;
export const KnownUserAgentSchema = z.strictObject({ bot: Slug.nullable(), ua: z.string().min(1) });
const ExclusionSchema = z.strictObject({ key: Token, reason: z.string().min(1) });
export type KnownUserAgent = z.infer<typeof KnownUserAgentSchema>;

export interface Overlay {
  operators: Operator[];
  bots: OverlayBot[];
  /** Lowercased upstream operator name → curated operator id. */
  aliases?: Record<string, string>;
  /** Real User-Agents of curated bots (`bot`) and of ordinary clients (`bot: null`) that no other token may match. */
  knownUserAgents?: KnownUserAgent[];
  /** Community-list names we never publish. */
  exclusions?: Exclusion[];
  /** Names of well-known crawlers outside our list that no published robots.txt name may occur in. */
  otherCrawlers?: string[];
}
export type LoadedOverlay = Required<Overlay>;

export function botIdOf(bot: Pick<OverlayBot, "key" | "id">): string {
  return bot.id ?? slugify(bot.key);
}

function readJson(file: string): unknown {
  return JSON.parse(readFileSync(new URL(`../data/${file}`, import.meta.url), "utf8"));
}

/** Reads and validates the files in `data/`. Throws with the failing path. */
export function loadOverlay(): LoadedOverlay {
  const operators = z.array(OperatorSchema).safeParse(readJson("operators.json"));
  if (!operators.success) throw new Error(`data/operators.json: ${z.prettifyError(operators.error)}`);
  const bots = z.array(OverlayBotSchema).safeParse(readJson("bots.json"));
  if (!bots.success) throw new Error(`data/bots.json: ${z.prettifyError(bots.error)}`);
  const aliases = z.record(z.string(), Slug).safeParse(readJson("aliases.json"));
  if (!aliases.success) throw new Error(`data/aliases.json: ${z.prettifyError(aliases.error)}`);
  const known = z.array(KnownUserAgentSchema).safeParse(readJson("known-user-agents.json"));
  if (!known.success) throw new Error(`data/known-user-agents.json: ${z.prettifyError(known.error)}`);
  const exclusions = z.array(ExclusionSchema).safeParse(readJson("exclusions.json"));
  if (!exclusions.success) throw new Error(`data/exclusions.json: ${z.prettifyError(exclusions.error)}`);
  const others = z.array(Token).safeParse(readJson("other-crawlers.json"));
  if (!others.success) throw new Error(`data/other-crawlers.json: ${z.prettifyError(others.error)}`);

  const overlay = {
    operators: operators.data,
    bots: bots.data,
    aliases: aliases.data,
    knownUserAgents: known.data,
    exclusions: exclusions.data,
    otherCrawlers: others.data,
  };
  checkOverlay(overlay);
  return overlay;
}

/** Throws when the files contradict each other. */
export function checkOverlay({ operators, bots, aliases, knownUserAgents, exclusions }: LoadedOverlay): void {
  const operatorIds = new Set(operators.map((o) => o.id));
  for (const [alias, id] of Object.entries(aliases)) {
    if (alias !== alias.toLowerCase()) throw new Error(`data/aliases.json: "${alias}" must be lowercase`);
    if (!operatorIds.has(id)) throw new Error(`data/aliases.json: "${alias}" → unknown operator "${id}"`);
  }
  const botIds = new Set(bots.map(botIdOf));
  for (const k of knownUserAgents) {
    if (k.bot !== null && !botIds.has(k.bot)) throw new Error(`data/known-user-agents.json: unknown bot "${k.bot}"`);
  }
  for (const { key } of bots) {
    if (isExcluded(key, exclusions)) throw new Error(`data/exclusions.json: "${key}" is also in data/bots.json`);
  }
}
