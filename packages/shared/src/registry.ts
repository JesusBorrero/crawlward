import { z } from "zod";
import { isValidCidr } from "./cidr.js";

export const CATEGORIES = ["training", "ai_search", "user_fetch", "seo_search", "ai_other", "scraper"] as const;
export const CategorySchema = z.enum(CATEGORIES);
export type Category = z.infer<typeof CategorySchema>;

const SlugSchema = z.string().regex(/^[a-z0-9]+(?:-[a-z0-9]+)*$/, "must be a lowercase slug");
const CidrSchema = z.string().refine(isValidCidr, "must be a valid IPv4 or IPv6 CIDR");
const TokenSchema = z.string().trim().min(1, "must not be blank");

export const OperatorSchema = z.object({
  id: SlugSchema,
  name: z.string().min(1),
  url: z.url().optional(),
  referral_domains: z.array(z.string().min(1)),
  utm_sources: z.array(z.string().min(1)),
});
export type Operator = z.infer<typeof OperatorSchema>;

export const BotSchema = z.object({
  id: SlugSchema,
  name: z.string().min(1),
  operator: SlugSchema,
  category: CategorySchema,
  /** Names written to robots.txt. */
  robots_tokens: z.array(TokenSchema).min(1),
  /** Literal, case-insensitive tokens detected in User-Agent (boundary-matched). Empty for robots-only entries. */
  ua_tokens: z.array(TokenSchema),
  ip_ranges: z.array(CidrSchema),
  respects_robots: z.boolean().nullable(),
  docs_url: z.url().optional(),
});
export type Bot = z.infer<typeof BotSchema>;

function duplicates(ids: string[]): string[] {
  const seen = new Set<string>();
  const dup = new Set<string>();
  for (const id of ids) (seen.has(id) ? dup : seen).add(id);
  return [...dup];
}

export const RegistrySchema = z
  .object({
    schema_version: z.literal(1),
    version: z.string().min(1),
    generated_at: z.iso.datetime(),
    operators: z.array(OperatorSchema),
    bots: z.array(BotSchema),
    trusted_proxies: z.object({ cloudflare: z.array(CidrSchema) }),
  })
  .superRefine((reg, ctx) => {
    for (const id of duplicates(reg.operators.map((o) => o.id))) {
      ctx.addIssue({ code: "custom", path: ["operators"], message: `duplicate operator id "${id}"` });
    }
    for (const id of duplicates(reg.bots.map((b) => b.id))) {
      ctx.addIssue({ code: "custom", path: ["bots"], message: `duplicate bot id "${id}"` });
    }
    const operatorIds = new Set(reg.operators.map((o) => o.id));
    reg.bots.forEach((bot, i) => {
      if (!operatorIds.has(bot.operator)) {
        ctx.addIssue({ code: "custom", path: ["bots", i, "operator"], message: `unknown operator "${bot.operator}"` });
      }
    });
  });
export type Registry = z.infer<typeof RegistrySchema>;
