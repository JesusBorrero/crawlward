import { getSettings, setSettings } from "@wordpress/date";
import { expect, it, vi } from "vitest";
import { ago, formatDay, formatNumber, formatRatio, formatTime, periodText } from "../src/format.js";

it("formats for the site language", () => {
  expect(formatNumber(1240)).toBe("1,240");
  window.crawlwardAdmin.locale = "de-DE";
  expect(formatNumber(1240)).toBe("1.240");
  expect(formatRatio(4.92)).toBe("4,9");
});

it("falls back when WordPress uses a language code browsers do not know", () => {
  window.crawlwardAdmin.locale = "de-DE-formal";
  expect(formatNumber(1240)).toBe("1.240");
  window.crawlwardAdmin.locale = "???";
  expect(formatNumber(1240)).not.toBe("");
});

it.each([[4.92, "4.9"], [5, "5"], [9.96, "10"], [10.4, "10"], [413.33, "413"], [0.25, "0.3"], [0.01, "less than 0.1"]])("pages per visitor %s → %s", (ratio, text) => {
  expect(formatRatio(ratio)).toBe(text);
});

it("a day never shifts", () => {
  vi.stubEnv("TZ", "America/Los_Angeles");
  expect(new Date("2026-12-03").getDate()).toBe(2); // The trap: this is what a naive version would print.
  expect(formatDay("2026-12-03")).toBe("Dec 3");
  vi.unstubAllEnvs();
});

it("writes times as the site does, in its time zone", () => {
  const settings = getSettings();
  setSettings({ ...settings, formats: { ...settings.formats, datetime: "Y-m-d H:i" }, timezone: { ...settings.timezone, offset: "9", string: "Asia/Tokyo" } });
  expect(formatTime(Date.UTC(2026, 11, 12, 20, 30) / 1000)).toBe("2026-12-13 05:30");
  setSettings(settings);
});

it("says how long ago", () => {
  const now = 1_765_512_000;
  expect(ago(now - 20, now)).toBe("just now");
  expect(ago(now + 30, now)).toBe("just now");
  expect(ago(now - 120, now)).toBe("2 minutes ago");
  expect(ago(now - 7200, now)).toBe("2 hours ago");
  expect(ago(now - 3 * 86400, now)).toBe("3 days ago");
});

it("names the period it really covers", () => {
  expect(periodText({ from: "2026-11-13", to: "2026-12-12" }, 30)).toBe("in the last 30 days");
  expect(periodText({ from: "2026-12-06", to: "2026-12-12" }, 7)).toBe("in the last 7 days");
  expect(periodText({ from: "2026-12-03", to: "2026-12-12" }, 30)).toBe("since Dec 3");
});
