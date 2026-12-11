import { createHash } from "node:crypto";
import { RegistrySchema, type Bot, type Operator, type Registry } from "@crawlward/shared";
import { NoFallbackError, decideSource, type SourceResult } from "./guard.js";
import { mergeRegistry } from "./merge.js";
import { botIdOf, loadOverlay } from "./overlay.js";
import { parsePlainCidr, parsePrefixesJson, parseUpstream, type UpstreamBot } from "./parse.js";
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
      if (source.format === "plain-cidr") cidrs.push(...parsePlainCidr(text));
      else {
        const parsed = parsePrefixesJson(text);
        cidrs.push(...parsed.cidrs);
        creationTime ??= parsed.creationTime;
      }
    }
    return { ok: true, cidrs, creationTime };
  } catch (e) {
    return { ok: false, error: e instanceof Error ? e.message : String(e) };
  }
}

function previousRanges(source: IpSource, previous: Registry | undefined): string[] | undefined {
  if (!previous) return undefined;
  if ("proxy" in source.target) return previous.trusted_proxies.cloudflare;
  const ids = new Set(source.target.bots);
  return [...new Set(previous.bots.filter((b) => ids.has(b.id)).flatMap((b) => b.ip_ranges))].sort();
}

function report(warnings: string[], uncurated: string[], generic: string[], registry: Registry, staleCount: number): string {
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
  const overlay = loadOverlay();
  const warnings: string[] = [];

  let upstream: UpstreamBot[] = [];
  let fallbackBots: Bot[] = [];
  let fallbackOperators: Operator[] = [];
  try {
    upstream = parseUpstream(await fetchText(fetch, UPSTREAM_URL));
  } catch (e) {
    const msg = e instanceof Error ? e.message : String(e);
    if (!previous) throw new NoFallbackError(`community list: ${msg}, and there is no previously published data`);
    const curated = new Set(overlay.bots.map(botIdOf));
    fallbackBots = previous.bots.filter((b) => !curated.has(b.id));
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
  const operatorIds = new Set(merged.operators.map((o) => o.id));
  const operators = [...merged.operators, ...fallbackOperators.filter((o) => !operatorIds.has(o.id))].sort((a, b) =>
    a.id < b.id ? -1 : 1,
  );
  const bots = [...merged.bots, ...fallbackBots].sort((a, b) => (a.id < b.id ? -1 : 1));
  const uncurated = upstream.length ? merged.uncurated : fallbackBots.map((b) => b.name).sort();
  const generic = upstream.length ? merged.robotsOnlyGeneric : [];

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
  return { registry, json, sha256: sha256Hex(json), report: report(warnings, uncurated, generic, registry, staleCount) };
}
