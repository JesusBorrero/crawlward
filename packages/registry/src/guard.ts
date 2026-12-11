/** A source counts as broken if it shrinks by more than this fraction versus the published data. */
export const SHRINK_THRESHOLD = 0.5;
/** A source whose own creationTime is older than this is flagged (still used). */
export const STALE_DAYS = 180;

export type SourceResult = { ok: true; cidrs: string[]; creationTime: string | null } | { ok: false; error: string };

/** The source is unusable and there is nothing published to fall back on: the build must not publish. */
export class NoFallbackError extends Error {
  override name = "NoFallbackError";
}

/** Vendor timestamps look like `2024-01-03T10:00:00.121331` (microseconds, no zone): treat as UTC. */
function parseVendorTime(value: string): number {
  const m = /^(\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2})(?:\.(\d+))?(Z|[+-]\d{2}:?\d{2})?$/.exec(value.trim());
  if (!m) return NaN;
  const ms = (m[2] ?? "0").padEnd(3, "0").slice(0, 3);
  return Date.parse(`${m[1]}.${ms}${m[3] ?? "Z"}`);
}

/**
 * Last-known-good decision for one source: fresh data unless it failed, is empty or shrank by more
 * than SHRINK_THRESHOLD, in which case the previously published ranges are kept with a warning.
 */
export function decideSource(
  id: string,
  result: SourceResult,
  previous: string[] | undefined,
  now: Date,
): { cidrs: string[]; warnings: string[] } {
  const prev = previous ?? [];
  let problem: string | null = null;
  if (!result.ok) problem = `fetch failed (${result.error})`;
  else if (result.cidrs.length === 0) problem = "returned no ranges";
  else if (prev.length > 0 && result.cidrs.length < prev.length * (1 - SHRINK_THRESHOLD)) {
    problem = `shrank from ${prev.length} to ${result.cidrs.length} ranges`;
  }

  if (problem !== null) {
    if (prev.length === 0) throw new NoFallbackError(`${id}: ${problem}, and there is no previously published data`);
    return { cidrs: prev, warnings: [`${id}: ${problem}; kept ${prev.length} previously published ranges`] };
  }

  const ok = result as Extract<SourceResult, { ok: true }>;
  const warnings: string[] = [];
  const created = ok.creationTime === null ? NaN : parseVendorTime(ok.creationTime);
  if (!Number.isNaN(created) && now.getTime() - created > STALE_DAYS * 86_400_000) {
    warnings.push(`${id}: stale, vendor file created ${ok.creationTime} (older than ${STALE_DAYS} days)`);
  }
  return { cidrs: ok.cidrs, warnings };
}
