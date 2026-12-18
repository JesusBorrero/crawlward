import type { AdminWarning, HealthResponse } from "@crawlward/shared";
import { __, sprintf } from "@wordpress/i18n";
import type { Tab } from "../route-types.js";
import { COUNTING_RESULT, hostName, llmsReason } from "../words.js";

/** A button: to a tab, or something Health can do itself. */
export type Fix = { label: string; to: Tab } | { label: string; run: "cache_switch" | "registry" | "cache_config" };
export interface WarningText {
  title: string;
  text: string;
  fix: Fix | null;
}
interface Plugin {
  id: string;
  name: string;
  error?: string | null;
}

const checkNow = (run: "registry" | "cache_config"): Fix => ({ label: __("Check now", "crawlward"), run });
const names = (plugins: Plugin[]): string => plugins.map((plugin) => plugin.name).join(", ");

/** What to do about cached bot visits, depending on what keeps the copies. Also used by setup. */
export function cachedAdvice(plugins: Plugin[], hosts: string[]): { text: string; fix: Fix | null } {
  if (plugins.length > 0) {
    return {
      /* translators: %s: name of a cache plugin */
      text: sprintf(__("%s can let AI bots through to us. Readers and search engines keep the fast pages.", "crawlward"), names(plugins)),
      /* translators: %s: name of a cache plugin */
      fix: { label: sprintf(__("Fix %s", "crawlward"), names(plugins)), run: "cache_switch" },
    };
  }
  if (hosts.length > 0) {
    const text = hosts.map((host) =>
      host === "cloudflare"
        ? __("Cloudflare keeps copies of your pages. Add a cache rule there that skips the cache for AI bots.", "crawlward")
        : /* translators: %s: name of a hosting company */
          sprintf(__("Your host, %s, keeps copies of your pages. Ask its support to exclude AI bots from the page cache.", "crawlward"), hostName(host)),
    );
    return { text: text.join(" "), fix: null };
  }
  return { text: __("The numbers are lower than reality.", "crawlward"), fix: { label: __("See Health", "crawlward"), to: "health" } };
}

/** On Health itself "See Health" leads nowhere. */
export const isSeeHealth = (fix: Fix): boolean => fix.label === __("See Health", "crawlward");

/** The raw message of a library or server: for whoever has to repair it. */
export const reason = (error: unknown): string =>
  typeof error === "string" && error !== ""
    ? /* translators: %s: technical error message */
      sprintf(__("Technical reason: %s", "crawlward"), error)
    : "";
const list = <T>(value: unknown): T[] => (Array.isArray(value) ? (value as T[]) : []);
const string = (value: unknown): string => (typeof value === "string" ? value : "");
const sentences = (...parts: string[]): string => parts.filter(Boolean).join(" ");

