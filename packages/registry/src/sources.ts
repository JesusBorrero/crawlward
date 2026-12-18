export const UPSTREAM_URL = "https://raw.githubusercontent.com/ai-robots-txt/ai.robots.txt/main/robots.json";

export interface IpSource {
  id: string;
  urls: string[];
  format: "prefixes-json" | "plain-cidr";
  target: { bots: string[] } | { proxy: "cloudflare" };
}

const google = (file: string) => `https://developers.google.com/static/search/apis/ipranges/${file}`;

/** Vendor-published IP ranges (researched 2026-12-11; Anthropic and DuckAssistBot added 2026-12-18). Google's user-triggered fetchers are deliberately excluded in v0.1. */
export const IP_SOURCES: IpSource[] = [
  { id: "openai-gptbot", urls: ["https://openai.com/gptbot.json"], format: "prefixes-json", target: { bots: ["gptbot"] } },
  { id: "openai-searchbot", urls: ["https://openai.com/searchbot.json"], format: "prefixes-json", target: { bots: ["oai-searchbot"] } },
  { id: "openai-chatgpt-user", urls: ["https://openai.com/chatgpt-user.json"], format: "prefixes-json", target: { bots: ["chatgpt-user"] } },
  { id: "anthropic-bots", urls: ["https://claude.com/crawling/bots.json"], format: "prefixes-json", target: { bots: ["claudebot", "claude-user", "claude-searchbot"] } },
  { id: "google-googlebot", urls: [google("googlebot.json")], format: "prefixes-json", target: { bots: ["googlebot"] } },
  { id: "google-special-crawlers", urls: [google("special-crawlers.json")], format: "prefixes-json", target: { bots: ["googleother"] } },
  { id: "bing-bingbot", urls: ["https://www.bing.com/toolbox/bingbot.json"], format: "prefixes-json", target: { bots: ["bingbot"] } },
  { id: "perplexity-bot", urls: ["https://www.perplexity.ai/perplexitybot.json"], format: "prefixes-json", target: { bots: ["perplexitybot"] } },
  { id: "perplexity-user", urls: ["https://www.perplexity.ai/perplexity-user.json"], format: "prefixes-json", target: { bots: ["perplexity-user"] } },
  { id: "apple-applebot", urls: ["https://search.developer.apple.com/applebot.json"], format: "prefixes-json", target: { bots: ["applebot"] } },
  { id: "commoncrawl-ccbot", urls: ["https://index.commoncrawl.org/ccbot.json"], format: "prefixes-json", target: { bots: ["ccbot"] } },
  { id: "duckduckgo-duckduckbot", urls: ["https://duckduckgo.com/duckduckbot.json"], format: "prefixes-json", target: { bots: ["duckduckbot"] } },
  { id: "duckduckgo-duckassistbot", urls: ["https://duckduckgo.com/duckassistbot.json"], format: "prefixes-json", target: { bots: ["duckassistbot"] } },
  {
    id: "cloudflare",
    urls: ["https://www.cloudflare.com/ips-v4", "https://www.cloudflare.com/ips-v6"],
    format: "plain-cidr",
    target: { proxy: "cloudflare" },
  },
];
