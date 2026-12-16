import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { expect, it, vi } from "vitest";
import { ApiError } from "../src/api.js";
import { Loaded, useLoad } from "../src/app/useLoad.js";
import { deferred, open } from "./kit.js";

const View = ({ id, load }: { id: string; load: () => Promise<string> }) => <Loaded load={useLoad(id, load)}>{(text) => <p>{text}</p>}</Loaded>;

it("shows outlines, then the data", async () => {
  const answer = deferred<string>();
  render(<View id="30" load={() => answer.promise} />);
  expect(screen.getByText("Loading…")).toBeInTheDocument();
  await answer.resolve("thirty");
  expect(screen.getByText("thirty")).toBeInTheDocument();
  expect(screen.queryByText("Loading…")).not.toBeInTheDocument();
});

it("keeps the old numbers, marked busy, and ignores a late answer", async () => {
  const [a, b, c] = [deferred<string>(), deferred<string>(), deferred<string>()];
  const { rerender, container } = render(<View id="a" load={() => a.promise} />);
  await a.resolve("first");
  rerender(<View id="b" load={() => b.promise} />);
  expect(screen.getByText("first")).toBeInTheDocument();
  expect(container.querySelector("[aria-busy=true]")).not.toBeNull();
  rerender(<View id="c" load={() => c.promise} />);
  await c.resolve("third");
  await b.resolve("second, too late");
  expect(screen.getByText("third")).toBeInTheDocument();
  expect(container.querySelector("[aria-busy=true]")).toBeNull();
});

it("leaving during a request is no error", async () => {
  const log = vi.spyOn(console, "error");
  const answer = deferred<string>();
  const { unmount } = render(<View id="a" load={() => answer.promise} />);
  unmount();
  await answer.reject(new ApiError("network", "", 0));
  expect(log).not.toHaveBeenCalled();
  log.mockRestore();
});

it("a failure replaces the old numbers and can be tried again", async () => {
  const load = vi.fn().mockRejectedValueOnce(new ApiError("network", "", 0)).mockResolvedValueOnce("works");
  render(<View id="a" load={load} />);
  expect(await screen.findByText(/did not answer/)).toBeInTheDocument();
  await userEvent.click(screen.getByRole("button", { name: "Try again" }));
  expect(await screen.findByText("works")).toBeInTheDocument();
});

it("unreadable data shows no number, and the way to Health", async () => {
  const load = () => Promise.reject(new ApiError("crawlward_database", "", 500));
  open(() => <View id="a" load={load} />);
  expect(await screen.findByText("Visit data could not be read.")).toBeInTheDocument();
  expect(document.querySelector(".cw-screen")!.textContent).not.toMatch(/\d/);
  expect(screen.getByRole("link", { name: "See Health" })).toHaveAttribute("href", expect.stringContaining("tab=health"));
});
