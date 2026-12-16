import type { OperatorsResponse } from "@crawlward/shared";
import { screen, waitFor, within } from "@testing-library/react";
import { expect, it, vi } from "vitest";
import { api } from "../src/api.js";
import { Companies } from "../src/screens/Companies.js";
import { open } from "./kit.js";
import { sample } from "./samples.js";

async function show(change: (o: OperatorsResponse) => void = () => {}) {
  const load = vi.spyOn(api, "operators").mockResolvedValue(sample("operators", change));
  const result = open(Companies, "&tab=companies");
  await waitFor(() => expect(screen.queryByText("Loading…")).not.toBeInTheDocument());
  return { ...result, load };
}

it("access is a word, and never says blocked while only watching", async () => {
  await show();
  expect(screen.getByRole("row", { name: /OpenAI/ })).toHaveTextContent("Partly blocked");
});

it("not blocking", async () => {
  await show((o) => (o.meta.enforcement = { on: false, dormant_rules: false, allows_all: false }));
  expect(screen.getByRole("row", { name: /OpenAI/ })).toHaveTextContent("Not blocking");
});

it("a group is not presented as a company, and nothing is not a number", async () => {
  await show((o) => {
    o.operators[0]!.grouped = true;
    o.operators[0]!.ratio = null;
  });
  const row = screen.getByRole("row", { name: /Unidentified bots/ });
  expect(row).toHaveTextContent("Many unrelated bots, not one company");
  expect(within(row).getAllByText("—").length).toBe(3);
});

it("opens a company and changes one of its bots", async () => {
  const { user, load } = await show();
  const toggle = screen.getByRole("button", { name: "OpenAI" });
  expect(toggle).toHaveAttribute("aria-expanded", "false");
  await user.click(toggle);
  expect(toggle).toHaveAttribute("aria-expanded", "true");
  const bots = screen.getByRole("table", { name: "Bots of OpenAI" });
  expect(bots).toHaveTextContent("AI training");
  const botRule = vi.spyOn(api, "botRule").mockResolvedValue(sample("rules"));
  await user.click(within(bots).getByRole("button", { name: "Allow GPTBot" }));
  expect(botRule).toHaveBeenCalledWith("gptbot", { action: "allow" });
  await waitFor(() => expect(load).toHaveBeenCalledTimes(2));
  expect(screen.getByRole("status")).toHaveTextContent("GPTBot is allowed.");
});

it("nobody came", async () => {
  await show((o) => (o.operators = []));
  expect(screen.getByText(/No bots in this period/)).toBeInTheDocument();
  expect(screen.queryByText(/Open a company/)).not.toBeInTheDocument();
});

it("without a bot list: says so instead of asking to wait", async () => {
  await show((o) => (o.bot_list = false));
  expect(screen.getByText("There is no usable bot list, so no bot is recognised.")).toBeInTheDocument();
  expect(screen.getByRole("link", { name: "See Health" })).toBeInTheDocument();
  expect(screen.queryByRole("table")).not.toBeInTheDocument();
});
