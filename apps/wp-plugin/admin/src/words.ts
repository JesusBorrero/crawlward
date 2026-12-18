/** The words for every code the server sends. Each list is typed by its codes: a new code without words fails the type check. */
import type { AdminEnforcement, Category, HealthResponse, OperatorsResponse, OverviewResponse, PresetName } from "@crawlward/shared";
import { __, sprintf } from "@wordpress/i18n";
import type { ApiError, CheckName } from "./api.js";

type Words<Code extends string> = Record<Code, () => string>;

const PURPOSE: Words<Category> = {
  training: () => __("AI training", "crawlward"),
  ai_search: () => __("AI search", "crawlward"),
  user_fetch: () => __("Fetched for a person", "crawlward"),
  ai_other: () => __("Other AI bots", "crawlward"),
  scraper: () => __("Scrapers", "crawlward"),
  seo_search: () => __("Search engines", "crawlward"),
};
const PURPOSE_TEXT: Words<Category> = {
  training: () => __("Collects pages to train AI models. It rarely sends anyone back.", "crawlward"),
  ai_search: () => __("Builds the index AI answers are taken from, so it can cite and link to you.", "crawlward"),
  user_fetch: () => __("Opens a page because somebody asked an AI assistant about it.", "crawlward"),
  ai_other: () => __("Works for an AI company, but its exact purpose is not known.", "crawlward"),
  scraper: () => __("Collects pages in bulk to sell or reuse the content.", "crawlward"),
  seo_search: () => __("Puts your pages in search results, such as Google and Bing. Blocking it can remove your site from them.", "crawlward"),
};
export const purposeName = (category: Category): string => PURPOSE[category]();
export const purposeText = (category: Category): string => PURPOSE_TEXT[category]();
/** In the order the screens show them: search engines last, they are not AI. */
export const PURPOSES: Category[] = ["training", "ai_search", "user_fetch", "scraper", "ai_other", "seo_search"];

const PRESET: Record<PresetName, [name: () => string, text: () => string]> = {
  open: [() => __("Open", "crawlward"), () => __("Every bot may read your site.", "crawlward")],
  balanced: [() => __("Balanced", "crawlward"), () => __("Blocks AI training and scrapers. AI search and assistants may still read you, so they can cite you. Only Google's Gemini app may stop, because Google uses one name for both.", "crawlward")],
  strict: [() => __("Strict", "crawlward"), () => __("Blocks every AI bot and scraper. AI answers may stop citing you. Search engines stay allowed.", "crawlward")],
};
export const presetName = (preset: PresetName): string => PRESET[preset][0]();
export const presetText = (preset: PresetName): string => PRESET[preset][1]();

type Policy = OperatorsResponse["operators"][number]["policy"];
const ACCESS: Words<Policy> = {
  allowed: () => __("Allowed", "crawlward"),
  mixed: () => __("Partly blocked", "crawlward"),
  blocked: () => __("Blocked", "crawlward"),
};
export const accessText = (policy: Policy, on: AdminEnforcement["on"]): string => (on ? ACCESS[policy]() : __("Not blocking", "crawlward"));

const HOST: Record<string, string> = { cloudflare: "Cloudflare", cloudways: "Cloudways", kinsta: "Kinsta", siteground: "SiteGround", wp_engine: "WP Engine" };
export const hostName = (id: string): string => HOST[id] ?? id;

export const CHECK_RESULT: Words<OverviewResponse["coverage"]["result"]> = {
  ok: () => __("Bot visits reach us.", "crawlward"),
  cached: () => __("Some bot visits are hidden from us.", "crawlward"),
  error: () => __("We could not test whether bot visits reach us: your host does not let the site visit itself.", "crawlward"),
  unknown: () => __("We have not tested yet whether bot visits reach us.", "crawlward"),
};

type Counting = NonNullable<HealthResponse["referrals"]>;
export const COUNTING_RESULT: Words<Counting["result"]> = {
  ok: () => __("The counting works.", "crawlward"),
  no_script: () => __("Your theme does not load our counting script.", "crawlward"),
  endpoint_blocked: () => __("Something on your site, often a security plugin, closes the address our script reports to.", "crawlward"),
  error: () => __("We could not test this: your host does not let the site visit itself.", "crawlward"),
  unknown: () => __("Not tested yet.", "crawlward"),
};

type Llms = HealthResponse["llms"];
const LLMS_MODE: Words<Llms["mode"]> = {
  virtual: () => "",
  discouraged: () => __("Your site asks search engines not to index it, so llms.txt is not offered either.", "crawlward"),
  physical: () => __("A real llms.txt file on your server is served instead of ours.", "crawlward"),
  not_root: () => __("WordPress is not at the root of your domain, where llms.txt has to be.", "crawlward"),
  plain_permalinks: () => __("Your site uses plain permalinks or permalinks that start with /index.php/, so WordPress cannot answer at /llms.txt.", "crawlward"),
};
const LLMS_PLUGIN: Record<Llms["conflicts"][number], string> = { yoast: "Yoast SEO", rank_math: "Rank Math", aioseo: "All in One SEO", website_llms_txt: "Website LLMs.txt" };
export const LLMS_CHECK: Words<NonNullable<Llms["check"]>["result"]> = {
  ours: () => __("Your llms.txt is online.", "crawlward"),
  other: () => __("Something else answers at /llms.txt, not Crawlward.", "crawlward"),
  missing: () => __("Nothing answers at /llms.txt yet.", "crawlward"),
  error: () => __("We could not test this: your host does not let the site visit itself.", "crawlward"),
};

