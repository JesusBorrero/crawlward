import type { Bot } from "@crawlward/shared";
import { matchesToken } from "./merge.js";
import type { KnownUserAgent } from "./overlay.js";

export interface CollisionResult {
  bots: Bot[];
  /** Uncurated tokens removed because they match another bot's or an ordinary client's User-Agent. */
  collisions: string[];
  /** Pairs where one bot's token occurs inside another's: the plugin must prefer the longest match. */
  overlaps: string[];
}

/**
 * Uncurated ua_tokens must not match a curated bot's real User-Agent, a curated token, or an ordinary
 * client (browsers, libraries, WordPress): such tokens are dropped (the name stays in robots.txt).
 */
export function resolveCollisions(bots: Bot[], curatedIds: Set<string>, known: KnownUserAgent[]): CollisionResult {
  const curatedTokens = bots.filter((b) => curatedIds.has(b.id)).flatMap((b) => b.ua_tokens.map((t) => ({ bot: b.id, t })));
  const collisions: string[] = [];

  const cleaned = bots.map((b) => {
    if (curatedIds.has(b.id)) return b;
    const keep = b.ua_tokens.filter((t) => {
      const hitUa = known.find((k) => k.bot !== b.id && matchesToken(t, k.ua));
      const hitToken = curatedTokens.find((c) => matchesToken(t, c.t));
      if (!hitUa && !hitToken) return true;
      const what = hitUa ? (hitUa.bot ? `the User-Agent of ${hitUa.bot}` : `"${hitUa.ua}"`) : `curated token ${hitToken!.t}`;
      collisions.push(`${t} (${b.id}): matches ${what}; kept in robots.txt only`);
      return false;
    });
    return keep.length === b.ua_tokens.length ? b : { ...b, ua_tokens: keep };
  });

  const all = cleaned.flatMap((b) => b.ua_tokens.map((t) => ({ bot: b.id, t })));
  const overlaps: string[] = [];
  for (const inner of all)
    for (const outer of all)
      if (inner.bot !== outer.bot && inner.t.length < outer.t.length && matchesToken(inner.t, outer.t))
        overlaps.push(`${inner.t} (${inner.bot}) inside ${outer.t} (${outer.bot})`);

  return { bots: cleaned, collisions: collisions.sort(), overlaps: overlaps.sort() };
}
