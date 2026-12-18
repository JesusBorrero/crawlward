import type { Bot } from "@crawlward/shared";
import { describe, expect, it } from "vitest";
import { dropUnsafeNames, isExcluded } from "../src/names.js";
import { botIdOf, loadOverlay } from "../src/overlay.js";

const bot = (id: string, robots_tokens: string[]): Bot => ({
  id, name: robots_tokens[0] ?? id, operator: "x", category: "training", robots_tokens, ua_tokens: [], ip_ranges: [], respects_robots: null,
});

describe("isExcluded", () => {
  it.each(["facebookexternalhit", "FacebookExternalHit", "spider", "nbot", "Dot", "Code"])("excludes %s", (key) =>
    expect(isExcluded(key, loadOverlay().exclusions)).toBe(true));
  it.each(["FacebookBot", "imageSpider", "Codex"])("keeps %s", (key) => expect(isExcluded(key, loadOverlay().exclusions)).toBe(false));
});

describe("dropUnsafeNames", () => {
  it("drops an uncurated name that occurs inside another crawler's name", () => {
    const { bots, dropped } = dropUnsafeNames([bot("anbot", ["nBot"]), bot("gptbot", ["GPTBot"])], new Set(["gptbot"]), ["LinkedInBot"]);
    expect(bots.map((b) => b.id)).toEqual(["gptbot"]);
    expect(dropped).toEqual(["nBot (anbot): inside LinkedInBot; left out"]);
  });

  it("drops an uncurated name that occurs inside one of our search engines' names", () => {
    const bing: Bot = { ...bot("bingbot", ["Bingbot"]), category: "seo_search" };
    const { bots, dropped } = dropUnsafeNames([bot("bing", ["Bing"]), bing], new Set(["bingbot"]), []);
    expect(bots.map((b) => b.id)).toEqual(["bingbot"]);
    expect(dropped).toEqual(["Bing (bing): inside Bingbot; left out"]);
  });

  it("refuses a curated one", () =>
    expect(() => dropUnsafeNames([bot("x", ["Spider"])], new Set(["x"]), ["Baiduspider"])).toThrow(/Spider.*Baiduspider/));

  it("accepts every curated bot", () => {
    const { bots: curated, otherCrawlers } = loadOverlay();
    const bots = curated.map((b) => bot(botIdOf(b), b.robots_tokens ?? [b.key]));
    expect(otherCrawlers.length).toBeGreaterThan(30);
    expect(dropUnsafeNames(bots, new Set(bots.map((b) => b.id)), otherCrawlers).dropped).toEqual([]);
  });
});
