import type { Registry } from "../src/registry.js";

export function validRegistry(): Registry {
  return {
    schema_version: 1,
    version: "2026.12.11-1",
    generated_at: "2026-12-11T10:00:00.000Z",
    operators: [
      { id: "openai", name: "OpenAI", url: "https://openai.com", referral_domains: ["chatgpt.com"], utm_sources: ["chatgpt.com"] },
      { id: "google", name: "Google", referral_domains: ["gemini.google.com"], utm_sources: [] },
    ],
    bots: [
      {
        id: "gptbot",
        name: "GPTBot",
        operator: "openai",
        category: "training",
        robots_tokens: ["GPTBot"],
        ua_tokens: ["GPTBot"],
        ip_ranges: ["20.15.240.64/28", "2a06:98c0::/29"],
        respects_robots: true,
        docs_url: "https://platform.openai.com/docs/bots",
      },
      {
        id: "google-extended",
        name: "Google-Extended",
        operator: "google",
        category: "training",
        robots_tokens: ["Google-Extended"],
        ua_tokens: [],
        ip_ranges: [],
        respects_robots: true,
      },
    ],
    trusted_proxies: { cloudflare: ["173.245.48.0/20", "2400:cb00::/32"] },
  };
}
