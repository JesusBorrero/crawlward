import { CATEGORIES, COVERAGE_STATES } from "@crawlward/shared";
import { expect, it } from "vitest";
import { accessText, CHECK_RESULT, hostName, llmsReason, presetText, purposeName, purposeText } from "../src/words.js";

const INTERNAL = /operator|spoof|enforce|override|registry|rollup|user agent|undefined|null|%/i;

it("Balanced says what it costs", () => {
  expect(presetText("balanced")).toBe(
    "Blocks AI training and scrapers. AI search and assistants may still read you, so they can cite you. Only Google's Gemini app may stop, because Google uses one name for both.",
  );
});

it("every purpose has a name and a sentence", () => {
  for (const category of CATEGORIES) {
    expect(purposeName(category)).not.toMatch(INTERNAL);
    expect(purposeText(category)).toMatch(/\.$/);
  }
  expect(CATEGORIES.map(purposeName)).toEqual(expect.arrayContaining(["AI training", "AI search", "Fetched for a person", "Search engines", "Scrapers", "Other AI bots"]));
});

it("every check result has words", () => {
  for (const result of COVERAGE_STATES) expect(CHECK_RESULT[result]()).not.toMatch(INTERNAL);
});

it("access while watching never says blocked", () => {
  expect((["allowed", "mixed", "blocked"] as const).map((policy) => accessText(policy, true))).toEqual(["Allowed", "Partly blocked", "Blocked"]);
  expect((["allowed", "mixed", "blocked"] as const).map((policy) => accessText(policy, false))).toEqual(["Not blocking", "Not blocking", "Not blocking"]);
});

it("names hosts, also one it does not know", () => {
  expect(hostName("wp_engine")).toBe("WP Engine");
  expect(hostName("new_host")).toBe("new_host");
});

it("says what stops llms.txt", () => {
  const status = { mode: "virtual", conflicts: [], check: null } as const;
  expect(llmsReason({ ...status, conflicts: [] })).toBeNull();
  expect(llmsReason({ ...status, conflicts: ["yoast"] })).toContain("Yoast");
  expect(llmsReason({ ...status, conflicts: [], mode: "physical" })).toContain("file");
  expect(llmsReason({ ...status, conflicts: [], check: { result: "ours", http: 200, time: 1 } })).toBeNull();
  expect(llmsReason({ ...status, conflicts: [], check: { result: "missing", http: 404, time: 1 } })).toMatch(/\.$/);
});
