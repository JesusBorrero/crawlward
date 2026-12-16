import { act, screen } from "@testing-library/react";
import { useEffect } from "react";
import { expect, it, vi } from "vitest";
import { useShared } from "../src/app/shared.js";
import { open } from "./kit.js";

it("a screen that breaks leaves the others usable", async () => {
  const log = vi.spyOn(console, "error").mockImplementation(() => {});
  const { user } = open({
    bots: () => {
      throw new Error("broken");
    },
  }, "&tab=bots");
  expect(screen.getByText(/This screen could not be shown/)).toBeInTheDocument();
  await user.click(screen.getByRole("link", { name: "Pages" }));
  expect(screen.getByText("empty")).toBeInTheDocument();
  log.mockRestore();
});

it("setup comes first on every tab until it is finished", async () => {
  window.crawlwardAdmin.setupDone = false;
  const Setup = () => {
    const { finishSetup } = useShared();
    return <button onClick={finishSetup}>Finish</button>;
  };
  const { user } = open({ setup: Setup }, "&tab=bots");
  expect(screen.queryByRole("link", { name: "Rules" })).not.toBeInTheDocument();
  await user.click(screen.getByRole("button", { name: "Finish" }));
  expect(screen.getByText("empty")).toBeInTheDocument();
  expect(screen.getByRole("link", { name: "Overview" })).toHaveAttribute("aria-current", "page");
});

it("setup can be opened again, with the tabs still there", () => {
  open({ setup: () => <p>setup</p> }, "&view=setup");
  expect(screen.getByText("setup")).toBeInTheDocument();
  expect(screen.getByRole("link", { name: "Rules" })).toBeInTheDocument();
});

it("the header follows the blocking state, and messages are announced", async () => {
  const Screen = () => {
    const { setEnforcement, say } = useShared();
    return (
      <button
        onClick={() => {
          setEnforcement({ on: true, dormant_rules: false, allows_all: false });
          say("Done.");
        }}
      >
        Go
      </button>
    );
  };
  const { user } = open(Screen);
  expect(screen.getByText("Only watching, nothing is blocked")).toBeInTheDocument();
  await user.click(screen.getByRole("button", { name: "Go" }));
  expect(screen.getByText("Blocking is on")).toBeInTheDocument();
  expect(screen.getByRole("status")).toHaveTextContent("Done.");
});

it("blocking is on, but the rules block nothing: the header does not claim otherwise", () => {
  window.crawlwardAdmin.enforcement = { on: true, dormant_rules: false, allows_all: true };
  open(() => null);
  expect(screen.getByText("Your rules allow every bot")).toBeInTheDocument();
  expect(screen.queryByText("Blocking is on")).not.toBeInTheDocument();
});

it("the same message twice is announced twice", async () => {
  const Screen = () => {
    const { say } = useShared();
    return <button onClick={() => say("Saved.")}>Go</button>;
  };
  const { user } = open(Screen);
  await user.click(screen.getByRole("button", { name: "Go" }));
  const first = screen.getByText("Saved.");
  await user.click(screen.getByRole("button", { name: "Go" }));
  expect(first).not.toBeInTheDocument();
  expect(screen.getByText("Saved.")).toBeInTheDocument();
});

it("a message with a link stays until something else happens", () => {
  vi.useFakeTimers();
  try {
    const Screen = () => {
      const { say } = useShared();
      useEffect(() => say("Blocked.", { label: "See the rule", to: { tab: "rules" } }), [say]);
      return null;
    };
    open({ overview: Screen });
    act(() => vi.advanceTimersByTime(60_000));
    expect(screen.getByRole("link", { name: "See the rule" })).toBeInTheDocument();
  } finally {
    vi.useRealTimers();
  }
});
