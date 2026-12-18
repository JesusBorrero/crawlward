import { z } from "zod";
import { COVERAGE_STATES, PingPayloadSchema } from "./ping.js";
import { PresetNameSchema } from "./policy.js";
import { CategorySchema } from "./registry.js";

/**
 * Bodies of the plugin's admin REST API (`/wp-json/crawlward/v1/…`). Every key is always present; "nothing" is null.
 * Times are Unix seconds, days are site-local. The plugin's PHP tests check real answers against these schemas.
 */

const Slug = z.string().regex(/^[a-z0-9]+(?:-[a-z0-9]+)*$/, "must be a lowercase slug");
const Day = z.string().regex(/^\d{4}-\d{2}-\d{2}$/, "must be YYYY-MM-DD");
const Count = z.int().nonnegative();
const Time = z.int().nonnegative();

/** `charge` is reserved and never offered or reported by the admin API. */
const RuleAction = z.enum(["allow", "block"]);
const TRUSTED_HEADERS = ["X-Forwarded-For", "X-Real-IP"] as const;
const TrustedHeader = z.enum(TRUSTED_HEADERS);

const CategoryActions = z.strictObject({
  training: RuleAction,
  ai_search: RuleAction,
  user_fetch: RuleAction,
  seo_search: RuleAction,
  ai_other: RuleAction,
  scraper: RuleAction,
});

export const AdminPolicySchema = z.strictObject({
  schema_version: z.literal(1),
  preset: PresetNameSchema,
  customized: z.boolean(),
  categories: CategoryActions,
  overrides: z.record(Slug, RuleAction),
  block_spoofed: z.boolean(),
  allow_seo_block: z.boolean(),
});
export type AdminPolicy = z.infer<typeof AdminPolicySchema>;

const Presets = z.strictObject({ open: AdminPolicySchema, balanced: AdminPolicySchema, strict: AdminPolicySchema });

/** What the saved rules say about a bot; it only takes effect while `Enforcement.on`. */
const Rule = z.strictObject({
  action: RuleAction,
  reason: z.enum(["allowed", "category", "override", "seo_rail"]),
  override: RuleAction.nullable(),
});

/**
 * `dormant_rules`: blocking one bot now would also bring back other rules the owner saved earlier.
 * `allows_all`: blocking is on, but the rules block nothing.
 */
const Enforcement = z.strictObject({ on: z.boolean(), dormant_rules: z.boolean(), allows_all: z.boolean() });

const Counting = z.enum(["off", "working", "broken", "unconfirmed"]);
const Period = z.strictObject({ from: Day, to: Day });
const Meta = z.strictObject({
  period: z.strictObject({ from: Day, to: Day, days: z.union([z.literal(7), z.literal(30)]) }),
  updated_at: Time.nullable(),
  data_since: Day.nullable(),
  counting: Counting,
  enforcement: Enforcement,
});

const BotRef = z.strictObject({ id: z.string(), name: z.string() });

const RatioRow = z.strictObject({
  operator_id: z.string(),
  name: z.string(),
  read: Count,
  blocked: Count,
  visits: Count.nullable(),
  ratio: z.number().nullable(),
  state: z.enum(["tracking_off", "not_measurable", "not_working", "unconfirmed", "no_visitors", "no_reads", "ratio"]),
  search_excluded: z.boolean(),
  since: Day.nullable(),
});

const Suggestion = z.strictObject({
  operator_id: z.string(),
  name: z.string(),
  reason: z.enum(["ratio", "no_visitors", "not_measurable"]),
  read: Count,
  visits: Count.nullable(),
  ratio: z.number().nullable(),
  block: z.array(BotRef).min(1),
  keep: z.array(BotRef),
  /** The days its numbers cover: at most 30, fewer when the data or the company's own counting started later. */
  period: Period,
  search_excluded: z.boolean(),
});

export const WARNING_CODES = [
  "cache_cached",
  "cache_error",
  "cache_plugin",
  "counting_broken",
  "counting_unconfirmed",
  "proxy",
  "only_fakes",
  "policy_invalid",
  "robots_file",
  "robots_not_root",
  "llms",
  "registry_install",
  "registry_missing",
  "registry_stale",
  "registry_signature",
  "database",
  "cron",
] as const;
const Warning = z.strictObject({ code: z.enum(WARNING_CODES), data: z.record(z.string(), z.unknown()) });
export type AdminWarning = z.infer<typeof Warning>;

