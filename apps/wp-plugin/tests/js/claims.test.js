import { readFileSync } from "node:fs";
import { describe, expect, it } from "vitest";
import { IP_SOURCES, UPSTREAM_URL } from "../../../../packages/registry/src/sources.ts";

const read = (path) => readFileSync(new URL(path, import.meta.url), "utf8");
const readme = read("../../readme.txt");
const site = read("../../../web/public/index.html");
const registry = JSON.parse(read("../../data/registry.snapshot.json"));
const escape = (s) => s.replace(/[.*+?^${}()|[\]\\]/g, "\\$&");

/** The bundled list goes out with the plugin: a mistake in it reaches every site. */
describe("the bundled bot list", () => {
  it("cannot break link previews or ordinary crawlers", () => {
    const names = registry.bots.filter((bot) => bot.category !== "seo_search").flatMap((bot) => bot.robots_tokens);
    const searchEngines = registry.bots.filter((bot) => bot.category === "seo_search").flatMap((bot) => bot.robots_tokens);
    const others = JSON.parse(read("../../../../packages/registry/data/other-crawlers.json"));
    expect(searchEngines).toContain("Googlebot");
    for (const other of [...others, ...searchEngines])
      expect(names.filter((name) => other.toLowerCase().includes(name.toLowerCase())), other).toEqual([]);
    expect(names).not.toContain("Code");
  });

  it.each(["claudebot", "claude-user", "claude-searchbot", "duckassistbot"])("can verify %s", (id) => {
    expect(registry.bots.find((bot) => bot.id === id).ip_ranges.length).toBeGreaterThan(0);
  });
});

/** What readme.txt and the website say must be true of the code they describe. */
describe("what the readme and the website promise", () => {
  it.each([
    ["readme.txt", readme],
    ["the website", site],
  ])("%s names as verified only companies whose addresses are in the bot list", (_, text) => {
    const line = text.split("\n").find((l) => l.includes("checked against"));
    const withRanges = new Set(registry.bots.filter((bot) => bot.ip_ranges.length > 0).map((bot) => bot.operator));
    const named = registry.operators.filter((op) => new RegExp(`\\b${escape(op.name)}\\b`).test(line));
    expect(named.length).toBeGreaterThan(0);
    expect(named.filter((op) => !withRanges.has(op.id)).map((op) => op.name)).toEqual([]);
  });

  it.each([
    ["readme.txt", readme],
    ["the website", site],
  ])("%s says Claude's bots are verified", (_, text) => {
    expect(text.split("\n").find((l) => l.includes("checked against"))).toContain("Anthropic");
  });

  it("says the bot list you have stays in use when updates are off", () => {
    expect(readme).not.toContain("came with the plugin is used");
    expect(readme).toMatch(/off, the bot list you have stays in use/);
  });

  it("says single visits are kept for the chosen days and daily totals until uninstall", () => {
    const line = readme.split("\n").find((l) => l.includes("30 days"));
    expect(line).toContain("daily totals are kept until you uninstall");
  });

  it("says an administrator's visit finishes the cache setup", () => {
    expect(readme).toContain("open any page of your site's admin as an administrator");
  });

  it("says how to use it on a multisite network", () => {
    expect(readme).toContain("= Does it work on a multisite network? =");
    expect(readme).toContain("not for the whole network");
  });

  it("says where the source of the admin screens is", () => {
    expect(readme).toContain("admin/src");
    expect(readme).toContain("admin/shared");
  });

  it("lists every address the bot list is made from in NOTICE.txt", () => {
    const notice = read("../../NOTICE.txt");
    expect(notice).not.toContain("src/sources.ts");
    for (const url of [UPSTREAM_URL, ...IP_SOURCES.flatMap((source) => source.urls)]) expect(notice).toContain(url);
  });
});
