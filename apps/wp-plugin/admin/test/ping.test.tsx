import type { SettingsResponse, UsagePingResponse } from "@crawlward/shared";
import { screen } from "@testing-library/react";
import { expect, it, vi } from "vitest";
import { api } from "../src/api.js";
import { formatTime } from "../src/format.js";
import { Settings } from "../src/screens/Settings.js";
import { open } from "./kit.js";
import { sample } from "./samples.js";

const TIME = 1765785600;

async function show(change: (ping: UsagePingResponse) => void, on = true) {
  const settings = sample("settings", (s) => (s.usage_ping = on));
  vi.spyOn(api, "settings").mockResolvedValue(settings);
  vi.spyOn(api, "email").mockResolvedValue(sample("email"));
  vi.spyOn(api, "saveSettings").mockImplementation(async (patch) => ({
    ...sample("settings-saved"),
    settings: { ...settings, ...patch } as SettingsResponse,
  }));
  vi.spyOn(api, "usagePing").mockResolvedValue(
    sample("usage-ping", (ping) => {
      Object.assign(ping, { on, example: !on });
      change(ping);
    }),
  );
  const result = open({ settings: Settings }, "&tab=settings");
  await screen.findByRole("button", { name: "See what is sent" });
  return result;
}

it("shows the exact report on request", async () => {
  const { user } = await show(() => {});
  expect(screen.queryByText(/"install_id"/)).not.toBeInTheDocument();
  await user.click(screen.getByRole("button", { name: "See what is sent" }));
  const shown = JSON.parse(screen.getByText(/"install_id"/).textContent ?? "");
  expect(shown).toEqual(sample("usage-ping").payload);
  expect(screen.getByRole("button", { name: "Hide what is sent" })).toHaveAttribute(
    "aria-expanded",
    "true",
  );
});

it("says when the last report went", async () => {
  await show((ping) => (ping.last = { time: TIME, ok: true, error: null }));
  expect(screen.getByText(`Last sent: ${formatTime(TIME)}`)).toBeInTheDocument();
});

it("says why the last report could not be sent", async () => {
  await show((ping) => (ping.last = { time: TIME, ok: false, error: "HTTP 500" }));
  expect(screen.getByText(/The last report could not be sent/)).toHaveTextContent(
    `The last report could not be sent (${formatTime(TIME)}). Technical reason: HTTP 500`,
  );
});

it("on, but the site's number could not be saved", async () => {
  const { user } = await show((ping) => Object.assign(ping, { example: true, error: "id_not_stored" }));
  expect(screen.getByText("Could not save the site's number, so no report is sent. We try again every day.")).toBeInTheDocument();
  await user.click(screen.getByRole("button", { name: "See what is sent" }));
  expect(screen.queryByText(/when you switch this on/)).not.toBeInTheDocument();
});

it("while off: an example, and no last line", async () => {
  const { user } = await show(() => {}, false);
  expect(screen.queryByText("Not sent yet.")).not.toBeInTheDocument();
  await user.click(screen.getByRole("button", { name: "See what is sent" }));
  expect(
    screen.getByText("The number is an example; a new one is made when you switch this on."),
  ).toBeInTheDocument();
});

it("says when nothing could be sent right now", async () => {
  const { user } = await show((ping) => (ping.payload = null));
  await user.click(screen.getByRole("button", { name: "See what is sent" }));
  expect(
    screen.getByText("The numbers can't be read right now, so nothing would be sent."),
  ).toBeInTheDocument();
});
