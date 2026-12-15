// Runs the exact script the plugin prints (Beacon::SCRIPT) with fake browser objects.
import { readFileSync } from "node:fs";
import vm from "node:vm";
import { describe, expect, test } from "vitest";

const php = readFileSync(new URL("../../includes/Referrals/Beacon.php", import.meta.url), "utf8");
const script = /<<<'JS'\r?\n([\s\S]*?)\r?\n\s*JS;/.exec(php)[1];
const ENDPOINT = "/wp-json/crawlward/v1/referral";
const source = script.replace("__SOURCES__", JSON.stringify(["chatgpt.com", "perplexity.ai"])).replace("__URL__", JSON.stringify(ENDPOINT));

/** Runs the script on a page; returns the beacons it sent. */
function visit({ referrer = "", search = "?p=5", type = "navigate", performance, navigator } = {}) {
  const sent = [];
  const location = new URL(`https://site.test/a/${search}`);
  const context = {
    URL,
    URLSearchParams,
    location,
    document: { referrer },
    performance: performance === undefined ? { getEntriesByType: (t) => (t === "navigation" ? [{ type }] : []) } : performance,
    navigator: navigator ?? { sendBeacon: (url, body) => sent.push([url, String(body)]) },
  };
  context.window = context;
  const before = Object.keys(context);
  vm.runInNewContext(source, context);
  expect(Object.keys(context)).toEqual(before); // No globals left behind.
  return sent;
}

const from = (name, path = "%2Fa%2F%3Fp%3D5") => [[ENDPOINT, `path=${path}&source=${name}`]];

describe("counts visitors from a known source", () => {
  test("by referrer", () => {
    expect(visit({ referrer: "https://chatgpt.com/c/1?secret=1" })).toEqual(from("chatgpt.com"));
  });
  test("ignoring www. and case", () => {
    expect(visit({ referrer: "https://WWW.Perplexity.ai/" })).toEqual(from("perplexity.ai"));
  });
  test("by utm_source without a referrer", () => {
    expect(visit({ search: "?utm_source=ChatGPT.com" })).toEqual(from("chatgpt.com", "%2Fa%2F%3Futm_source%3DChatGPT.com"));
  });
  test("by utm_source when the referrer is unknown", () => {
    expect(visit({ referrer: "https://example.com/", search: "?utm_source=chatgpt.com" })).toHaveLength(1);
  });
  test("the referrer wins over utm_source", () => {
    const [[, body]] = visit({ referrer: "https://perplexity.ai/", search: "?utm_source=chatgpt.com" });
    expect(new URLSearchParams(body).get("source")).toBe("perplexity.ai");
  });
  test("when the browser has no navigation timing", () => {
    expect(visit({ referrer: "https://chatgpt.com/", performance: null })).toHaveLength(1);
    expect(visit({ referrer: "https://chatgpt.com/", performance: {} })).toHaveLength(1);
    expect(visit({ referrer: "https://chatgpt.com/", performance: { getEntriesByType: () => [] } })).toHaveLength(1);
  });
});

describe("sends nothing", () => {
  test.each([
    ["no referrer", {}],
    ["another site", { referrer: "https://example.com/" }],
    ["a look-alike host", { referrer: "https://chatgpt.com.evil.test/" }],
    ["a source name only in the path", { referrer: "https://example.com/chatgpt.com" }],
    ["an unknown utm_source", { search: "?utm_source=newsletter" }],
    ["an internal link with utm_source", { referrer: "https://site.test/b", search: "?utm_source=chatgpt.com" }],
    ["a reload", { referrer: "https://chatgpt.com/", type: "reload" }],
    ["back or forward", { referrer: "https://chatgpt.com/", type: "back_forward" }],
    ["an unparsable referrer", { referrer: "not a url", search: "?utm_source=chatgpt.com" }],
    ["a browser without sendBeacon", { referrer: "https://chatgpt.com/", navigator: {} }],
  ])("%s", (_name, page) => {
    expect(visit(page)).toEqual([]);
  });
});
