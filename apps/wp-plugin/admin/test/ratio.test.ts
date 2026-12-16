import { expect, it } from "vitest";
import { ratioText } from "../src/logic/ratio.js";
import { ratioRow } from "./samples.js";

const text = (changes: Parameters<typeof ratioRow>[0], counting: Parameters<typeof ratioText>[1] = "working") => ratioText(ratioRow(changes), counting);

it("a ratio", () => {
  expect(text({})).toEqual({ visits: "3", perVisitor: "413", notes: [], link: null });
});

it("nobody sent, and that was measured", () => {
  expect(text({ state: "no_visitors", visits: 0, ratio: null })).toMatchObject({ visits: "0", perVisitor: "no visitors" });
});

it("visitors but no reads", () => {
  expect(text({ state: "no_reads", read: 0, ratio: null })).toMatchObject({ visits: "3", perVisitor: "—" });
});

it.each([
  ["not_measurable", "Can't be recognised", null],
  ["not_working", "Not counted: counting is broken", "health"],
  ["tracking_off", "Counting is off", "settings"],
] as const)("%s never shows a number", (state, visits, link) => {
  const result = text({ state, visits: null, ratio: null });
  expect(result).toMatchObject({ visits, perVisitor: "—", link });
  expect(JSON.stringify(result)).not.toMatch(/\d/);
});

it("an unconfirmed zero says so", () => {
  expect(text({ state: "unconfirmed", visits: 0, ratio: null }, "unconfirmed")).toEqual({
    visits: "0", perVisitor: "—", notes: ["not confirmed: we could not test the counting"], link: "health",
  });
});

it("warns when visitors may be missing", () => {
  expect(text({}, "broken")).toMatchObject({ notes: ["visitors may be missing"], link: "health" });
});

it("says what a row leaves out", () => {
  expect(text({ search_excluded: true, since: "2026-12-03" }).notes).toEqual(["without its search engine", "since Dec 3"]);
});

it("a company with only a search engine has no ratio", () => {
  expect(ratioText(null, "working")).toEqual({ visits: "—", perVisitor: "—", notes: [], link: null });
});

it.each(["tracking_off", "not_working", "not_measurable"] as const)("%s: no remarks about a number that is not there", (state) => {
  expect(text({ state, visits: null, ratio: null, search_excluded: true, since: "2026-12-03" }).notes).toEqual([]);
});
