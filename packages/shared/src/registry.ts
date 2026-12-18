import { z } from "zod";
import { isCanonicalCidr, isValidCidr } from "./cidr.js";

export const CATEGORIES = ["training", "ai_search", "user_fetch", "seo_search", "ai_other", "scraper"] as const;
export const CategorySchema = z.enum(CATEGORIES);
export type Category = z.infer<typeof CategorySchema>;

const SlugSchema = z.string().regex(/^[a-z0-9]+(?:-[a-z0-9]+)*$/, "must be a lowercase slug");
const CidrSchema = z
  .string()
  .regex(/^[0-9A-Fa-f:.]+\/\d{1,3}$/, "must look like address/prefix")
  .refine(isValidCidr, "must be a valid IPv4 or IPv6 CIDR")
  .refine((c) => !isValidCidr(c) || isCanonicalCidr(c), "must not have host bits set (use the network address)")
  .meta({
    description:
      "IPv4 or IPv6 CIDR. The pattern checks shape only; octet ranges and prefix length are validated by the TypeScript schema.",
  });
/**
 * Non-empty, no leading/trailing whitespace, no control characters (robots.txt lines must not be injectable); internal
 * spaces allowed. A pattern (not a transform) so it survives into JSON Schema. Mirrored by the plugin's PHP Validator.
 */
/** Unicode whitespace beyond ASCII that JavaScript's \s matches; checked in a refine so the JSON Schema stays PCRE-safe. */
const UNICODE_EDGE_SPACE = /^[\u00A0\u1680\u2000-\u200A\u2028\u2029\u202F\u205F\u3000\uFEFF]|[\u00A0\u1680\u2000-\u200A\u2028\u2029\u202F\u205F\u3000\uFEFF]$/;
const TokenSchema = z
  .string()
  .regex(
    // eslint-disable-next-line no-control-regex -- matching control characters is the point
    /^[^\t\n\x0B\f\r \x00-\x1F\x7F](?:[^\x00-\x1F\x7F]*[^\t\n\x0B\f\r \x00-\x1F\x7F])?$/,
    "must be non-empty, without surrounding whitespace or control characters",
  )
  .refine((t) => !UNICODE_EDGE_SPACE.test(t), "must not start or end with whitespace");
/**
 * http(s) link with an ASCII host and printable-ASCII rest (these links may be shown in the admin). One pattern, shared
 * verbatim with the plugin's PHP Validator, so both sides accept exactly the same links.
 */
const HttpUrlSchema = z
  .string()
  .regex(/^https?:\/\/[A-Za-z0-9][A-Za-z0-9.-]*(?::\d{1,5})?(?:[/?#][!-~]*)?$/, "must be an http(s) URL");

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

/** Positions of ids already seen earlier in the list. */
function duplicates(ids: string[]): number[] {
  const seen = new Set<string>();
  const dup: number[] = [];
  ids.forEach((id, i) => (seen.has(id) ? dup.push(i) : seen.add(id)));
  return dup;
}

export const RegistrySchema = z
  .strictObject({
    schema_version: z.literal(1),
    version: z.string().regex(/^\d{4}\.\d{2}\.\d{2}[!-~]*$/, "must be YYYY.MM.DD followed by printable ASCII"),
    generated_at: z.iso.datetime(),
    operators: z.array(OperatorSchema),
    bots: z.array(BotSchema),
    trusted_proxies: z.strictObject({ cloudflare: z.array(CidrSchema) }),
  })
  .superRefine((reg, ctx) => {
    for (const i of duplicates(reg.operators.map((o) => o.id))) {
      ctx.addIssue({ code: "custom", path: ["operators", i, "id"], message: `duplicate operator id "${reg.operators[i]!.id}"` });
    }
    for (const i of duplicates(reg.bots.map((b) => b.id))) {
      ctx.addIssue({ code: "custom", path: ["bots", i, "id"], message: `duplicate bot id "${reg.bots[i]!.id}"` });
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
