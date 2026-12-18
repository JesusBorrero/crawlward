import type { AdminWarning } from "@crawlward/shared";
import { WARNING_CODES } from "@crawlward/shared";
import { expect, it } from "vitest";
import { overviewWarnings, warningText } from "../src/logic/warnings.js";

const DATA: Partial<Record<AdminWarning["code"], Record<string, unknown>>> = {
  cache_plugin: { plugins: [{ id: "wp-super-cache", name: "WP Super Cache", error: "wp-cache-config.php is not writable" }] },
  proxy: { total: 20, behind_proxy: 18, suggested_header: "X-Real-IP" },
  only_fakes: { fake: 12 },
  llms: { mode: "physical", conflicts: [], check: null },
  registry_install: { error: "bad file" },
  registry_stale: { error: "HTTP 500" },
};
const warn = (code: AdminWarning["code"], data: Record<string, unknown> = DATA[code] ?? {}): AdminWarning => ({ code, data });

it.each(WARNING_CODES)("%s has words, without our internal ones", (code) => {
  const { title, text, fix } = warningText(warn(code));
  expect(title.length).toBeGreaterThan(10);
  expect(text.length).toBeGreaterThan(10);
  expect(`${title} ${text} ${fix?.label ?? ""}`).not.toMatch(/operator|spoof|enforce|override|registry|rollup|user agent|undefined|null|%/i);
});

it("bot list: a failed signature check", () => {
  const { title, text, fix } = warningText(warn("registry_signature"));
  expect(title).toBe("The latest bot list failed its signature check");
  expect(text).toBe("Crawlward kept the list it had. This can mean the download was tampered with. We try again by ourselves.");
  expect(fix).toBeNull();
});

it("cache plugin: server rules waiting for an admin page", () => {
  const waiting = warningText(warn("cache_plugin", { plugins: [], pending: [{ id: "wp-rocket", name: "WP Rocket" }] }));
  expect(waiting.title).toBe("WP Rocket needs one more step");
  expect(waiting.text).toBe("Open any page of your site's admin as an administrator to finish setting it up.");
  expect(waiting.fix).toBeNull();
  expect(warningText(warn("cache_plugin", { plugins: DATA.cache_plugin?.plugins, pending: [{ id: "wp-rocket", name: "WP Rocket" }] })).title).toBe("WP Super Cache could not be configured");
});

it("cached visits: the fix depends on what keeps the copies", () => {
  const plugin = warningText(warn("cache_cached", { plugins: [{ id: "wp-super-cache", name: "WP Super Cache" }], hosts: [] }));
  expect(plugin.title).toBe("Some bot visits are hidden from us");
  expect(plugin.fix).toEqual({ label: "Fix WP Super Cache", run: "cache_switch" });
  const host = warningText(warn("cache_cached", { plugins: [], hosts: ["kinsta"] }));
  expect(host.text).toContain("Your host, Kinsta, keeps copies of your pages. Ask its support to exclude AI bots from the page cache.");
  expect(host.fix).toBeNull();
  expect(warningText(warn("cache_cached", { plugins: [], hosts: ["cloudflare"] })).text).toContain("Cloudflare keeps copies of your pages.");
  expect(warningText(warn("cache_cached", { plugins: [], hosts: [] })).fix).toEqual({ label: "See Health", to: "health" });
});

it("broken counting names the cause", () => {
  expect(warningText(warn("counting_broken", { result: "no_script" })).text).toContain("theme");
  expect(warningText(warn("counting_broken", { result: "endpoint_blocked" })).text).toContain("security plugin");
});

it("names the plugin, the header and the reason", () => {
  expect(warningText(warn("cache_plugin")).title).toBe("WP Super Cache could not be configured");
  expect(warningText(warn("cache_plugin")).text).toContain("wp-cache-config.php is not writable");
  expect(warningText(warn("proxy")).text).toContain("X-Real-IP");
  expect(warningText(warn("registry_stale")).text).toContain("HTTP 500");
});

it("the Overview shows the most serious one and hides the mild ones", () => {
  const list = (["cron", "counting_unconfirmed", "cache_error", "cache_cached", "llms", "database"] as const).map((c) => warn(c));
  expect(overviewWarnings(list)).toEqual({ first: warn("database"), more: 2 });
  expect(overviewWarnings([warn("llms"), warn("cache_error"), warn("counting_unconfirmed")])).toEqual({ first: null, more: 0 });
  const order = ["cron", "proxy", "only_fakes", "counting_broken", "cache_cached", "policy_invalid", "registry_missing", "database"] as const;
  const left = order.map((c) => warn(c));
  const seen: string[] = [];
  while (left.length) {
    const { first } = overviewWarnings(left);
    seen.push(first!.code);
    left.splice(left.indexOf(first!), 1);
  }
  expect(seen).toEqual([...order].reverse());
});
