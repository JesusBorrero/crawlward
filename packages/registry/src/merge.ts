import type { Bot, Category, Operator } from "@crawlward/shared";
import { botIdOf, type Overlay } from "./overlay.js";
import { parseOperatorText, slugify, type UpstreamBot } from "./parse.js";

const LABELS: Record<string, Category> = {
  "AI Search Crawlers": "ai_search",
  "AI Assistants": "user_fetch",
  "AI Agents": "user_fetch",
  "AI Coding Agents": "user_fetch",
  "AI Data Scrapers": "training",
  "AI Data Providers": "scraper",
};

/** Exact upstream `function` labels map to a category; anything else is `ai_other`. */
export function mapUpstreamLabel(label: string): Category {
  return LABELS[label.trim()] ?? "ai_other";
}

/**
 * Whether an uncurated name is distinctive enough to match in User-Agents (owner decision 2026-12-11):
 * at least 5 characters, and either a separator/digit, internal capitals (CamelCase), or a
 * bot/crawler/spider/agent/fetcher suffix after a prefix of 3+ letters. Plain words ("Spider",
 * "Code", "Operator") and acronyms ("LCC") are not.
 */
export function isDistinctiveToken(token: string): boolean {
  if (token.length < 5) return false;
  if (/[^A-Za-z]/.test(token)) return true;
  if (/[a-z][A-Z]/.test(token)) return true;
  return /^[A-Za-z]{3,}(bot|crawler|spider|agent|fetcher)$/i.test(token);
}

const escapeRegex = (s: string) => s.replace(/[.*+?^${}()|[\]\\]/g, "\\$&");

/**
 * The plugin's User-Agent rule (T04 must match it): `token` occurs case-insensitively in `ua`
 * with no letter or digit directly before or after it.
 */
export function matchesToken(token: string, ua: string): boolean {
  return new RegExp(`(?<![A-Za-z0-9])${escapeRegex(token)}(?![A-Za-z0-9])`, "i").test(ua);
}

const sortedUnique = (xs: string[]) => [...new Set(xs)].sort();
const byId = <T extends { id: string }>(a: T, b: T) => (a.id < b.id ? -1 : a.id > b.id ? 1 : 0);

export interface MergeInput {
  upstream: UpstreamBot[];
  overlay: Overlay;
  /** Bot id → CIDRs from vendor sources. */
  ranges: Map<string, string[]>;
}

export function mergeRegistry({ upstream, overlay, ranges }: MergeInput): {
  operators: Operator[];
  bots: Bot[];
  uncurated: string[];
  /** Uncurated names kept in robots.txt only because they are too generic to match safely. */
  robotsOnlyGeneric: string[];
} {
  const operators = new Map(overlay.operators.map((o) => [o.id, o]));
  const operatorByName = new Map<string, string>(overlay.operators.map((o) => [o.name.toLowerCase(), o.id]));
  for (const [alias, id] of Object.entries(overlay.aliases ?? {})) operatorByName.set(alias, id);
  const upstreamById = new Map<string, UpstreamBot[]>();
  for (const u of upstream) {
    const id = slugify(u.key);
    upstreamById.set(id, [...(upstreamById.get(id) ?? []), u]);
  }

  const bots = new Map<string, Bot>();
  for (const o of overlay.bots) {
    const id = botIdOf(o);
    const ups = upstreamById.get(id) ?? [];
    bots.set(id, {
      id,
      name: o.name ?? o.key,
      operator: o.operator,
      category: o.category,
      robots_tokens: o.robots_tokens ?? [o.key],
      ua_tokens: o.ua_tokens ?? [o.key],
      ip_ranges: [],
      respects_robots: o.respects_robots ?? ups.find((u) => u.respects !== null)?.respects ?? null,
      ...(o.docs_url ? { docs_url: o.docs_url } : {}),
    });
    upstreamById.delete(id);
  }

  const uncurated: string[] = [];
  const robotsOnlyGeneric: string[] = [];
  for (const [id, ups] of upstreamById) {
    const first = ups[0]!;
    const parsed = parseOperatorText(first.operatorText);
    const op = { ...parsed, id: operatorByName.get(parsed.name.toLowerCase()) ?? parsed.id };
    if (!operators.has(op.id)) operators.set(op.id, { id: op.id, name: op.name, referral_domains: [], utm_sources: [] });
    const keys = sortedUnique(ups.map((u) => u.key));
    bots.set(id, {
      id,
      name: first.key,
      operator: op.id,
      category: mapUpstreamLabel(first.label),
      robots_tokens: keys,
      ua_tokens: keys.filter(isDistinctiveToken),
      ip_ranges: [],
      respects_robots: ups.find((u) => u.respects !== null)?.respects ?? null,
    });
    uncurated.push(...keys);
    robotsOnlyGeneric.push(...keys.filter((k) => !isDistinctiveToken(k)));
  }

  for (const [id, cidrs] of ranges) {
    const bot = bots.get(id);
    if (bot) bot.ip_ranges = sortedUnique([...bot.ip_ranges, ...cidrs]);
  }

  return {
    operators: [...operators.values()].sort(byId),
    bots: [...bots.values()].sort(byId),
    uncurated: uncurated.sort(),
    robotsOnlyGeneric: robotsOnlyGeneric.sort(),
  };
}
