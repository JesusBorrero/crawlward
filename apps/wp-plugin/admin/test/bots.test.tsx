import type { AdminBotRow, BotsResponse } from "@crawlward/shared";
import { screen, waitFor, within } from "@testing-library/react";
import { expect, it, vi } from "vitest";
import { api, ApiError } from "../src/api.js";
import { Bots } from "../src/screens/Bots.js";
import { open } from "./kit.js";
import { sample } from "./samples.js";

const bot = (changes: Partial<AdminBotRow>): AdminBotRow => ({ ...sample("bots").bots[0]!, ...changes });
const LIST = [
  bot({}),
  bot({ id: "googlebot", name: "Googlebot", operator_id: "google", operator_name: "Google", category: "seo_search", verified: 50, unverifiable: 0, fake: 0, read: 50, rule: { action: "allow", reason: "allowed", override: null } }),
  bot({ id: "ccbot", name: "CCBot", operator_name: "Common Crawl", verified: 0, unverifiable: 0, fake: 0, read: 0 }),
];

async function show(change: (o: BotsResponse) => void = () => {}) {
  const load = vi.spyOn(api, "bots").mockResolvedValue(sample("bots", (o) => {
    o.bots = LIST.map((b) => structuredClone(b));
    change(o);
  }));
  const result = open(Bots, "&tab=bots");
  await waitFor(() => expect(screen.queryByText("Loading…")).not.toBeInTheDocument());
  return { ...result, load };
}
const names = () => screen.getAllByRole("rowheader").map((cell) => cell.textContent);

it("shows the bots that came, most visits first, until asked for all", async () => {
  const { user } = await show();
  expect(names()).toEqual(["Googlebot", "GPTBot"]);
  await user.click(screen.getByRole("button", { name: "Show all 3 known bots" }));
  expect(names()).toContain("CCBot");
});

it("finds and filters", async () => {
  const { user } = await show();
  await user.selectOptions(screen.getByRole("combobox", { name: "Purpose" }), "training");
  expect(names()).toEqual(["GPTBot"]);
  await user.selectOptions(screen.getByRole("combobox", { name: "Purpose" }), "");
  await user.type(screen.getByRole("searchbox"), "GOOG");
  expect(names()).toEqual(["Googlebot"]);
  await user.clear(screen.getByRole("searchbox"));
  await user.type(screen.getByRole("searchbox"), "common crawl");
  expect(screen.getByText(/No bot that visited matches/)).toBeInTheDocument();
});

it("sorts by a column", async () => {
  const { user } = await show();
  const header = screen.getByRole("columnheader", { name: /Bot/ });
  await user.click(within(header).getByRole("button"));
  expect(names()).toEqual(["Googlebot", "GPTBot"]);
  expect(header).toHaveAttribute("aria-sort", "ascending");
  await user.click(within(header).getByRole("button"));
  expect(names()).toEqual(["GPTBot", "Googlebot"]);
});

it("rules: says which rule decides, and how to go back to it", async () => {
  await show((o) => (o.bots[1]!.rule = { action: "block", reason: "override", override: "block" }));
  const gptbot = screen.getByRole("row", { name: /GPTBot/ });
  expect(gptbot).toHaveTextContent("by your AI training rule");
  expect(within(gptbot).getByRole("button", { name: "Block GPTBot" })).toHaveAttribute("aria-pressed", "true");
  const google = screen.getByRole("row", { name: /Googlebot/ });
  expect(within(google).getByRole("button", { name: "Use the rule for Googlebot" })).toBeInTheDocument();
});

it("while only watching there is only Block, which turns blocking on", async () => {
  const { user } = await show((o) => (o.meta.enforcement = { on: false, dormant_rules: true, allows_all: false }));
  const row = screen.getByRole("row", { name: /GPTBot/ });
  expect(within(row).queryByRole("button", { name: /Allow/ })).not.toBeInTheDocument();
  const botRule = vi.spyOn(api, "botRule").mockResolvedValue(sample("rules"));
  await user.click(within(row).getByRole("button", { name: "Block GPTBot" }));
  expect(screen.getByRole("dialog")).toHaveTextContent("rules you saved earlier");
  await user.click(screen.getByRole("button", { name: "Turn blocking on" }));
  await waitFor(() => expect(botRule).toHaveBeenCalledWith("gptbot", { action: "block" }));
  expect(await screen.findByText("Blocking is on")).toBeInTheDocument();
});

it("says what is special about a bot", async () => {
  await show((o) => {
    o.bots[0]!.robots_only = true;
    o.bots[1]!.in_registry = false;
  });
  expect(screen.getByRole("row", { name: /GPTBot/ })).toHaveTextContent("Never visits under this name. Blocking adds a line to robots.txt.");
  const gone = screen.getByRole("row", { name: /Googlebot/ });
  expect(gone).toHaveTextContent("No longer on the bot list");
  expect(within(gone).queryByRole("button")).not.toBeInTheDocument();
});

it("without a bot list", async () => {
  await show((o) => (o.bots = []));
  expect(screen.getByText(/no usable bot list/)).toBeInTheDocument();
  expect(screen.getByRole("link", { name: "See Health" })).toBeInTheDocument();
});

it("blocking was paused elsewhere: says so and loads the present state", async () => {
  const { user, load } = await show();
  vi.spyOn(api, "botRule").mockRejectedValue(new ApiError("crawlward_not_blocking", "", 409));
  load.mockResolvedValue(sample("bots", (o) => {
    o.bots = LIST;
    o.meta.enforcement = { on: false, dormant_rules: true, allows_all: false };
  }));
  await user.click(screen.getByRole("button", { name: "Allow GPTBot" }));
  expect(await screen.findByText("Only watching, nothing is blocked")).toBeInTheDocument();
  expect(load).toHaveBeenCalledTimes(2);
  expect(screen.getByRole("status")).toHaveTextContent("Nothing is blocked right now");
});

it("on a phone, where the table has no head, a list sorts it", async () => {
  const { user } = await show();
  await user.selectOptions(screen.getByRole("combobox", { name: "Sort by" }), "Bot");
  expect(names()).toEqual(["Googlebot", "GPTBot"]);
  await user.selectOptions(screen.getByRole("combobox", { name: "Sort by" }), "Company");
  expect(names()).toEqual(["Googlebot", "GPTBot"]);
  await user.click(screen.getByRole("button", { name: "Reverse the order" }));
  expect(names()).toEqual(["GPTBot", "Googlebot"]);
});