const CoverageResult = z.enum(COVERAGE_STATES);

const CacheStatus = z.strictObject({
  enabled: z.boolean(),
  adapters: z.array(
    z.strictObject({
      id: z.string(),
      name: z.string(),
      active: z.boolean(),
      supported: z.boolean(),
      added_count: Count,
      applied: Time.nullable(),
      error: z.string().nullable(),
      pending_revert: z.boolean(),
      pending_rules: z.boolean(),
    }),
  ),
  hosts: z.array(z.string()),
  search_engines_cached: z.boolean(),
  multisite_unsupported: z.boolean(),
  selftest: z.strictObject({
    result: CoverageResult,
    time: Time.nullable(),
    pages: z.array(
      z.strictObject({
        url: z.string(),
        results: z.array(z.strictObject({ result: CoverageResult, reason: z.string().nullable(), http: Count })),
        cache_headers: z.record(z.string(), z.string()),
      }),
    ),
    hosts: z.array(z.string()),
  }),
});

const LLMS_STATUS = {
  enabled: z.boolean(),
  mode: z.enum(["discouraged", "physical", "not_root", "plain_permalinks", "virtual"]),
  conflicts: z.array(z.enum(["yoast", "rank_math", "aioseo", "website_llms_txt"])),
  check: z
    .strictObject({ result: z.enum(["ours", "other", "missing", "error"]), http: Count, time: Time })
    .nullable(),
};

const RobotsMode = z.enum(["physical", "not_root", "virtual"]);
const RobotsConflict = z.strictObject({ token: z.string(), blocked: z.array(BotRef), allowed: z.array(BotRef) });

const Settings = z.strictObject({
  retention_days: z.int().min(7).max(90),
  email_enabled: z.boolean(),
  trusted_header: TrustedHeader.nullable(),
  usage_ping: z.boolean(),
  llms_txt: z.boolean(),
  registry_sync: z.boolean(),
  cache_autoconfig: z.boolean(),
  referral_tracking: z.boolean(),
});

const BotRow = z.strictObject({
  id: z.string(),
  name: z.string(),
  operator_id: z.string(),
  operator_name: z.string(),
  category: CategorySchema,
  docs_url: z.string().nullable(),
  in_registry: z.boolean(),
  /** Only a robots.txt name (e.g. Google-Extended): it never visits under this name. */
  robots_only: z.boolean(),
  /** The company publishes this bot's addresses, so its visits can be verified. */
  verifiable: z.boolean(),
  verified: Count,
  unverifiable: Count,
  fake: Count,
  blocked: Count,
  read: Count,
  rule: Rule,
});

const Health = z.strictObject({
  warnings: z.array(Warning),
  cache: CacheStatus,
  /** Null parts could not be read from the database. */
  referrals: z
    .strictObject({
      status: Counting,
      result: z.enum(["ok", "no_script", "endpoint_blocked", "error", "unknown"]),
      time: Time.nullable(),
      broken: Time.nullable(),
    })
    .nullable(),
  llms: z.strictObject(LLMS_STATUS),
  robots: z.strictObject({ mode: RobotsMode, conflicts: z.array(RobotsConflict) }),
  ip: z.strictObject({
    trusted_header: TrustedHeader.nullable(),
    visits: z.strictObject({ total: Count, behind_proxy: Count }).nullable(),
    /** Headers on the administrator's own request; names only, never an address. */
    headers_present: z.array(TrustedHeader),
    suggested_header: TrustedHeader.nullable(),
  }),
  spoof_gate: z.strictObject({
    /** Fakes are being blocked now: the switch is set and blocking is on. */
    on: z.boolean(),
    companies: z
      .array(
        z.strictObject({
          operator_id: z.string(),
          name: z.string(),
          state: z.enum(["active", "waiting"]),
          last_verified: Time.nullable(),
          fake: Count,
        }),
      )
      .nullable(),
  }),
  registry: z.strictObject({
    version: z.string().nullable(),
    source: z.enum(["bundled", "downloaded"]).nullable(),
    sync: z.boolean(),
    last_sync: Time.nullable(),
    last_attempt: Time.nullable(),
    last_error: z.string().nullable(),
    install_error: z.string().nullable(),
    /** False: this build has no signing key, so it downloads no bot list update. */
    signed_build: z.boolean(),
    /** The latest download was refused because its signature was missing or wrong. */
    signature_failed: z.boolean(),
  }),
  system: z.strictObject({ db_expected: Count, db_installed: Count, updated_at: Time.nullable() }),
});

