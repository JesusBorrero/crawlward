import { RegistrySchema } from "@crawlward/shared";
import { describe, expect, it } from "vitest";
import { isDistinctiveToken, mapUpstreamLabel, matchesToken, mergeRegistry } from "../src/merge.js";
import type { Overlay } from "../src/overlay.js";
import type { UpstreamBot } from "../src/parse.js";

const overlay: Overlay = {
  operators: [
    { id: "openai", name: "OpenAI", referral_domains: ["chatgpt.com"], utm_sources: ["chatgpt.com"] },
    { id: "google", name: "Google", referral_domains: [], utm_sources: [] },
  ],
  bots: [
    { key: "chatgpt-user", name: "ChatGPT-User", operator: "openai", category: "user_fetch" },
    { key: "GPTBot", operator: "openai", category: "training", respects_robots: true },
    { key: "Googlebot", operator: "google", category: "seo_search" },
    { key: "Google-Extended", operator: "google", category: "training", ua_tokens: [] },
  ],
};

const up = (key: string, label: string, operatorText = "", respects: boolean | null = null): UpstreamBot => ({
  key,
  operatorText,
  respects,
  label,
});

function merge(upstream: UpstreamBot[], ranges = new Map<string, string[]>()) {
  return mergeRegistry({ upstream, overlay, ranges });
}

describe("mapUpstreamLabel", () => {
  it.each([
    ["AI Search Crawlers", "ai_search"],
    ["AI Assistants", "user_fetch"],
    ["AI Agents", "user_fetch"],
    ["AI Coding Agents", "user_fetch"],
    ["AI Data Scrapers", "training"],
    ["AI Data Providers", "scraper"],
    ["Undocumented AI Agents", "ai_other"],
    ["LLM training.", "ai_other"],
    ["", "ai_other"],
  ])("%s → %s", (label, category) => expect(mapUpstreamLabel(label)).toBe(category));
});

describe("mergeRegistry", () => {
  it("prefers the overlay category over the upstream label", () => {
    const { bots } = merge([up("GPTBot", "AI Search Crawlers", "[OpenAI](https://openai.com)")]);
    expect(bots.find((b) => b.id === "gptbot")?.category).toBe("training");
  });

  it("merges an upstream key with a curated key that differs only in case into one bot", () => {
    const { bots } = merge([up("ChatGPT-User", "AI Assistants", "OpenAI", true)]);
    const matches = bots.filter((b) => b.id === "chatgpt-user");
    expect(matches).toHaveLength(1);
    expect(matches[0]).toMatchObject({ name: "ChatGPT-User", category: "user_fetch", respects_robots: true });
  });

  it("classifies an uncurated bot by its exact label and creates its operator", () => {
    const { bots, operators, uncurated } = merge([up("NewSearchBot", "AI Search Crawlers", "[Example Search Co](https://e.com)")]);
    expect(bots.find((b) => b.id === "newsearchbot")).toMatchObject({
      category: "ai_search",
      operator: "example-search-co",
      robots_tokens: ["NewSearchBot"],
      ua_tokens: ["NewSearchBot"],
      ip_ranges: [],
    });
    expect(operators.find((o) => o.id === "example-search-co")).toEqual({
      id: "example-search-co",
      name: "Example Search Co",
      referral_domains: [],
      utm_sources: [],
    });
    expect(uncurated).toEqual(["NewSearchBot"]);
  });

  it("reuses a curated operator when upstream names it", () => {
    const { operators, bots } = merge([up("OpenAI-NewBot", "AI Agents", "[OpenAI](https://openai.com)")]);
    expect(bots.find((b) => b.id === "openai-newbot")?.operator).toBe("openai");
    expect(operators.filter((o) => o.id === "openai")).toHaveLength(1);
  });

  it("collapses two uncurated keys with the same slug into one bot with both tokens", () => {
    const { bots } = merge([up("Claude-Web", "AI Agents", "Anthropic"), up("claude-web", "AI Agents", "Anthropic")]);
    const b = bots.filter((x) => x.id === "claude-web");
    expect(b).toHaveLength(1);
    expect(b[0]?.robots_tokens.sort()).toEqual(["Claude-Web", "claude-web"]);
  });

  it("keeps curated robots-only names and overlay-only bots", () => {
    const { bots } = merge([]);
    expect(bots.find((b) => b.id === "google-extended")).toMatchObject({ ua_tokens: [], robots_tokens: ["Google-Extended"] });
    expect(bots.find((b) => b.id === "googlebot")).toBeDefined();
  });

  it("de-duplicates and sorts ranges", () => {
    const ranges = new Map([["gptbot", ["74.7.244.0/25", "132.196.86.0/24", "74.7.244.0/25"]]]);
    expect(merge([], ranges).bots.find((b) => b.id === "gptbot")?.ip_ranges).toEqual(["132.196.86.0/24", "74.7.244.0/25"]);
  });

  it("sorts bots and operators by id and passes the registry schema", () => {
    const m = merge([up("Bytespider", "AI Data Scrapers", "ByteDance", false), up("AAA-Bot", "AI Agents", "Unclear at this time.")]);
    expect(m.bots.map((b) => b.id)).toEqual([...m.bots.map((b) => b.id)].sort());
    expect(m.operators.map((o) => o.id)).toEqual([...m.operators.map((o) => o.id)].sort());
    expect(m.bots.find((b) => b.id === "aaa-bot")?.operator).toBe("unknown");
    const registry = {
      schema_version: 1,
      version: "2026.12.11-00000000",
      generated_at: "2026-12-11T00:00:00.000Z",
      operators: m.operators,
      bots: m.bots,
      trusted_proxies: { cloudflare: ["173.245.48.0/20"] },
    };
    expect(RegistrySchema.safeParse(registry).success).toBe(true);
  });
});

