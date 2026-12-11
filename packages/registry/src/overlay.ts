import { readFileSync } from "node:fs";
import { CategorySchema, OperatorSchema, type Operator } from "@crawlward/shared";
import { z } from "zod";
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
export interface Overlay {
  operators: Operator[];
  bots: OverlayBot[];
}

export function botIdOf(bot: Pick<OverlayBot, "key" | "id">): string {
  return bot.id ?? slugify(bot.key);
}

function readJson(file: string): unknown {
  return JSON.parse(readFileSync(new URL(`../data/${file}`, import.meta.url), "utf8"));
}

/** Reads and validates `data/operators.json` and `data/bots.json`. Throws with the failing path. */
export function loadOverlay(): Overlay {
  const operators = z.array(OperatorSchema).safeParse(readJson("operators.json"));
  if (!operators.success) throw new Error(`data/operators.json: ${z.prettifyError(operators.error)}`);
  const bots = z.array(OverlayBotSchema).safeParse(readJson("bots.json"));
  if (!bots.success) throw new Error(`data/bots.json: ${z.prettifyError(bots.error)}`);
  return { operators: operators.data, bots: bots.data };
}
