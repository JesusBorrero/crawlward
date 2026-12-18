import { createHash } from "node:crypto";
import { BotSchema, RegistrySchema, type Bot, type Operator, type Registry } from "@crawlward/shared";
import { resolveCollisions } from "./collisions.js";
import { NoFallbackError, SHRINK_THRESHOLD, decideSource, type SourceResult } from "./guard.js";
import { mergeRegistry } from "./merge.js";
import { dropUnsafeNames, isExcluded } from "./names.js";
import { botIdOf, loadOverlay } from "./overlay.js";
import { parsePlainCidr, parsePrefixesJson, parseUpstream, slugify, type UpstreamBot } from "./parse.js";
import { IP_SOURCES, UPSTREAM_URL, type IpSource } from "./sources.js";

export const MAX_BYTES = 512 * 1024;

export type FetchLike = (url: string) => Promise<{ ok: boolean; status: number; text(): Promise<string> }>;

export interface BuildOptions {
  fetch: FetchLike;
  now: Date;
  /** The currently published registry, used as last-known-good fallback. */
  previous?: Registry;
}

export interface BuildResult {
  registry: Registry;
  json: string;
  sha256: string;
  report: string;
}

const sha256Hex = (s: string) => createHash("sha256").update(s, "utf8").digest("hex");

/** `YYYY.MM.DD-<8 hex>`: UTC build date + hash of the content, so identical data keeps its hash suffix. */
export function computeVersion(content: object, now: Date): string {
  const d = now.toISOString().slice(0, 10).replaceAll("-", ".");
  return `${d}-${sha256Hex(JSON.stringify(content)).slice(0, 8)}`;
}

async function fetchText(fetch: FetchLike, url: string): Promise<string> {
  const res = await fetch(url);
  if (!res.ok) throw new Error(`HTTP ${res.status}`);
  return res.text();
}

async function fetchSource(fetch: FetchLike, source: IpSource): Promise<SourceResult> {
  try {
    const cidrs: string[] = [];
    let creationTime: string | null = null;
    for (const url of source.urls) {
      const text = await fetchText(fetch, url);
      let got: string[];
      if (source.format === "plain-cidr") got = parsePlainCidr(text);
      else {
        const parsed = parsePrefixesJson(text);
        got = parsed.cidrs;
        creationTime ??= parsed.creationTime;
      }
      // One empty URL of a multi-URL source (e.g. Cloudflare v6) fails the whole source.
      if (got.length === 0) throw new Error(`${url} returned no ranges`);
      cidrs.push(...got);
    }
    return { ok: true, cidrs, creationTime };
  } catch (e) {
    return { ok: false, error: e instanceof Error ? e.message : String(e) };
  }
}

/**
 * Each bot gets its ranges from one source only. The published registry does not record which source a range came
 * from, so a failed source's fallback (the bot's previously published ranges) would otherwise also bring back ranges
 * another source has since dropped.
 */
export function assertOneSourcePerBot(sources: IpSource[]): void {
  const owner = new Map<string, string>();
  for (const source of sources) {
    if ("proxy" in source.target) continue;
    for (const bot of source.target.bots) {
      const first = owner.get(bot);
      if (first !== undefined) throw new Error(`bot ${bot} gets IP ranges from two sources: ${first} and ${source.id}`);
      owner.set(bot, source.id);
    }
  }
}

const TokenSchema = BotSchema.shape.ua_tokens.element;

/** An upstream name we can publish: a valid robots.txt/User-Agent token that gives a non-empty id. */
function usableName(key: string): boolean {
  return TokenSchema.safeParse(key).success && slugify(key) !== "";
}

function previousRanges(source: IpSource, previous: Registry | undefined): string[] | undefined {
  if (!previous) return undefined;
  if ("proxy" in source.target) return previous.trusted_proxies.cloudflare;
  const ids = new Set(source.target.bots);
  return [...new Set(previous.bots.filter((b) => ids.has(b.id)).flatMap((b) => b.ip_ranges))].sort();
}

interface ReportLists {
  warnings: string[];
  uncurated: string[];
  generic: string[];
  collisions: string[];
  overlaps: string[];
  dropped: string[];
}

function report({ warnings, uncurated, generic, collisions, overlaps, dropped }: ReportLists, registry: Registry, staleCount: number): string {
  const list = (xs: string[]) => (xs.length ? xs.map((x) => `- ${x}`).join("\n") : "- none");
  return [
    `# Registry build ${registry.version}`,
    "",
    `Generated at ${registry.generated_at}.`,
    "",
    "## Warnings",
    list(warnings),
    "",
    "## Uncurated bots",
    "Shipped with categories from upstream labels; review and add to data/bots.json.",
    list(uncurated),
    "",
    "## Robots-only (generic name)",
    "Too generic to match in User-Agents safely; written to robots.txt only. Curate the ones that matter.",
    list(generic),
    "",
    "## Token collisions",
    "Uncurated tokens that match a curated bot or an ordinary client; written to robots.txt only.",
    list(collisions),
    "",
    "## Overlapping tokens",
    "One token occurs inside another; the plugin must prefer the longest match.",
    list(overlaps),
    "",
    "## Left out (unsafe robots.txt name)",
    "Occurs inside another crawler's name, which would be blocked too. Add it to data/exclusions.json.",
    list(dropped),
    "",
    "## Counts",
    `- operators: ${registry.operators.length}`,
    `- bots: ${registry.bots.length}`,
    `- bots with IP ranges: ${registry.bots.filter((b) => b.ip_ranges.length > 0).length}`,
    `- IP ranges: ${registry.bots.reduce((n, b) => n + b.ip_ranges.length, 0)}`,
    `- Cloudflare ranges: ${registry.trusted_proxies.cloudflare.length}`,
    `- stale sources: ${staleCount}`,
    "",
  ].join("\n");
}

