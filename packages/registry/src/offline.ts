import { readFileSync } from "node:fs";
import type { FetchLike } from "./build.js";
import { IP_SOURCES, UPSTREAM_URL } from "./sources.js";

/** Reads a file from test/fixtures (used by `--offline` and by tests). */
export const fixture = (name: string) => readFileSync(new URL(`../test/fixtures/${name}`, import.meta.url), "utf8");

/** Every source URL answers with a small valid body: fixtures where we have them, generated ones otherwise. */
export function offlineBodies(): Map<string, { status: number; body: string }> {
  const m = new Map<string, { status: number; body: string }>();
  m.set(UPSTREAM_URL, { status: 200, body: fixture("robots.json") });
  IP_SOURCES.forEach((s, i) => {
    s.urls.forEach((url, j) => {
      let body: string;
      if (s.format === "plain-cidr") body = fixture(j === 0 ? "cloudflare-v4.txt" : "cloudflare-v6.txt");
      else if (s.id === "openai-gptbot") body = fixture("gptbot.json");
      else if (s.id === "google-googlebot") body = fixture("googlebot.json");
      else
        body = JSON.stringify({
          creationTime: "2026-12-01T00:00:00.000000",
          prefixes: [{ ipv4Prefix: `100.${i}.0.0/24` }, { ipv4Prefix: `100.${i}.1.0/24` }],
        });
      m.set(url, { status: 200, body });
    });
  });
  return m;
}

export function fakeFetch(bodies: Map<string, { status: number; body: string }>): FetchLike {
  return async (url: string) => {
    const r = bodies.get(url);
    if (!r) throw new Error(`unexpected URL ${url}`);
    return { ok: r.status >= 200 && r.status < 300, status: r.status, text: async () => r.body };
  };
}
