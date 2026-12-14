import { z } from "zod";
import { isValidCidr } from "./cidr.js";

export const CATEGORIES = ["training", "ai_search", "user_fetch", "seo_search", "ai_other", "scraper"] as const;
export const CategorySchema = z.enum(CATEGORIES);
export type Category = z.infer<typeof CategorySchema>;

const SlugSchema = z.string().regex(/^[a-z0-9]+(?:-[a-z0-9]+)*$/, "must be a lowercase slug");
const CidrSchema = z
  .string()
  .regex(/^[0-9A-Fa-f:.]+\/\d{1,3}$/, "must look like address/prefix")
  .refine(isValidCidr, "must be a valid IPv4 or IPv6 CIDR")
  .meta({
    description:
      "IPv4 or IPv6 CIDR. The pattern checks shape only; octet ranges and prefix length are validated by the TypeScript schema.",
  });
/**
 * Non-empty, no leading/trailing whitespace, no control characters (robots.txt lines must not be injectable); internal
 * spaces allowed. A pattern (not a transform) so it survives into JSON Schema. Mirrored by the plugin's PHP Validator.
 */
const TokenSchema = z
  .string()
  .regex(
    // eslint-disable-next-line no-control-regex -- matching control characters is the point
    /^[^\s\x00-\x1F\x7F](?:[^\x00-\x1F\x7F]*[^\s\x00-\x1F\x7F])?$/,
    "must be non-empty, without surrounding whitespace or control characters",
  );
/** http(s) only: these links may be shown in the admin. */
const HttpUrlSchema = z.url({ protocol: /^https?$/ });

export const OperatorSchema = z.strictObject({
  id: SlugSchema,
  name: z.string().min(1),
  url: HttpUrlSchema.optional(),
  referral_domains: z.array(z.string().min(1)),
  utm_sources: z.array(z.string().min(1)),
});
export type Operator = z.infer<typeof OperatorSchema>;

export const BotSchema = z.strictObject({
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
  docs_url: HttpUrlSchema.optional(),
});
export type Bot = z.infer<typeof BotSchema>;

function duplicates(ids: string[]): string[] {
  const seen = new Set<string>();
  const dup = new Set<string>();
  for (const id of ids) (seen.has(id) ? dup : seen).add(id);
  return [...dup];
}

export const RegistrySchema = z
  .strictObject({
    schema_version: z.literal(1),
    version: z.string().regex(/^\d{4}\.\d{2}\.\d{2}/, "must start with YYYY.MM.DD"),
    generated_at: z.iso.datetime(),
    operators: z.array(OperatorSchema),
    bots: z.array(BotSchema),
    trusted_proxies: z.strictObject({ cloudflare: z.array(CidrSchema) }),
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
  })
  .meta({
    description:
      "Crawlward bot registry. Unique operator/bot ids and bot.operator references are checked only by the TypeScript schema; consumers of this JSON Schema must check them separately.",
  });
export type Registry = z.infer<typeof RegistrySchema>;
