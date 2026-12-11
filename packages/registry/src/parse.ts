import { isValidCidr } from "@crawlward/shared";

/** A source responded, but its body is not in the expected format (e.g. an HTML error page). */
export class SourceFormatError extends Error {
  override name = "SourceFormatError";
}

function parseJson(text: string): unknown {
  try {
    return JSON.parse(text);
  } catch {
    throw new SourceFormatError("body is not valid JSON");
  }
}

function checkCidr(cidr: string): string {
  if (!isValidCidr(cidr)) throw new SourceFormatError(`invalid CIDR "${cidr}"`);
  return cidr;
}

/** Google-style `{ creationTime, prefixes: [{ ipv4Prefix } | { ipv6Prefix }] }` used by most vendors. */
export function parsePrefixesJson(text: string): { creationTime: string | null; cidrs: string[] } {
  const data = parseJson(text);
  if (typeof data !== "object" || data === null || !Array.isArray((data as { prefixes?: unknown }).prefixes)) {
    throw new SourceFormatError("missing prefixes array");
  }
  const { prefixes, creationTime } = data as { prefixes: unknown[]; creationTime?: unknown };
  const cidrs = prefixes.map((p) => {
    const entry = p as { ipv4Prefix?: unknown; ipv6Prefix?: unknown } | null;
    const value = entry?.ipv4Prefix ?? entry?.ipv6Prefix;
    if (typeof value !== "string") throw new SourceFormatError("prefix entry without ipv4Prefix/ipv6Prefix");
    return checkCidr(value);
  });
  return { creationTime: typeof creationTime === "string" ? creationTime : null, cidrs };
}

/** One CIDR per line (Cloudflare's ips-v4 / ips-v6). */
export function parsePlainCidr(text: string): string[] {
  return text
    .split(/\r?\n/)
    .map((l) => l.trim())
    .filter((l) => l !== "")
    .map(checkCidr);
}

export interface UpstreamBot {
  key: string;
  operatorText: string;
  respects: boolean | null;
  label: string;
}

/** ai.robots.txt `robots.json`: object keyed by bot name; keys starting with `__` are metadata. */
export function parseUpstream(text: string): UpstreamBot[] {
  const data = parseJson(text);
  if (typeof data !== "object" || data === null || Array.isArray(data)) {
    throw new SourceFormatError("robots.json is not an object");
  }
  return Object.entries(data as Record<string, Record<string, unknown>>)
    .filter(([key]) => !key.startsWith("__"))
    .map(([key, entry]) => ({
      key,
      operatorText: String(entry?.operator ?? ""),
      respects: parseRespect(String(entry?.respect ?? "")),
      label: String(entry?.function ?? "").trim(),
    }));
}

export function slugify(s: string): string {
  return s
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, "-")
    .replace(/^-+|-+$/g, "");
}

/** Markdown `[Name](url)` → Name; plain text kept; empty/"unclear…" → unknown. */
export function parseOperatorText(text: string): { id: string; name: string } {
  const link = /^\s*\[([^\]]+)\]\([^)]*\)/.exec(text);
  const name = (link?.[1] ?? text).trim();
  const id = slugify(name);
  if (id === "" || /^unclear/i.test(name)) return { id: "unknown", name: "Unknown" };
  return { id, name };
}

/** Leading Yes / [Yes] → true, No / [No] → false, anything else → null. */
export function parseRespect(text: string): boolean | null {
  const t = text.trim().replace(/^\[/, "");
  if (/^yes\b/i.test(t)) return true;
  if (/^no\b/i.test(t)) return false;
  return null;
}