/** `last` is the last try, also of a test; `next` is null while the weekly email is off. */
const EMAIL_STATUS = {
  to: z.string(),
  last: z.strictObject({ time: Time, ok: z.boolean(), error: z.string().nullable() }).nullable(),
  next: Time.nullable(),
};

/** Response bodies by name; each is written to `dist/schemas/admin/<name>.schema.json`. */
export const ADMIN_RESPONSES = {
  overview: z.strictObject({
    meta: Meta,
    /** `ai_*` are real AI bots: no search engines, no fakes; blocked attempts included. `blocked` can include fakes. */
    totals: z.strictObject({
      ai_visits: Count,
      ai_verified: Count,
      ai_unverifiable: Count,
      ai_read: Count,
      search_visits: Count,
      fake: Count,
      blocked: Count,
    }),
    /** Whose the blocked visits were; null when there were none or nothing true can be said about it. */
    turned_away: z
      .strictObject({
        type: z.enum(["company", "fakes_as", "fakes", "top"]),
        share: z.enum(["all", "most"]).nullable(),
        name: z.string().nullable(),
        count: Count,
      })
      .nullable(),
    operators: z.array(RatioRow).max(5),
    ratio_period: Period,
    suggestions: z.array(Suggestion),
    coverage: z.strictObject({ result: CoverageResult, time: Time.nullable() }),
    warnings: z.array(Warning),
  }),
  operators: z.strictObject({
    meta: Meta,
    ratio_period: Period,
    /** False when there is no usable bot list: then no bot is recognised. */
    bot_list: z.boolean(),
    operators: z.array(
      z.strictObject({
        operator_id: z.string(),
        name: z.string(),
        /** The registry's group for bots nobody claims: not one company. */
        grouped: z.boolean(),
        ai_visits: Count,
        search_visits: Count,
        fake: Count,
        blocked: Count,
        policy: z.enum(["allowed", "blocked", "mixed"]),
        bots: z.array(
          z.strictObject({
            id: z.string(),
            name: z.string(),
            category: CategorySchema,
            robots_only: z.boolean(),
            in_registry: z.boolean(),
            visits: Count,
            rule: Rule,
          }),
        ),
        ratio: RatioRow.nullable(),
      }),
    ),
    suggestions: z.array(Suggestion),
  }),
  bots: z.strictObject({ meta: Meta, bots: z.array(BotRow) }),
  bot: z.strictObject({
    meta: Meta,
    bot: BotRow,
    /** `counts` is null for a day the totals do not cover yet. */
    series: z.array(
      z.strictObject({
        day: Day,
        counts: z
          .strictObject({ verified: Count, unverifiable: Count, fake: Count, blocked: Count, read: Count })
          .nullable(),
      }),
    ),
  }),
  pages: z.strictObject({
    meta: Meta,
    report_period: Period,
    pages: z.array(
      z.strictObject({
        path: z.string(),
        label: z.string(),
        url: z.string(),
        reads: Count,
        /** Null = not counted. */
        visits: Count.nullable(),
        by_category: z.strictObject({ training: Count, ai_search: Count, user_fetch: Count, ai_other: Count, scraper: Count }),
      }),
    ),
    visited: z.array(z.strictObject({ path: z.string(), label: z.string(), url: z.string(), visits: Count })),
  }),
  rules: z.strictObject({
    enforcement: Enforcement,
    policy: AdminPolicySchema,
    policy_invalid: z.boolean(),
    presets: Presets,
    bots: z.array(
      z.strictObject({
        id: z.string(),
        name: z.string(),
        operator_name: z.string(),
        category: CategorySchema,
        robots_only: z.boolean(),
        rule: Rule,
      }),
    ),
    robots: z.strictObject({ mode: RobotsMode, block: z.string(), training_signal: z.boolean(), conflicts: z.array(RobotsConflict) }),
    llms: z.strictObject({ ...LLMS_STATUS, preview: z.string().nullable() }),
  }),
  settings: Settings,
  "settings-saved": z.strictObject({ settings: Settings, cache: CacheStatus }),
  onboarding: z.strictObject({
    completed_at: Time.nullable(),
    cache: CacheStatus,
    presets: Presets,
    enforcement: Enforcement,
    settings: Settings,
  }),
  suggestions: z.strictObject({ suggestions: z.array(Suggestion), enforcement: Enforcement }),
  email: z.strictObject(EMAIL_STATUS),
  "email-test": z.strictObject({ ...EMAIL_STATUS, ok: z.boolean() }),
  health: Health,
  check: z.strictObject({ outcome: z.string().min(1), health: Health }),
  /**
   * What the usage ping sends. While off, `payload` carries an example id that is not stored (`example`); `error`
   * "id_not_stored" means it is on but the site's number could not be saved (the id shown is an example too).
   */
  "usage-ping": z.strictObject({
    on: z.boolean(),
    payload: PingPayloadSchema.nullable(),
    example: z.boolean(),
    error: z.enum(["id_not_stored"]).nullable(),
    last: z.strictObject({ time: Time, ok: z.boolean(), error: z.string().nullable() }).nullable(),
    next: Time.nullable(),
  }),
} as const;