const WARNING: Record<AdminWarning["code"], (data: Record<string, unknown>) => WarningText> = {
  cache_cached: (data) => {
    const { text, fix } = cachedAdvice(list<Plugin>(data.plugins), list<string>(data.hosts));
    return {
      title: __("Some bot visits are hidden from us", "crawlward"),
      text: sentences(__("Cached pages are answered before we see the bot.", "crawlward"), text),
      fix,
    };
  },
  cache_error: () => ({
    title: __("We could not test whether we see every visit", "crawlward"),
    text: __("Your host does not let the site visit itself. The numbers may still be right.", "crawlward"),
    fix: null,
  }),
  cache_plugin: (data) => {
    const plugins = list<Plugin>(data.plugins);
    const waiting = list<Plugin>(data.pending);
    if (plugins.length === 0 && waiting.length > 0) {
      return {
        /* translators: %s: name of a cache plugin */
        title: sprintf(__("%s needs one more step", "crawlward"), names(waiting)),
        text: __("Open any page of your site's admin as an administrator to finish setting it up.", "crawlward"),
        fix: null,
      };
    }
    return {
      /* translators: %s: name of a cache plugin */
      title: sprintf(__("%s could not be configured", "crawlward"), names(plugins) || __("Your cache plugin", "crawlward")),
      text: sentences(__("Some bot visits may stay hidden.", "crawlward"), ...plugins.map((plugin) => reason(plugin.error))),
      fix: checkNow("cache_config"),
    };
  },
  counting_broken: (data) => ({
    title: __("Visitors from AI companies are not being counted", "crawlward"),
    text:
      data.result === "no_script" || data.result === "endpoint_blocked"
        ? COUNTING_RESULT[data.result]()
        : __("Our last test of the counting failed.", "crawlward"),
    fix: { label: __("See Health", "crawlward"), to: "health" },
  }),
  counting_unconfirmed: () => ({
    title: __("We can't confirm that visitors are counted", "crawlward"),
    text: __("A 0 may be wrong until the first visitor arrives.", "crawlward"),
    fix: null,
  }),
  proxy: (data) => {
    const header = string(data.suggested_header);
    return {
      title: __("Many visits come through a proxy we don't know", "crawlward"),
      text: sentences(
        __("So we can't confirm genuine bots.", "crawlward"),
        header &&
          /* translators: %s: name of an HTTP header */
          sprintf(__("Your host seems to pass the real address in %s.", "crawlward"), header),
      ),
      fix: { label: __("Choose where addresses come from", "crawlward"), to: "health" },
    };
  },
  only_fakes: () => ({
    title: __("Every checked bot looks fake", "crawlward"),
    text: __("Most likely your site sees a proxy's address, not the bot's.", "crawlward"),
    fix: { label: __("Check visitor addresses", "crawlward"), to: "health" },
  }),
  policy_invalid: () => ({
    title: __("Your rules are damaged, so nothing is blocked", "crawlward"),
    text: __("Choose a starting point and save it again.", "crawlward"),
    fix: { label: __("Open Rules", "crawlward"), to: "rules" },
  }),
  robots_file: () => ({
    title: __("A robots.txt file on your server replaces ours", "crawlward"),
    text: __("Blocked bots are still turned away when they visit. To tell them beforehand, add our lines to that file.", "crawlward"),
    fix: { label: __("Copy the lines", "crawlward"), to: "rules" },
  }),
  robots_not_root: () => ({
    title: __("robots.txt only works at the root of your domain", "crawlward"),
    text: __("Blocked bots are still turned away when they visit. To tell them beforehand, add our lines to the robots.txt there.", "crawlward"),
    fix: { label: __("Copy the lines", "crawlward"), to: "rules" },
  }),
  llms: (data) => ({
    title: __("llms.txt is on, but ours is not the one served", "crawlward"),
    text:
      llmsReason({ mode: "virtual", check: null, ...data, conflicts: list(data.conflicts) } as HealthResponse["llms"]) ??
      __("See the Rules tab for the reason.", "crawlward"),
    fix: { label: __("Open Rules", "crawlward"), to: "rules" },
  }),
  registry_install: (data) => ({
    title: __("The bot list could not be installed", "crawlward"),
    text: sentences(__("An older list is used.", "crawlward"), reason(data.error)),
    fix: checkNow("registry"),
  }),
  registry_missing: () => ({
    title: __("There is no usable bot list, so no bot is recognised", "crawlward"),
    text: __("Reload this page; that usually repairs it.", "crawlward"),
    fix: null,
  }),
  registry_stale: (data) => ({
    title: __("The bot list has not been updated for a while", "crawlward"),
    text: sentences(__("New bots are missed.", "crawlward"), reason(data.error)),
    fix: checkNow("registry"),
  }),
  registry_signature: () => ({
    title: __("The latest bot list failed its signature check", "crawlward"),
    text: __("Crawlward kept the list it had. This can mean the download was tampered with. We try again by ourselves.", "crawlward"),
    fix: null,
  }),
  database: () => ({
    title: __("Visit data could not be read", "crawlward"),
    text: __("Deactivate and activate Crawlward; your data is kept. If it stays, ask your host.", "crawlward"),
    fix: null,
  }),
  cron: () => ({
    title: __("Scheduled tasks are not running", "crawlward"),
    text: __("Totals are only updated when you open this page. Ask your host about WP-Cron.", "crawlward"),
    fix: null,
  }),
};

/** Where Health explains a problem; used for fixes that lead to Health when we are already there. */
export const SECTION: Partial<Record<AdminWarning["code"], string>> = {
  cache_cached: "cw-visits",
  counting_broken: "cw-counting",
  proxy: "cw-addresses",
  only_fakes: "cw-addresses",
};

export const warningText = ({ code, data }: AdminWarning): WarningText => WARNING[code](data);

const FIRST: AdminWarning["code"][] = ["database", "registry_missing", "policy_invalid", "cache_cached", "counting_broken", "only_fakes", "proxy"];
const HEALTH_ONLY: AdminWarning["code"][] = ["counting_unconfirmed", "cache_error", "llms"];

/** The one warning the Overview shows, and how many others are worth a look on Health. */
export function overviewWarnings(warnings: AdminWarning[]): { first: AdminWarning | null; more: number } {
  const shown = warnings.filter(({ code }) => !HEALTH_ONLY.includes(code));
  const rank = ({ code }: AdminWarning) => (FIRST.includes(code) ? FIRST.indexOf(code) : FIRST.length);
  shown.sort((a, b) => rank(a) - rank(b));
  return { first: shown[0] ?? null, more: Math.max(0, shown.length - 1) };
}
