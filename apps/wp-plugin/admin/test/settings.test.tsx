import type { SettingsResponse } from "@crawlward/shared";
import { screen, waitFor, within } from "@testing-library/react";
import { expect, it, vi } from "vitest";
import { api, ApiError } from "../src/api.js";
import { Settings } from "../src/screens/Settings.js";
import { open } from "./kit.js";
import { sample } from "./samples.js";

async function show(change?: (s: SettingsResponse) => void) {
  const settings = sample("settings", change);
  vi.spyOn(api, "settings").mockResolvedValue(settings);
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
  const { user } = await show();
  const link = () => new URL(screen.getByRole("link", { name: "Bots (CSV)" }).getAttribute("href")!);
  expect(link().pathname).toMatch(/\/export\/bots$/);
  expect(link().searchParams.has("from")).toBe(false);
  await user.type(screen.getByLabelText("From"), "2026-12-01");
  await user.type(screen.getByLabelText("To"), "2026-12-10");
  expect(link().searchParams.get("from")).toBe("2026-12-01");
  expect(link().searchParams.get("to")).toBe("2026-12-10");
});

it("reversed days are refused before any request", async () => {
  const { user } = await show();
  await user.type(screen.getByLabelText("From"), "2026-12-10");
  await user.type(screen.getByLabelText("To"), "2026-12-01");
  expect(screen.getByRole("alert")).toHaveTextContent("The first day is after the last one.");
  expect(screen.queryByRole("link", { name: "Bots (CSV)" })).not.toBeInTheDocument();
});

it("runs setup again", async () => {
  await show();
  expect(screen.getByRole("link", { name: "Run setup again" })).toHaveAttribute("href", expect.stringContaining("view=setup"));
});
