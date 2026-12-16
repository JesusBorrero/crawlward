/** Numbers in the person's language; days as the server names them; times in the site's time zone. */
import { dateI18n, getSettings } from "@wordpress/date";
import { __, _n, sprintf } from "@wordpress/i18n";
import { boot } from "./boot.js";

/** WordPress has language codes browsers refuse, e.g. `pt-PT-ao90`: drop parts until one is understood. */
function locale(): string | undefined {
  for (let parts = boot().locale.split("-"); parts.length > 0; parts = parts.slice(0, -1)) {
    try {
      return Intl.getCanonicalLocales(parts.join("-"))[0];
    } catch {
      // Not a code browsers know.
    }
  }
  return undefined;
}

export const formatNumber = (n: number, digits = 0): string => new Intl.NumberFormat(locale(), { maximumFractionDigits: digits }).format(n);

export function formatRatio(ratio: number): string {
  if (ratio < 0.1) {
    /* translators: %s: the number 0.1 */
    return sprintf(__("less than %s", "crawlward"), formatNumber(0.1, 1));
  }
  return formatNumber(ratio, ratio < 10 ? 1 : 0);
}

/** A server day (YYYY-MM-DD) has no time zone: it is written as it is, wherever the browser is. */
export const formatDay = (day: string): string => new Intl.DateTimeFormat(locale(), { day: "numeric", month: "short", timeZone: "UTC" }).format(new Date(`${day}T00:00:00Z`));

export const formatTime = (unix: number): string => dateI18n(getSettings().formats.datetime, new Date(unix * 1000), undefined);

export const unixNow = (): number => Math.floor(Date.now() / 1000);

export function ago(unix: number, now = unixNow()): string {
  const minutes = Math.floor((now - unix) / 60);
  if (minutes < 1) return __("just now", "crawlward");
  if (minutes < 60) {
    /* translators: %s: number of minutes */
    return sprintf(_n("%s minute ago", "%s minutes ago", minutes, "crawlward"), formatNumber(minutes));
  }
  const hours = Math.floor(minutes / 60);
  if (hours < 24) {
    /* translators: %s: number of hours */
    return sprintf(_n("%s hour ago", "%s hours ago", hours, "crawlward"), formatNumber(hours));
  }
  const days = Math.floor(hours / 24);
  /* translators: %s: number of days */
  return sprintf(_n("%s day ago", "%s days ago", days, "crawlward"), formatNumber(days));
}

/** Number of days from `from` to `to`, both included. */
export const daysIn = ({ from, to }: { from: string; to: string }): number => Math.round((Date.parse(to) - Date.parse(from)) / 86_400_000) + 1;

/** "in the last 30 days", or since when if the numbers cover less than was asked for. */
export function periodText(period: { from: string; to: string }, asked: number): string {
  if (daysIn(period) >= asked) {
    /* translators: %s: number of days, 7 or 30 */
    return sprintf(__("in the last %s days", "crawlward"), formatNumber(asked));
  }
  return sinceText(period.from);
}

export function sinceText(day: string): string {
  /* translators: %s: a date such as "Dec 3" */
  return sprintf(__("since %s", "crawlward"), formatDay(day));
}

/** "GPTBot, ClaudeBot and Bytespider", in the person's language. */
export const formatList = (names: string[]): string => new Intl.ListFormat(locale(), { type: "conjunction" }).format(names);
