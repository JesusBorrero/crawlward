import type { OverviewResponse } from "@crawlward/shared";
import { screen, waitFor, within } from "@testing-library/react";
import { expect, it, vi } from "vitest";
import { api, ApiError } from "../src/api.js";
import { Overview } from "../src/screens/Overview.js";
import { open } from "./kit.js";
import { ratioRow, sample, suggestion } from "./samples.js";

const bytedance = suggestion({ operator_id: "bytedance", name: "ByteDance", reason: "not_measurable", read: 455, visits: null, ratio: null, block: [{ id: "bytespider", name: "Bytespider" }], keep: [] });

async function show(change: (o: OverviewResponse) => void = () => {}) {
  const body = sample("overview", (o) => {
    o.meta.enforcement = { on: false, dormant_rules: false, allows_all: false };
    o.meta.data_since = "2026-11-01";
    o.suggestions = [suggestion(), bytedance];
    o.operators = [ratioRow(), ratioRow({ operator_id: "bytedance", name: "ByteDance", read: 455, state: "not_measurable", visits: null, ratio: null })];
    o.warnings = [];
    o.totals.blocked = 0;
    o.turned_away = null;
    change(o);
  });
  const load = vi.spyOn(api, "overview").mockResolvedValue(body);
  const result = open(Overview);
  await waitFor(() => expect(screen.queryByText("Loading…")).not.toBeInTheDocument());
  return { ...result, load, body };
}
const card = () => document.querySelector<HTMLElement>(".cw-headline")!;

it("says exactly what the main button blocks", async () => {
  await show();
  expect(within(card()).getByRole("button", { name: "Block OpenAI training" })).toBeInTheDocument();
  expect(card()).toHaveTextContent("Blocks GPTBot. OAI-SearchBot and ChatGPT-User stay allowed, so OpenAI can still cite you. Nothing else will be blocked.");
});

it("claims nothing about bots it does not keep, or about old rules", async () => {
  await show((o) => {
    o.suggestions = [bytedance];
    o.meta.enforcement = { on: false, dormant_rules: true, allows_all: false };
  });
  expect(card()).toHaveTextContent("Blocks Bytespider.");
  expect(card()).not.toHaveTextContent("stay allowed");
  expect(card()).not.toHaveTextContent("Nothing else");
});

it("blocks with one click and shows the next state", async () => {
  const { user, load } = await show();
  const accept = vi.spyOn(api, "accept").mockResolvedValue({ suggestions: [bytedance], enforcement: { on: true, dormant_rules: false, allows_all: false } });
  load.mockResolvedValue(sample("overview", (o) => {
    o.suggestions = [bytedance];
    o.meta.enforcement = { on: true, dormant_rules: false, allows_all: false };
  }));
  await user.click(screen.getByRole("button", { name: "Block OpenAI training" }));
  expect(accept).toHaveBeenCalledWith("openai", { block: ["gptbot"] });
  expect(await screen.findByText("Blocking is on")).toBeInTheDocument();
  expect(screen.getByRole("status")).toHaveTextContent("OpenAI training is blocked.");
  expect(card()).toHaveTextContent("ByteDance read 455 pages.");
});

it('"Not now" hides the suggestion', async () => {
  const { user, load } = await show((o) => (o.suggestions = [suggestion()]));
  const none = sample("overview", (o) => {
    o.suggestions = [];
    o.meta.data_since = "2026-11-01";
    o.operators = [ratioRow()];
    o.totals.blocked = 0;
    o.turned_away = null;
  });
  load.mockResolvedValue(none);
  const dismiss = vi.spyOn(api, "dismiss").mockResolvedValue({ suggestions: [], enforcement: { on: false, dormant_rules: false, allows_all: false } });
  await user.click(screen.getByRole("button", { name: "Not now" }));
  expect(dismiss).toHaveBeenCalledWith("openai");
  expect(screen.getByRole("status")).toHaveTextContent("Hidden for 90 days.");
  expect(card()).toHaveTextContent("OpenAI reads you most");
  expect(screen.queryByRole("button", { name: "Not now" })).not.toBeInTheDocument();
});

it("a suggestion that changed is loaded again", async () => {
  const { user, load } = await show();
  vi.spyOn(api, "accept").mockRejectedValue(new ApiError("crawlward_suggestion_changed", "", 409));
  await user.click(screen.getByRole("button", { name: "Block OpenAI training" }));
  await waitFor(() => expect(load).toHaveBeenCalledTimes(2));
  expect(screen.getByRole("status")).toHaveTextContent("This suggestion changed.");
});

it("leads with what was turned away", async () => {
  await show((o) => {
    o.suggestions = [];
    o.totals.blocked = 1051;
    o.turned_away = { type: "company", share: "most", name: "OpenAI", count: 900 };
  });
  expect(card()).toHaveTextContent("Crawlward turned away 1,051 bot visits, most of them from OpenAI.");
});

it("the other suggestions are in the table, with what they block", async () => {
  await show();
  const table = screen.getByRole("table", { name: /Who reads you/ });
  const row = within(table).getByRole("row", { name: /ByteDance/ });
  expect(within(row).getByRole("button", { name: "Block training: ByteDance" })).toBeInTheDocument();
  expect(row).toHaveTextContent("Blocks Bytespider.");
  expect(row).toHaveTextContent("Can't be recognised");
  expect(within(table).queryByRole("button", { name: "Block training: OpenAI" })).not.toBeInTheDocument();
});

it("shows one warning and where the others are", async () => {
  await show((o) => (o.warnings = [{ code: "cron", data: {} }, { code: "only_fakes", data: {} }, { code: "registry_stale", data: {} }, { code: "cache_error", data: {} }]));
  expect(screen.getByText("Every checked bot looks fake")).toBeInTheDocument();
  expect(screen.queryByText("Scheduled tasks are not running")).not.toBeInTheDocument();
  expect(screen.getByRole("link", { name: "and 2 more" })).toHaveAttribute("href", expect.stringContaining("tab=health"));
});

it("explains the four totals", async () => {
  await show();
  const totals = document.querySelector<HTMLElement>(".cw-figures")!;
  expect(within(totals).getAllByRole("term").map((t) => t.textContent)).toEqual(["AI bot visits", "Search engine visits", "Fake bots", "Blocked"]);
  expect(totals).toHaveTextContent("Can include fake bots.");
});

it("says how old the numbers are", async () => {
  await show((o) => (o.meta.updated_at = Math.floor(Date.now() / 1000) - 125));
  expect(screen.getByText(/Updated 2 minutes ago/)).toBeInTheDocument();
});

it("says when there are no totals yet", async () => {
  await show((o) => (o.meta.updated_at = null));
  expect(screen.getByText(/Not updated yet/)).toBeInTheDocument();
});

it("without visits there is no empty table", async () => {
  await show((o) => {
    o.meta.data_since = null;
    o.suggestions = [];
    o.operators = [];
  });
  expect(card()).toHaveTextContent("No AI bot has visited yet.");
  expect(screen.queryByRole("table")).not.toBeInTheDocument();
});

it.each(["unknown", "error", "cached"] as const)("says what was tested when the answer is %s", async (result) => {
  await show((o) => (o.coverage.result = result));
  expect(document.querySelector(".cw-footnote:last-child")).toHaveTextContent(/bot visits/);
  expect(screen.getByRole("link", { name: "See Health" })).toBeInTheDocument();
});
