import type { BotResponse } from "@crawlward/shared";
import { screen, waitFor, within } from "@testing-library/react";
import { expect, it, vi } from "vitest";
import { api, ApiError } from "../src/api.js";
import { ceiling } from "../src/parts/DailyChart.js";
import { Bots } from "../src/screens/Bots.js";
import { open } from "./kit.js";
import { sample } from "./samples.js";

async function show(change: (o: BotResponse) => void = () => {}) {
  vi.spyOn(api, "bot").mockResolvedValue(sample("bot", change));
  const result = open(Bots, "&tab=bots&bot=gptbot");
  await waitFor(() => expect(screen.queryByText("Loading…")).not.toBeInTheDocument());
  return result;
}

it("says who it is and what it does", async () => {
  await show((o) => (o.bot.docs_url = "https://openai.com/gptbot"));
  expect(api.bot).toHaveBeenCalledWith("gptbot", 30);
  expect(screen.getByRole("heading", { name: "GPTBot" })).toBeInTheDocument();
  expect(screen.getByText(/Collects pages to train AI models/)).toBeInTheDocument();
  expect(screen.getByRole("link", { name: /What OpenAI says about it/ })).toHaveAttribute("rel", "noreferrer");
});

it("the chart and the table have the same days; a day without totals is a gap", async () => {
  await show();
  const days = within(screen.getByRole("table")).getAllByRole("row").slice(1);
  expect(days.map((row) => row.textContent)).toEqual(["Dec 12not updated yet", "Dec 115" + "0" + "2" + "1" + "4"]);
  const chart = screen.getByRole("group", { name: /Visits per day/ });
  expect(within(chart).getByLabelText(/Dec 12: not updated yet/)).toBeInTheDocument();
  expect(within(chart).getByLabelText("Dec 11: 5 confirmed, 0 can't be checked, 2 fake")).toBeInTheDocument();
});

it("the scale ends just above the highest day, with a whole number in the middle", () => {
  expect([0, 1, 3, 7, 53, 99, 101].map(ceiling)).toEqual([2, 2, 4, 8, 60, 100, 200]);
});

it("why visits can't be checked: the company, or this site", async () => {
  const { unmount } = await show((o) => {
    o.bot.unverifiable = 3;
    o.bot.verifiable = false;
  });
  expect(screen.getByText(/OpenAI does not publish this bot's addresses/)).toBeInTheDocument();
  unmount();
  await show((o) => {
    o.bot.unverifiable = 3;
    o.bot.verifiable = true;
  });
  expect(screen.getByText(/your site did not see the bot's own address/)).toBeInTheDocument();
  expect(screen.getByRole("link", { name: "Check visitor addresses" })).toHaveAttribute("href", expect.stringContaining("tab=health"));
});

it("no visits", async () => {
  await show((o) => {
    o.series = [];
    Object.assign(o.bot, { verified: 0, unverifiable: 0, fake: 0, blocked: 0, read: 0 });
  });
  expect(screen.getByText("No visits in this period.")).toBeInTheDocument();
  expect(screen.queryByRole("table")).not.toBeInTheDocument();
});

it("a bot nobody knows", async () => {
  vi.spyOn(api, "bot").mockRejectedValue(new ApiError("crawlward_unknown_bot", "", 404));
  open(Bots, "&tab=bots&bot=nope");
  expect(await screen.findByText("We don't know this bot.")).toBeInTheDocument();
  expect(screen.getByRole("link", { name: /All bots/ })).toHaveAttribute("href", expect.not.stringContaining("bot="));
  expect(screen.queryByRole("button", { name: "Try again" })).not.toBeInTheDocument();
});

it("the chart adds no stops for the keyboard: the table has the same numbers", async () => {
  await show();
  expect(screen.getByRole("group", { name: /Visits per day/ }).querySelectorAll("[tabindex]")).toHaveLength(0);
});