describe("isDistinctiveToken", () => {
  it.each(["AgentDataBot", "ChatGLM-Spider", "Andibot", "Reflectionbot", "Brightbot 1.0", "AGI Agent", "YiBot", "Ai2Bot-Dolma"])(
    "%s is distinctive",
    (t) => expect(isDistinctiveToken(t)).toBe(true),
  );
  it.each(["Spider", "Code", "Dot", "Muse", "Cursor", "Codex", "Devin", "Trae", "Operator", "Instinct", "LCC", "nbot", "wpbot", "YaK", "Hunyuan"])(
    "%s is generic",
    (t) => expect(isDistinctiveToken(t)).toBe(false),
  );
});

describe("generic uncurated names", () => {
  it("become robots-only and are reported; curated bots are unaffected", () => {
    const m = mergeRegistry({
      upstream: [up("Spider", "AI Data Scrapers", "Someone"), up("AgentDataBot", "AI Agents", "Someone")],
      overlay: { ...overlay, bots: [...overlay.bots, { key: "Code", operator: "openai", category: "user_fetch" }] },
      ranges: new Map(),
    });
    expect(m.bots.find((b) => b.id === "spider")).toMatchObject({ robots_tokens: ["Spider"], ua_tokens: [] });
    expect(m.bots.find((b) => b.id === "agentdatabot")?.ua_tokens).toEqual(["AgentDataBot"]);
    expect(m.bots.find((b) => b.id === "code")?.ua_tokens).toEqual(["Code"]);
    expect(m.robotsOnlyGeneric).toEqual(["Spider"]);
  });
});

describe("matchesToken (same rule the plugin uses)", () => {
  it.each([
    ["GPTBot", "Mozilla/5.0 (compatible; GPTBot/1.2; +https://openai.com/gptbot)", true],
    ["gptbot", "x GPTBOT/1 y", true],
    ["Spider", "Baiduspider/2.0", false],
    ["OpenAI", "+https://openai.com/gptbot", true],
    ["Diffbot", "Diffbot-User/1.0", true],
    ["Bot", "Robot", false],
  ])("%s in %s → %s", (token, ua, expected) => expect(matchesToken(token, ua)).toBe(expected));
});

describe("operator resolution", () => {
  const resolve = (operatorText: string) =>
    mergeRegistry({ upstream: [up("SomeNewBot", "AI Agents", operatorText)], overlay, ranges: new Map() }).bots.find(
      (b) => b.id === "somenewbot",
    )?.operator;

  it.each([
    ["Google that retrieves web content on behalf of Gemini API users", "google"],
    ["Amazon, used for fetching web content", "amazon-x"],
    ["the Chinese company Huawei", "huawei"],
    ["Cohere to download training data for its LLMs", "cohere-x"],
    ["Naget Inc (founded by someone)", "naget-inc"],
    ["https://brightdata.com/brightbot", "unknown"],
    ["Anyone who downloads the Lightpanda client. Possibly [x](https://y)", "unknown"],
    ["OPENAI", "openai"],
    ["Meta/Facebook", "meta-x"],
  ])("%s → %s", (text, id) => {
    const expected = id.endsWith("-x") ? id.slice(0, -2) : id;
    expect(resolve(text)).toBe(expected);
  });
});
