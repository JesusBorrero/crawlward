import { createEvent, fireEvent, screen, waitFor } from "@testing-library/react";
import { expect, it, vi } from "vitest";
import { Link, parseRoute, routeUrl, useLeaveGuard, useRoute } from "../src/app/route.js";
import { useShared } from "../src/app/shared.js";
import { open } from "./kit.js";

const route = (query: string) => parseRoute(`?page=crawlward${query}`);

it("reads the address", () => {
  expect(route("")).toEqual({ tab: "overview", days: 30, bot: null, setup: false });
  expect(route("&tab=bots&bot=gptbot&days=7")).toEqual({ tab: "bots", days: 7, bot: "gptbot", setup: false });
  expect(route("&tab=nonsense&days=14")).toEqual({ tab: "overview", days: 30, bot: null, setup: false });
  expect(route("&tab=rules&bot=gptbot").bot).toBeNull();
  expect(route("&view=setup").setup).toBe(true);
});

it("writes it back", () => {
  for (const query of ["", "&tab=bots&days=7&bot=gptbot", "&tab=health", "&view=setup"]) {
    expect(parseRoute(new URL(routeUrl(route(query)), "http://x").search)).toEqual(route(query));
  }
});

const Where = () => {
  const [{ tab, bot }] = useRoute();
  return <p data-testid="where">{`${tab} ${bot ?? ""}`}</p>;
};
const where = () => screen.getByTestId("where").textContent!.trim();

it("tabs are real links and Back works", async () => {
  const { user } = open(Where);
  const rules = screen.getByRole("link", { name: "Rules" });
  expect(rules).toHaveAttribute("href", expect.stringContaining("tab=rules"));
  await user.click(rules);
  expect(where()).toBe("rules");
  expect(window.location.search).toContain("tab=rules");
  expect(screen.getByRole("link", { name: "Rules" })).toHaveAttribute("aria-current", "page");
  window.history.back();
  await waitFor(() => expect(where()).toBe("overview"));
});

it("a click with Ctrl is left to the browser", () => {
  open(Where);
  const link = screen.getByRole("link", { name: "Rules" });
  const click = createEvent.click(link, { ctrlKey: true });
  window.addEventListener("click", (event) => event.preventDefault(), { once: true }); // jsdom cannot open a tab.
  fireEvent(link, click);
  expect(where()).toBe("overview");
});

it("another tab forgets the bot but keeps the period", async () => {
  const { user } = open(Where, "&tab=bots&bot=gptbot&days=7");
  expect(where()).toBe("bots gptbot");
  await user.click(screen.getByRole("link", { name: "Pages" }));
  expect(window.location.search).toBe("?page=crawlward&tab=pages&days=7");
});

it("asks before unsaved changes are lost, on a link and on Back", async () => {
  const Dirty = () => {
    useLeaveGuard(true);
    return <Link to={{ tab: "health" }}>go</Link>;
  };
  const { user } = open({ overview: Where, rules: Dirty, health: Where });
  await user.click(screen.getByRole("link", { name: "Rules" }));
  await user.click(screen.getByRole("link", { name: "go" }));
  expect(screen.getByRole("dialog")).toHaveTextContent("unsaved changes");
  await user.click(screen.getByRole("button", { name: "Stay here" }));
  expect(window.location.search).toContain("tab=rules");

  window.history.back();
  await screen.findByRole("dialog");
  expect(window.location.search).toContain("tab=rules");
  await user.click(screen.getByRole("button", { name: "Leave without saving" }));
  expect(where()).toBe("overview");
});

it("a link to where you already are does not ask", async () => {
  const Dirty = () => {
    useLeaveGuard(true);
    return <p>dirty</p>;
  };
  const { user } = open({ rules: Dirty }, "&tab=rules");
  await user.click(screen.getByRole("link", { name: "Rules" }));
  expect(screen.queryByRole("dialog")).not.toBeInTheDocument();
});

it("Back while a question is open answers it with no", async () => {
  const answered = vi.fn();
  const Asking = () => {
    const { confirm } = useShared();
    return <button onClick={async () => answered(await confirm({ title: "Sure?", body: "", confirmLabel: "Yes" }))}>ask</button>;
  };
  const { user } = open({ overview: Where, rules: Asking });
  await user.click(screen.getByRole("link", { name: "Rules" }));
  await user.click(screen.getByRole("button", { name: "ask" }));
  expect(screen.getByRole("dialog")).toBeInTheDocument();
  window.history.back();
  await waitFor(() => expect(answered).toHaveBeenCalledWith(false));
  expect(screen.queryByRole("dialog")).not.toBeInTheDocument();
});
