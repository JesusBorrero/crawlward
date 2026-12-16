import type { PagesResponse } from "@crawlward/shared";
import { screen, waitFor, within } from "@testing-library/react";
import { expect, it, vi } from "vitest";
import { api } from "../src/api.js";
import { Pages } from "../src/screens/Pages.js";
import { open } from "./kit.js";
import { sample } from "./samples.js";

async function show(change: (o: PagesResponse) => void = () => {}) {
  vi.spyOn(api, "pages").mockResolvedValue(sample("pages", change));
  const result = open(Pages, "&tab=pages");
  await waitFor(() => expect(screen.queryByText("Loading…")).not.toBeInTheDocument());
  return result;
}
const read = () => screen.getByRole("table", { name: /Most read by AI bots/ });

it("opens pages in a new tab, without telling them where from", async () => {
  await show();
  const link = within(read()).getByRole("link", { name: "/café" });
  expect(link).toHaveAttribute("href", "https://example.test/caf%C3%A9");
  expect(link).toHaveAttribute("target", "_blank");
  expect(link).toHaveAttribute("rel", "noreferrer");
});

it("visitors that were not counted are not 0", async () => {
  await show();
  expect(within(read()).getByRole("row", { name: /café/ })).toHaveTextContent("not counted");
});

it("names the home page, and other pages without a link", async () => {
  await show((o) => {
    const page = o.pages[0]!;
    o.pages = [{ ...page, path: "/", label: "/", url: "https://example.test/" }, { ...page, path: "", label: "", url: "https://example.test/" }];
  });
  expect(within(read()).getByRole("link", { name: "Home page (/)" })).toBeInTheDocument();
  expect(within(read()).getByText("Other pages")).toBeInTheDocument();
  expect(within(read()).getAllByRole("link")).toHaveLength(1);
});

it("writes the real period out and shows reads by purpose", async () => {
  const { user } = await show();
  expect(screen.getByText(/Dec 6 to Dec 12/)).toBeInTheDocument();
  await user.click(within(read()).getByRole("button", { name: "Purposes" }));
  expect(read()).toHaveTextContent("AI training: 3");
});

it("no pages, no visitors", async () => {
  await show((o) => {
    o.pages = [];
    o.visited = [];
  });
  expect(screen.getByText("No AI bot read a page in this period.")).toBeInTheDocument();
  expect(screen.getByText("No visitors from AI companies in this period.")).toBeInTheDocument();
});

it.each([
  ["off", "Counting is off, so we can't tell.", "Settings"],
  ["broken", "Not counted: counting is broken.", "See Health"],
  ["unconfirmed", "No visitors seen so far, but we could not test the counting.", "See Health"],
] as const)("no visitors while counting is %s is not a measured zero", async (counting, text, link) => {
  await show((o) => {
    o.visited = [];
    o.meta.counting = counting;
  });
  const section = screen.getByRole("heading", { name: "Pages that received AI visitors" }).closest("section")!;
  expect(section).toHaveTextContent(text);
  expect(section).not.toHaveTextContent("No visitors from AI companies");
  expect(within(section).getByRole("link", { name: link })).toBeInTheDocument();
});
