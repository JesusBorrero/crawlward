import { readFileSync } from "node:fs";
import { IP_SOURCES, UPSTREAM_URL } from "../src/sources.js";

export const fixture = (name: string) => readFileSync(new URL(`./fixtures/${name}`, import.meta.url), "utf8");

/** Every source URL answers with a small valid body unless overridden. */
export function sourceBodies(): Map<string, { status: number; body: string }> {
  const m = new Map<string, { status: number; body: string }>();
  m.set(UPSTREAM_URL, { status: 200, body: fixture("robots.json") });
  IP_SOURCES.forEach((s, i) => {
    s.urls.forEach((url, j) => {
      const body =
        s.format === "plain-cidr"
          ? j === 0
            ? fixture("cloudflare-v4.txt")
            : fixture("cloudflare-v6.txt")
          : s.id === "openai-gptbot"
            ? fixture("gptbot.json")
            : s.id === "google-googlebot"
              ? fixture("googlebot.json")
              : JSON.stringify({
                  creationTime: "2026-12-01T00:00:00.000000",
                  prefixes: [{ ipv4Prefix: `100.${i}.0.0/24` }, { ipv4Prefix: `100.${i}.1.0/24` }],
                });
      m.set(url, { status: 200, body });
    });
  });
  return m;
}

export function fakeFetch(bodies: Map<string, { status: number; body: string }>) {
  return async (url: string) => {
    const r = bodies.get(url);
    if (!r) throw new Error(`unexpected URL ${url}`);
    return { ok: r.status >= 200 && r.status < 300, status: r.status, text: async () => r.body };
  };
}
