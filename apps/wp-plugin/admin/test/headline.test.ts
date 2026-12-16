import type { OverviewResponse } from "@crawlward/shared";
import { expect, it } from "vitest";
import { headline } from "../src/logic/headline.js";
import { ratioRow, sample, suggestion } from "./samples.js";

/** 30 days of data, nothing to suggest. */
const overview = (change: (o: OverviewResponse) => void = () => {}) =>
  sample("overview", (o) => {
    o.meta.period = { from: "2026-11-13", to: "2026-12-12", days: 30 };
    o.ratio_period = { from: "2026-11-13", to: "2026-12-12" };
    o.meta.data_since = "2026-11-01";
    o.totals.ai_read = 212;
    o.suggestions = [];
    o.operators = [ratioRow({ read: 320, visits: 41, ratio: 320 / 41 })];
    change(o);
  });
const text = (change?: (o: OverviewResponse) => void) => {
  const { kind, title, detail } = headline(overview(change));
  return { kind, title, detail };
};

it("no data at all", () => {
  expect(text((o) => (o.meta.data_since = null))).toEqual({ kind: "nothing", title: "No AI bot has visited yet.", detail: "That is normal on the first day. We are watching." });
});

it("a company that takes much more than it gives", () => {
  expect(text((o) => (o.suggestions = [suggestion()]))).toEqual({
    kind: "suggestion",
    title: "OpenAI read 1,240 pages and sent you 3 visitors.",
    detail: "That is 1 visitor for every 413 pages, in the last 30 days.",
  });
  expect(text((o) => (o.suggestions = [suggestion({ visits: 1, ratio: 1240 })])).title).toBe("OpenAI read 1,240 pages and sent you 1 visitor.");
});

it("names the suggestion's own period", () => {
  expect(text((o) => (o.suggestions = [suggestion({ period: { from: "2026-12-03", to: "2026-12-12" } })])).detail).toBe("That is 1 visitor for every 413 pages, since Dec 3.");
});

it("says when its search engine is left out", () => {
  expect(text((o) => (o.suggestions = [suggestion({ search_excluded: true })])).detail).toContain("Its search engine is not included.");
});

it("a company that sent nobody", () => {
  expect(text((o) => (o.suggestions = [suggestion({ operator_id: "anthropic", name: "Anthropic", reason: "no_visitors", read: 610, visits: 0, ratio: null })]))).toEqual({
    kind: "suggestion", title: "Anthropic read 610 pages and sent you no visitors.", detail: "Counted in the last 30 days.",
  });
});

it("a company whose visitors cannot be recognised", () => {
  expect(text((o) => (o.suggestions = [suggestion({ operator_id: "bytedance", name: "ByteDance", reason: "not_measurable", read: 455, visits: null, ratio: null })]))).toEqual({
    kind: "suggestion", title: "ByteDance read 455 pages.", detail: "We have no way to recognise visitors from ByteDance, so we can't tell if it sends any.",
  });
});

it("nothing read", () => {
  expect(text((o) => (o.totals.ai_read = 0))).toMatchObject({ kind: "no_reads", title: "No AI bot read your pages in the last 30 days." });
  expect(text((o) => {
    o.totals.ai_read = 0;
    o.meta.data_since = "2026-12-09";
  })).toMatchObject({ kind: "no_reads", title: "No AI bot has read a page yet." });
});

it("still learning in the first week, also after counting was restarted", () => {
  const learning = { kind: "learning", title: "So far, AI bots read 212 pages.", detail: "Still learning: after 7 days we can tell who sends readers back." };
  expect(text((o) => (o.meta.data_since = "2026-12-09"))).toEqual(learning);
  expect(text((o) => (o.ratio_period.from = "2026-12-09"))).toEqual(learning);
  expect(text((o) => (o.meta.data_since = "2026-12-05")).kind).toBe("plain");
});

it("the 7-day view does not start learning again", () => {
  const week = (o: OverviewResponse) => {
    o.meta.period = { from: "2026-12-06", to: "2026-12-12", days: 7 };
    o.ratio_period = { from: "2026-12-06", to: "2026-12-12" };
  };
  expect(text(week).kind).toBe("plain");
  expect(text((o) => {
    week(o);
    o.meta.data_since = "2026-12-09";
  }).kind).toBe("learning");
});

it("all is well only when it was measured", () => {
  const well = "None of these companies takes much more than it gives.";
  expect(text()).toEqual({ kind: "plain", title: "OpenAI reads you most: 320 pages, and it sent 41 visitors.", detail: well });
  expect(text((o) => (o.meta.counting = "broken")).detail).not.toBe(well);
  expect(text((o) => o.operators.push(ratioRow({ operator_id: "bytedance", state: "not_measurable", visits: null, ratio: null }))).detail).toBeNull();
});

it('after "Not now" it claims nothing', () => {
  expect(text((o) => (o.operators = [ratioRow()]))).toEqual({ kind: "plain", title: "OpenAI reads you most: 1,240 pages, and it sent 3 visitors.", detail: null });
});

it("words the plain numbers by what is known", () => {
  expect(text((o) => (o.operators = [ratioRow({ state: "no_visitors", visits: 0, ratio: null, read: 40 })])).title).toBe("OpenAI reads you most: 40 pages, and it sent no visitors.");
  expect(text((o) => (o.operators = [ratioRow({ state: "tracking_off", visits: null, ratio: null })])).title).toBe("OpenAI reads you most: 1,240 pages.");
});

it("unidentified bots are not a company", () => {
  expect(text((o) => o.operators.unshift(ratioRow({ operator_id: "unknown", name: "Unknown", read: 900, state: "not_measurable", visits: null, ratio: null }))).title).toContain("OpenAI");
  expect(text((o) => (o.operators = [ratioRow({ operator_id: "unknown", state: "not_measurable", visits: null, ratio: null })])).title).toBe("AI bots read 212 pages.");
});

it("visitors may be missing while counting is broken", () => {
  expect(text((o) => (o.meta.counting = "broken")).detail).toBe("Some visitors may be missing, because counting is broken. Health says more.");
});