export async function buildRegistry({ fetch, now, previous }: BuildOptions): Promise<BuildResult> {
  assertOneSourcePerBot(IP_SOURCES);
  const overlay = loadOverlay();
  const warnings: string[] = [];

  let upstream: UpstreamBot[] = [];
  let fallbackBots: Bot[] = [];
  let fallbackOperators: Operator[] = [];
  const curatedIds = new Set(overlay.bots.map(botIdOf));
  try {
    const parsed = parseUpstream(await fetchText(fetch, UPSTREAM_URL)).filter((u) => {
      if (usableName(u.key)) return true;
      warnings.push(`community list: skipped upstream entry ${JSON.stringify(u.key)} (not a usable name)`);
      return false;
    });
    const fresh = new Set(parsed.map((u) => slugify(u.key)).filter((id) => !curatedIds.has(id))).size;
    const before = previous ? previous.bots.filter((b) => !curatedIds.has(b.id)).length : 0;
    if (fresh === 0) throw new Error("returned no uncurated bots");
    if (before > 0 && fresh < before * (1 - SHRINK_THRESHOLD)) throw new Error(`shrank from ${before} to ${fresh} uncurated bots`);
    upstream = parsed.filter((u) => !isExcluded(u.key, overlay.exclusions));
  } catch (e) {
    const msg = e instanceof Error ? e.message : String(e);
    if (!previous) throw new NoFallbackError(`community list: ${msg}, and there is no previously published data`);
    fallbackBots = previous.bots.filter(
      (b) => !curatedIds.has(b.id) && !b.robots_tokens.some((t) => isExcluded(t, overlay.exclusions)),
    );
    const used = new Set(fallbackBots.map((b) => b.operator));
    fallbackOperators = previous.operators.filter((o) => used.has(o.id));
    warnings.push(`community list: ${msg}; kept ${fallbackBots.length} previously published uncurated bots`);
  }

  const ranges = new Map<string, string[]>();
  let cloudflare: string[] = [];
  for (const source of IP_SOURCES) {
    const decision = decideSource(source.id, await fetchSource(fetch, source), previousRanges(source, previous), now);
    warnings.push(...decision.warnings);
    if ("proxy" in source.target) cloudflare = [...new Set(decision.cidrs)].sort();
    else for (const id of source.target.bots) ranges.set(id, [...(ranges.get(id) ?? []), ...decision.cidrs]);
  }

  const merged = mergeRegistry({ upstream, overlay, ranges });
  if (upstream.length === 0 && previous) {
    // Without the community list, curated bots that take respects_robots from it keep the published value.
    const before = new Map(previous.bots.map((b) => [b.id, b.respects_robots]));
    for (const bot of merged.bots) {
      if (bot.respects_robots === null && curatedIds.has(bot.id)) bot.respects_robots = before.get(bot.id) ?? null;
    }
  }
  const operatorIds = new Set(merged.operators.map((o) => o.id));
  const resolved = resolveCollisions(
    [...merged.bots, ...fallbackBots].sort((a, b) => (a.id < b.id ? -1 : 1)),
    curatedIds,
    overlay.knownUserAgents,
  );
  const { bots, dropped } = dropUnsafeNames(resolved.bots, curatedIds, overlay.otherCrawlers);
  const wanted = new Set([...overlay.operators.map((o) => o.id), ...bots.map((b) => b.operator)]);
  const operators = [...merged.operators, ...fallbackOperators.filter((o) => !operatorIds.has(o.id))]
    .filter((o) => wanted.has(o.id))
    .sort((a, b) => (a.id < b.id ? -1 : 1));
  const published = new Set(bots.flatMap((b) => b.robots_tokens));
  const uncurated = upstream.length ? merged.uncurated.filter((k) => published.has(k)) : bots.filter((b) => !curatedIds.has(b.id)).map((b) => b.name).sort();
  const generic = upstream.length ? merged.robotsOnlyGeneric.filter((k) => published.has(k)) : [];

  const content = { operators, bots, trusted_proxies: { cloudflare } };
  const registry = RegistrySchema.parse({
    schema_version: 1,
    version: computeVersion(content, now),
    generated_at: now.toISOString(),
    ...content,
  });
  const json = JSON.stringify(registry, null, 2) + "\n";
  const bytes = Buffer.byteLength(json, "utf8");
  if (bytes > MAX_BYTES) throw new Error(`registry.json is ${bytes} bytes, above the ${MAX_BYTES}-byte limit`);

  const staleCount = warnings.filter((w) => w.includes(": stale")).length;
  return { registry, json, sha256: sha256Hex(json), report: report(
      { warnings, uncurated, generic, collisions: resolved.collisions, overlaps: resolved.overlaps, dropped },
      registry,
      staleCount,
    ) };
}
