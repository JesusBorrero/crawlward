import type { EmailResponse, SettingsResponse } from "@crawlward/shared";
import { screen, waitFor } from "@testing-library/react";
import { expect, it, vi } from "vitest";
import { api, ApiError } from "../src/api.js";
import { formatTime } from "../src/format.js";
import { Settings } from "../src/screens/Settings.js";
import { deferred, open } from "./kit.js";
import { sample } from "./samples.js";

const TIME = 1765785600;
const HANDED_OVER = "Test email handed over to your site's mail system.";
const testButton = () => screen.getByRole("button", { name: "Send a test email" });

async function show(change?: (email: EmailResponse) => void, on = false) {
  const settings = sample("settings", (s) => (s.email_enabled = on));
  vi.spyOn(api, "settings").mockResolvedValue(settings);
  vi.spyOn(api, "saveSettings").mockImplementation(async (patch) => ({ ...sample("settings-saved"), settings: { ...settings, ...patch } as SettingsResponse }));
  const load = vi.spyOn(api, "email").mockResolvedValue(sample("email", change));
  vi.spyOn(api, "usagePing").mockResolvedValue(sample("usage-ping"));
  const send = vi.spyOn(api, "testEmail").mockResolvedValue(sample("email-test"));
  const result = open({ settings: Settings }, "&tab=settings");
  await screen.findByRole("button", { name: "Send a test email" });
  return { ...result, load, send };
}

it("says where the email goes and where to change that", async () => {
  await show((email) => Object.assign(email, { last: null, next: null }));
  expect(screen.getByText(/Goes to anna@example\.test/)).toBeInTheDocument();
  expect(screen.getByRole("link", { name: "Change the address" })).toHaveAttribute("href", "http://site.test/wp-admin/options-general.php");
  expect(screen.getByText(/WordPress can only tell that it handed the email over\./)).toHaveTextContent("Nothing there? Look in the spam folder, or ask your host about email.");
  expect(screen.queryByText(/Last email/)).not.toBeInTheDocument();
  expect(screen.queryByText(/Next email/)).not.toBeInTheDocument();
});

it("says when the last one was sent and when the next one is planned", async () => {
  await show((email) => Object.assign(email, { last: { time: TIME, ok: true, error: null }, next: TIME + 604800 }), true);
  expect(screen.getByText(`Last email: ${formatTime(TIME)}`)).toBeInTheDocument();
  expect(screen.getByText(`Next email: ${formatTime(TIME + 604800)}`)).toBeInTheDocument();
});

it("says why the last one could not be sent", async () => {
  await show((email) => (email.last = { time: TIME, ok: false, error: "No route to host" }));
  expect(screen.getByText(/The last email could not be sent/)).toHaveTextContent(`The last email could not be sent (${formatTime(TIME)}). Technical reason: No route to host`);
  expect(screen.queryByRole("alert")).not.toBeInTheDocument();
});

it("sends one test at a time and says that it was handed over", async () => {
  const { user, send } = await show((email) => (email.last = null));
  const answer = deferred<Awaited<ReturnType<typeof api.testEmail>>>();
  send.mockReturnValueOnce(answer.promise);
  await user.click(testButton());
  expect(testButton()).toBeDisabled();
  await user.click(testButton());
  expect(send).toHaveBeenCalledTimes(1);
  await answer.resolve(sample("email-test", (email) => Object.assign(email, { ok: true, last: { time: TIME, ok: true, error: null } })));
  expect(screen.getByRole("status")).toHaveTextContent(HANDED_OVER);
  expect(screen.getByText(`Last email: ${formatTime(TIME)}`)).toBeInTheDocument();
  expect(testButton()).toBeEnabled();
});

it("a test WordPress refused is a failure, not a success", async () => {
  const { user, send } = await show((email) => (email.last = null));
  send.mockResolvedValueOnce(sample("email-test", (email) => Object.assign(email, { ok: false, last: { time: TIME, ok: false, error: "No route to host" } })));
  await user.click(testButton());
  expect(await screen.findByRole("alert")).toHaveTextContent("The last email could not be sent");
  expect(screen.getByRole("alert")).toHaveTextContent("Technical reason: No route to host");
  expect(screen.getByRole("status")).not.toHaveTextContent(HANDED_OVER);
});

it("without a reason it says that WordPress gave none", async () => {
  await show((email) => (email.last = { time: TIME, ok: false, error: "" }));
  expect(screen.getByText(/The last email could not be sent/)).toHaveTextContent("WordPress gave no reason.");
});

it("switching on while a test is on its way keeps the next email on the screen", async () => {
  const { user, load, send } = await show((email) => Object.assign(email, { last: null, next: null }));
  const answer = deferred<Awaited<ReturnType<typeof api.testEmail>>>();
  send.mockReturnValueOnce(answer.promise);
  await user.click(testButton());
  load.mockResolvedValue(sample("email", (email) => Object.assign(email, { last: null, next: TIME })));
  await user.click(screen.getByRole("checkbox", { name: "Weekly email" }));
  await screen.findByText(`Next email: ${formatTime(TIME)}`);
  // This request began before the switch: it knows of no next email.
  await answer.resolve(sample("email-test", (email) => Object.assign(email, { ok: true, last: { time: TIME, ok: true, error: null }, next: null })));
  expect(screen.getByText(`Last email: ${formatTime(TIME)}`)).toBeInTheDocument();
  expect(screen.getByText(`Next email: ${formatTime(TIME)}`)).toBeInTheDocument();
});

it("without an answer the block stays and says so", async () => {
  const { user, send } = await show();
  send.mockRejectedValueOnce(new ApiError("network", "", 0));
  await user.click(testButton());
  expect(await screen.findByRole("alert")).toBeInTheDocument();
  expect(screen.getByText(/Goes to anna@example\.test/)).toBeInTheDocument();
  expect(testButton()).toBeEnabled();
});

it("asks again when the weekly email is switched on", async () => {
  const { user, load } = await show((email) => (email.next = null));
  load.mockResolvedValue(sample("email", (email) => (email.next = TIME)));
  await user.click(screen.getByRole("checkbox", { name: "Weekly email" }));
  expect(await screen.findByText(`Next email: ${formatTime(TIME)}`)).toBeInTheDocument();
  expect(load).toHaveBeenCalledTimes(2);
});

it("the other settings work when this part can't be loaded", async () => {
  vi.spyOn(api, "settings").mockResolvedValue(sample("settings"));
  vi.spyOn(api, "email").mockRejectedValue(new ApiError("network", "", 0));
  open({ settings: Settings }, "&tab=settings");
  expect(await screen.findByRole("alert")).toBeInTheDocument();
  expect(screen.getByRole("checkbox", { name: "Weekly email" })).toBeEnabled();
  await waitFor(() => expect(screen.getByRole("region", { name: "Download your data" })).toBeInTheDocument());
});
