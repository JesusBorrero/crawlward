import { screen } from "@testing-library/react";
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
          setEnforcement({ on: true, dormant_rules: false });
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
