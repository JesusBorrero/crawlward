import type { SettingsResponse } from "@crawlward/shared";
import { screen, waitFor, within } from "@testing-library/react";
import { expect, it, vi } from "vitest";
import { api, ApiError } from "../src/api.js";
import * as copy from "../src/logic/copy.js";
import { Settings } from "../src/screens/Settings.js";
import { deferred, open } from "./kit.js";
import { sample } from "./samples.js";

async function show(change?: (s: SettingsResponse) => void) {
  const settings = sample("settings", change);
  vi.spyOn(api, "settings").mockResolvedValue(settings);
  vi.spyOn(api, "email").mockResolvedValue(sample("email"));
  vi.spyOn(api, "usagePing").mockResolvedValue(sample("usage-ping"));
  const save = vi.spyOn(api, "saveSettings").mockImplementation(async (patch) => ({ ...sample("settings-saved"), settings: { ...settings, ...patch } as SettingsResponse }));
  const result = open({ settings: Settings }, "&tab=settings");
  await screen.findByRole("region", { name: "Download your data" });
  return { ...result, save };
}

it.each([
  ["Weekly email", { email_enabled: true }],
  ["Count visitors from AI companies", { referral_tracking: false }],
  ["Keep the bot list up to date", { registry_sync: false }],
  ["Send anonymous usage numbers", { usage_ping: true }],
])("%s saves only itself", async (name, patch) => {
  const { user, save } = await show();
  const toggle = screen.getByRole("checkbox", { name });
  const before = (toggle as HTMLInputElement).checked;
  await user.click(toggle);
  expect(save).toHaveBeenCalledWith(patch);
  await waitFor(() => expect((screen.getByRole("checkbox", { name }) as HTMLInputElement).checked).toBe(!before));
  expect(screen.getByRole("status")).toHaveTextContent("Saved.");
});

it("invites feedback on the WordPress.org forum, in a new tab", async () => {
  await show();
  const link = screen.getByRole("link", { name: /Send feedback/ });
  expect(link).toHaveAttribute("href", "https://wordpress.org/support/plugin/crawlward/");
  expect(link).toHaveAttribute("target", "_blank");
  expect(link.getAttribute("rel")?.split(" ")).toEqual(expect.arrayContaining(["noopener", "noreferrer"]));
});

it("a switch goes back when saving fails", async () => {
  const { user, save } = await show();
  save.mockRejectedValueOnce(new ApiError("crawlward_not_saved", "", 500));
  await user.click(screen.getByRole("checkbox", { name: "Weekly email" }));
  expect(await screen.findByRole("alert")).toHaveTextContent("WordPress did not keep the change.");
  expect(screen.getByRole("checkbox", { name: "Weekly email" })).not.toBeChecked();
});

it("says what the usage numbers are, and what is never sent", async () => {
  await show();
  expect(screen.getByText(/Never your site's address/)).toBeInTheDocument();
});

it("keeps a stored number of days that is not one of ours", async () => {
  await show((s) => (s.retention_days = 45));
  const select = screen.getByRole("combobox", { name: "Keep single visits for" });
  expect(select).toHaveValue("45");
  expect(within(select).getAllByRole("option").map((option) => option.textContent)).toEqual(["7 days", "14 days", "30 days", "45 days", "60 days", "90 days"]);
});

it("a shorter time deletes for good, so it asks; a longer one does not", async () => {
  const { user, save } = await show();
  const select = () => screen.getByRole("combobox", { name: "Keep single visits for" });
  await user.selectOptions(select(), "7");
  const dialog = await screen.findByRole("dialog");
  expect(dialog).toHaveTextContent("for good");
  await user.click(within(dialog).getByRole("button", { name: "Cancel" }));
  expect(save).not.toHaveBeenCalled();
  expect(select()).toHaveValue("30");
  await user.selectOptions(select(), "90");
  expect(save).toHaveBeenCalledWith({ retention_days: 90 });
});

it("downloads: everything, or from one day to another", async () => {
  const saved = vi.spyOn(copy, "saveFile").mockImplementation(() => {});
  const fetch = vi.spyOn(window, "fetch").mockImplementation(async () => new Response("day", { headers: { "content-disposition": 'attachment; filename="crawlward-bots-2026-12-12.csv"' } }));
  const { user } = await show();
  const asked = () => new URL(fetch.mock.lastCall![0] as string);
  await user.click(screen.getByRole("button", { name: "Bots (CSV)" }));
  await waitFor(() => expect(saved).toHaveBeenCalledWith(expect.any(Blob), "crawlward-bots-2026-12-12.csv"));
  expect(asked().pathname).toMatch(/\/export\/bots$/);
  expect(asked().searchParams.has("from")).toBe(false);
  await user.type(screen.getByLabelText("From"), "2025-12-01");
  await user.type(screen.getByLabelText("To"), "2025-12-10");
  await user.click(screen.getByRole("button", { name: "Bots (CSV)" }));
  await waitFor(() => expect(fetch).toHaveBeenCalledTimes(2));
  expect(asked().searchParams.get("from")).toBe("2025-12-01");
  expect(asked().searchParams.get("to")).toBe("2025-12-10");
});

it("reversed days are refused before any request", async () => {
  const { user } = await show();
  await user.type(screen.getByLabelText("From"), "2026-12-10");
  await user.type(screen.getByLabelText("To"), "2026-12-01");
  expect(screen.getByRole("alert")).toHaveTextContent("The first day is after the last one.");
  expect(screen.queryByRole("button", { name: "Bots (CSV)" })).not.toBeInTheDocument();
});

it("runs setup again", async () => {
  await show();
  expect(screen.getByRole("link", { name: "Run setup again" })).toHaveAttribute("href", expect.stringContaining("view=setup"));
});

it("two quick changes are saved one after the other", async () => {
  const { user, save } = await show();
  const first = deferred<Awaited<ReturnType<typeof api.saveSettings>>>();
  save.mockReturnValueOnce(first.promise);
  await user.click(screen.getByRole("checkbox", { name: "Weekly email" }));
  await user.click(screen.getByRole("checkbox", { name: "Send anonymous usage numbers" }));
  expect(save).toHaveBeenCalledTimes(1);
  await first.resolve(sample("settings-saved"));
  await waitFor(() => expect(save).toHaveBeenLastCalledWith({ usage_ping: true }));
});

it("a first day in the future is refused before any request", async () => {
  const { user } = await show();
  await user.type(screen.getByLabelText("From"), "2999-01-01");
  expect(screen.getByRole("alert")).toHaveTextContent("The first day is in the future.");
});

it("a download that fails says so here, and the page stays", async () => {
  const fetch = vi.spyOn(window, "fetch").mockResolvedValue(new Response(JSON.stringify({ code: "rest_cookie_invalid_nonce", message: "", data: { status: 403 } }), { status: 403 }));
  const { user } = await show();
  await user.click(screen.getByRole("button", { name: "Bots (CSV)" }));
  expect(await screen.findByText("Your session has ended.")).toBeInTheDocument();
  expect(fetch).toHaveBeenCalledTimes(1);
});
