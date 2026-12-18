import { describe, expect, it } from "vitest";
import { botIdOf, checkOverlay, loadOverlay } from "../src/overlay.js";
import { IP_SOURCES, UPSTREAM_URL } from "../src/sources.js";

const overlay = loadOverlay();
const byId = new Map(overlay.bots.map((b) => [botIdOf(b), b]));

describe("curated overlay", () => {
  it("loads and validates", () => {
    expect(overlay.operators.length).toBeGreaterThanOrEqual(15);
    expect(overlay.bots.length).toBeGreaterThanOrEqual(28);
  });

  it("references only existing operators", () => {
    const ops = new Set(overlay.operators.map((o) => o.id));
    for (const b of overlay.bots) expect(ops, `${b.key} → ${b.operator}`).toContain(b.operator);
  });

  it("has unique keys (case-insensitive) and unique ids", () => {
    const keys = overlay.bots.map((b) => b.key.toLowerCase());
    expect(new Set(keys).size).toBe(keys.length);
    expect(byId.size).toBe(overlay.bots.length);
  });

  it("marks robots-only names with empty ua_tokens", () => {
    for (const id of ["google-extended", "applebot-extended", "anthropic-ai"]) {
      expect(byId.get(id)?.ua_tokens, id).toEqual([]);
    }
  });

  it("includes the coverage self-test bot", () => {
    expect(byId.get("crawlward-selftest")).toMatchObject({ operator: "crawlward", ua_tokens: ["Crawlward-SelfTest"] });
  });

  it("uses the categories agreed in the design", () => {
    const expected: Record<string, string> = {
      gptbot: "training",
      "oai-searchbot": "ai_search",
      "chatgpt-user": "user_fetch",
      claudebot: "training",
      googlebot: "seo_search",
      "google-extended": "training",
      bingbot: "seo_search",
      perplexitybot: "ai_search",
      "perplexity-user": "user_fetch",
      ccbot: "training",
      bytespider: "training",
      amazonbot: "ai_search",
      diffbot: "scraper",
      googleother: "ai_other",
    };
    for (const [id, category] of Object.entries(expected)) expect(byId.get(id)?.category, id).toBe(category);
  });

  it("gives the main AI operators referral domains", () => {
    const op = (id: string) => overlay.operators.find((o) => o.id === id);
    expect(op("openai")?.referral_domains).toContain("chatgpt.com");
    expect(op("openai")?.utm_sources).toContain("chatgpt.com");
    expect(op("perplexity")?.referral_domains).toContain("perplexity.ai");
    expect(op("anthropic")?.referral_domains).toContain("claude.ai");
    expect(op("microsoft")?.referral_domains).toEqual(["copilot.com", "copilot.microsoft.com"]);
  });

  it("files Brave's crawler under AI search", () => {
    expect(byId.get("bravebot")).toMatchObject({ operator: "brave", category: "ai_search" });
  });
});

describe("IP sources", () => {
  it("target only curated bot ids", () => {
    for (const s of IP_SOURCES) {
      if ("bots" in s.target) for (const id of s.target.bots) expect(byId.has(id), `${s.id} → ${id}`).toBe(true);
    }
  });

  it.each([
    ["https://claude.com/crawling/bots.json", ["claudebot", "claude-user", "claude-searchbot"]],
    ["https://duckduckgo.com/duckassistbot.json", ["duckassistbot"]],
  ])("%s verifies its bots", (url, bots) => {
    expect(IP_SOURCES.find((s) => s.urls.includes(url))).toMatchObject({ format: "prefixes-json", target: { bots } });
  });

  it("have unique ids, https URLs, and exactly one cloudflare proxy source", () => {
    expect(new Set(IP_SOURCES.map((s) => s.id)).size).toBe(IP_SOURCES.length);
    for (const s of IP_SOURCES) for (const u of s.urls) expect(u).toMatch(/^https:\/\//);
    expect(IP_SOURCES.filter((s) => "proxy" in s.target)).toHaveLength(1);
    expect(UPSTREAM_URL).toMatch(/^https:\/\/raw\.githubusercontent\.com\/ai-robots-txt\//);
  });

  it("does not use Google's user-triggered fetchers in v0.1", () => {
    expect(IP_SOURCES.flatMap((s) => s.urls).some((u) => u.includes("user-triggered"))).toBe(false);
  });
});

describe("aliases and known user agents", () => {
  it("maps operator aliases to curated operators", () => {
    expect(overlay.aliases["meta/facebook"]).toBe("meta");
    expect(overlay.aliases["kimi"]).toBe("moonshot-ai");
  });

  it("has known user agents for the main curated bots and common clients", () => {
    const bots = new Set(overlay.knownUserAgents.map((k) => k.bot));
    for (const id of ["gptbot", "chatgpt-user", "oai-searchbot", "claudebot", "googlebot", "mistralai-user"]) expect(bots).toContain(id);
    expect(overlay.knownUserAgents.filter((k) => k.bot === null).length).toBeGreaterThanOrEqual(8);
  });

  it("curates Google-CloudVertexBot under Google", () => {
    expect(byId.get("google-cloudvertexbot")).toMatchObject({ operator: "google", category: "ai_other" });
  });
});

describe("curated tokens vs ordinary clients", () => {
  it("no curated ua_token matches a browser, library or WordPress user agent", async () => {
    const { matchesToken } = await import("../src/merge.js");
    const clients = overlay.knownUserAgents.filter((k) => k.bot === null);
    for (const b of overlay.bots)
      for (const t of b.ua_tokens ?? [b.key])
        for (const c of clients) expect(matchesToken(t, c.ua), `${t} in ${c.ua}`).toBe(false);
  });

  it("each curated bot with a known user agent matches it with its own tokens", async () => {
    const { matchesToken } = await import("../src/merge.js");
    for (const k of overlay.knownUserAgents.filter((x) => x.bot !== null)) {
      const b = byId.get(k.bot!)!;
      expect((b.ua_tokens ?? [b.key]).some((t) => matchesToken(t, k.ua)), k.ua).toBe(true);
    }
  });
});

describe("names left out", () => {
  it("cannot be curated as well", () => {
    expect(() => checkOverlay(overlay)).not.toThrow();
    expect(() => checkOverlay({ ...overlay, exclusions: [{ key: "gptBOT", reason: "test" }] })).toThrow(/exclusions\.json.*GPTBot/);
  });
});