/** Why llms.txt is on but ours is not the one served, or null. */
export function llmsReason({ mode, conflicts, check }: Pick<Llms, "mode" | "conflicts" | "check">): string | null {
  if (mode !== "virtual") return LLMS_MODE[mode]();
  if (conflicts.length > 0) {
    /* translators: %s: one or more plugin names */
    return sprintf(__("%s already makes an llms.txt, so ours stays out of the way.", "crawlward"), conflicts.map((id) => LLMS_PLUGIN[id]).join(", "));
  }
  return check && (check.result === "other" || check.result === "missing") ? LLMS_CHECK[check.result]() : null;
}

/** What helps after an error: loading the page again, the Health tab, the Rules tab, or the same request again. */
export type Next = "reload" | "health" | "rules" | "retry";

const wrong = () => __("Something went wrong.", "crawlward");
const ended = (): string => __("Your session has ended.", "crawlward");
const ERROR: Record<string, [() => string, Next]> = {
  crawlward_saved: [() => __("Your change is saved.", "crawlward"), "reload"],
  crawlward_not_saved: [() => __("WordPress did not keep the change.", "crawlward"), "retry"],
  crawlward_database: [() => __("Visit data could not be read.", "crawlward"), "health"],
  crawlward_invalid_policy: [() => __("Your saved rules are damaged, so nothing is blocked. Choose a starting point on the Rules tab.", "crawlward"), "rules"],
  crawlward_suggestion_changed: [() => __("This suggestion changed. Please check it again.", "crawlward"), "retry"],
  crawlward_no_suggestion: [() => __("This suggestion no longer applies.", "crawlward"), "retry"],
  crawlward_not_blocking: [() => __("Nothing is blocked right now, so there is nothing to allow.", "crawlward"), "retry"],
  crawlward_unknown_bot: [() => __("We don't know this bot.", "crawlward"), "retry"],
  crawlward_internal: [wrong, "retry"],
  crawlward_invalid_input: [wrong, "retry"],
  rest_cookie_invalid_nonce: [ended, "reload"],
  network: [() => __("Your site did not answer. Please check your connection.", "crawlward"), "retry"],
};

export function errorText(error: ApiError): { text: string; next: Next } {
  const known = ERROR[error.code] ?? (error.status === 401 ? ERROR.rest_cookie_invalid_nonce : undefined);
  return known ? { text: known[0](), next: known[1] } : { text: error.message || wrong(), next: "retry" };
}

/** What a check found, for the short message after it. */
export function checkText(check: CheckName, outcome: string): string {
  switch (outcome) {
    case "disabled":
      return check === "llms" ? __("Nothing to test: llms.txt is switched off.", "crawlward") : check === "cache_config" ? __("Nothing to do: the switch is off.", "crawlward") : __("Nothing to check: this is switched off in Settings.", "crawlward");
    case "busy":
      return __("Another check is still running. Please try again in a minute.", "crawlward");
    case "unsigned_build":
      return __("This build cannot download bot list updates. The list that came with the plugin is used.", "crawlward");
    case "registry_missing":
      return __("We cannot test this yet: the list of AI bots is missing.", "crawlward");
    case "failed":
      return __("That did not work. See below for the reason.", "crawlward");
  }
  if (check === "cache") return (CHECK_RESULT as Record<string, () => string>)[outcome]?.() ?? __("Checked.", "crawlward");
  if (check === "referrals") return (COUNTING_RESULT as Record<string, () => string>)[outcome]?.() ?? __("Checked.", "crawlward");
  return __("Checked.", "crawlward");
}

export const PLUGINS_WE_SET_UP = (): string =>
  __("If you use WP Rocket, LiteSpeed Cache, W3 Total Cache, WP Super Cache or WP Fastest Cache, we can set it up for you.", "crawlward");

/** In a network of sites. */
export const EXCLUDE_YOURSELF = (): string => __("In a network of sites we can't configure cache plugins. Exclude AI bots in the plugin's own settings.", "crawlward");

/** The switches of the Settings tab, some of them also in setup. */
export const SWITCHES: { id: "email_enabled" | "referral_tracking" | "registry_sync" | "usage_ping"; label: () => string; help: () => string }[] = [
  {
    id: "email_enabled",
    label: () => __("Weekly email", "crawlward"),
    help: () => __("A short summary, sent to your site's admin address.", "crawlward"),
  },
  {
    id: "referral_tracking",
    label: () => __("Count visitors from AI companies", "crawlward"),
    help: () => __("Anonymous, without cookies. Switching it off and on again starts the comparison from that day.", "crawlward"),
  },
  {
    id: "registry_sync",
    label: () => __("Keep the bot list up to date", "crawlward"),
    help: () => __("Downloads new versions from registry.crawlward.com, so that new bots are recognised. Nothing about your site is sent.", "crawlward"),
  },
  {
    id: "usage_ping",
    label: () => __("Send anonymous usage numbers", "crawlward"),
    help: () =>
      __(
        "Helps us improve Crawlward. Once a week: the versions of WordPress, PHP, Crawlward and the bot list, the starting point of your rules, whether you changed it and whether blocking is on, whether bot visits reach us, roughly how many bots came, and a random number for this site. Never your site's address, pages, visitors or email.",
        "crawlward",
      ),
  },
];
