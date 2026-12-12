import { readFileSync } from "node:fs";
import { describe, expect, it } from "vitest";
import { matchesToken } from "../src/merge.js";

// Same fixture and snapshot as the plugin's KnownUserAgentsTest.php: TS and PHP must classify identically.
const read = (rel: string) => JSON.parse(readFileSync(new URL(rel, import.meta.url), "utf8")) as unknown;
const known = read("../data/known-user-agents.json") as { bot: string | null; ua: string }[];
const snapshot = read("../../../apps/wp-plugin/data/registry.snapshot.json") as {
  bots: { id: string; ua_tokens: string[] }[];
};

/** Longest matching token wins; equal lengths → smallest bot id (the plugin's rule). */
function longestMatch(bots: { id: string; ua_tokens: string[] }[], ua: string): string | null {
  let best: { len: number; id: string } | null = null;
  for (const bot of bots) {
    for (const token of bot.ua_tokens) {
      if (!matchesToken(token, ua)) continue;
      if (!best || token.length > best.len || (token.length === best.len && bot.id < best.id)) {
        best = { len: token.length, id: bot.id };
      }
    }
  }
  return best?.id ?? null;
}

describe("known-user-agents.json against the bundled snapshot", () => {
  it.each(known.map((k) => [k.bot ?? "none", k.ua, k.bot] as const))("%s: %s", (_label, ua, bot) => {
    expect(longestMatch(snapshot.bots, ua)).toBe(bot);
  });
});
