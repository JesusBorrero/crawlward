import type { Bot } from "@crawlward/shared";

/** A community-list name we never publish, and why. */
export interface Exclusion {
  key: string;
  reason: string;
}

/** Whole name, ignoring case: "Code" is excluded, "Codex" is not. */
export function isExcluded(key: string, exclusions: Exclusion[]): boolean {
  return exclusions.some((e) => e.key.toLowerCase() === key.toLowerCase());
}

/**
 * Many crawlers look for a robots.txt name anywhere inside their own, so a short name blocks crawlers nobody meant.
 * Uncurated bots with such a name are left out; a curated one is our mistake and stops the build.
 */
export function dropUnsafeNames(
  bots: Bot[],
  curatedIds: Set<string>,
  otherCrawlers: string[],
): { bots: Bot[]; dropped: string[] } {
  const dropped: string[] = [];
  const kept = bots.filter((bot) => {
    for (const token of bot.robots_tokens) {
      const other = otherCrawlers.find((name) => name.toLowerCase().includes(token.toLowerCase()));
      if (other === undefined) continue;
      if (curatedIds.has(bot.id)) throw new Error(`data/bots.json: "${token}" (${bot.id}) occurs inside "${other}" and would block it too`);
      dropped.push(`${token} (${bot.id}): inside ${other}; left out`);
      return false;
    }
    return true;
  });
  return { bots: kept, dropped: dropped.sort() };
}