/**
 * Ids of the search engine bots the person was shown (`data.bots` of the 409 `crawlward_confirm_seo_block`) and confirmed.
 * If the change would start blocking any other one, the answer is that 409 again, with the new list.
 */
const confirm_seo_block = z.array(Slug).min(1).optional();

/** Request bodies by name; each is written to `dist/schemas/admin/request-<name>.schema.json`. */
export const ADMIN_REQUESTS = {
  "rules-save": z.strictObject({
    /** The starting point the form was filled from; the server works out `customized`. */
    preset: PresetNameSchema,
    categories: CategoryActions,
    overrides: z.record(Slug, RuleAction),
    block_spoofed: z.boolean(),
    enforce: z.boolean(),
    confirm_seo_block,
  }),
  preset: z.strictObject({ preset: PresetNameSchema, confirm_seo_block }),
  "bot-rule": z.strictObject({ action: RuleAction.nullable(), confirm_seo_block }),
  enforcement: z.strictObject({ on: z.boolean(), confirm_seo_block }),
  accept: z.strictObject({ block: z.array(Slug).min(1), confirm_seo_block }),
  "settings-patch": Settings.partial()
    .refine((s) => Object.keys(s).length > 0, "must change something")
    .meta({ minProperties: 1 }),
  onboarding: z.strictObject({ completed: z.boolean() }),
} as const;

export type AdminMeta = z.infer<typeof Meta>;
export type AdminEnforcement = z.infer<typeof Enforcement>;
export type AdminRule = z.infer<typeof Rule>;
export type AdminRatioRow = z.infer<typeof RatioRow>;
export type AdminSuggestion = z.infer<typeof Suggestion>;
export type AdminBotRow = z.infer<typeof BotRow>;
export type AdminCacheStatus = z.infer<typeof CacheStatus>;

type Responses = { [K in keyof typeof ADMIN_RESPONSES]: z.infer<(typeof ADMIN_RESPONSES)[K]> };
export type OverviewResponse = Responses["overview"];
export type OperatorsResponse = Responses["operators"];
export type BotsResponse = Responses["bots"];
export type BotResponse = Responses["bot"];
export type PagesResponse = Responses["pages"];
export type RulesResponse = Responses["rules"];
export type SettingsResponse = Responses["settings"];
export type SettingsSavedResponse = Responses["settings-saved"];
export type OnboardingResponse = Responses["onboarding"];
export type SuggestionsResponse = Responses["suggestions"];
export type EmailResponse = Responses["email"];
export type EmailTestResponse = Responses["email-test"];
export type HealthResponse = Responses["health"];
export type CheckResponse = Responses["check"];
export type UsagePingResponse = Responses["usage-ping"];

type Requests = { [K in keyof typeof ADMIN_REQUESTS]: z.infer<(typeof ADMIN_REQUESTS)[K]> };
export type RulesSaveRequest = Requests["rules-save"];
export type PresetRequest = Requests["preset"];
export type BotRuleRequest = Requests["bot-rule"];
export type EnforcementRequest = Requests["enforcement"];
export type AcceptRequest = Requests["accept"];
export type SettingsPatchRequest = Requests["settings-patch"];
export type OnboardingRequest = Requests["onboarding"];
