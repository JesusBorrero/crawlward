import { readFile } from "node:fs/promises";
import { wp } from "../scripts/demo.mjs";
import { demo, expect, HEADING, login, open, TABS, test } from "./helpers.js";

const config = process.env.CRAWLWARD_CONFIG ? { config: process.env.CRAWLWARD_CONFIG } : {};
test.beforeEach(({ page }) => login(page));

for (const scenario of ["busy", "first-week", "problems"]) {
  test(`every tab opens with the data "${scenario}"`, async ({ page }) => {
    demo(scenario);
    for (const tab of TABS) {
      await open(page, tab);
      await expect(page.getByRole("heading", { name: HEADING[tab] }).first()).toBeVisible();
    }
  });
}

test("a new site without any visit: every tab opens after Skip", async ({ page }) => {
  demo("new");
  await open(page);
  await page.getByRole("button", { name: "Skip setup" }).click();
  await expect(page.getByRole("heading", { name: "No AI bot has visited yet." })).toBeVisible();
  for (const tab of TABS.slice(1)) {
    await page.getByRole("navigation", { name: "Crawlward screens" }).getByRole("link", { name: tab, exact: false }).click();
    await expect(page.locator("#crawlward-admin .cw-card, #crawlward-admin .cw-empty").first()).toBeVisible();
    await expect(page.locator(".cw-error")).toHaveCount(0);
  }
});

test("the first thing said is the verdict; reload and Back keep the place", async ({ page }) => {
  demo("busy");
  await open(page);
  const verdict = page.getByRole("heading", { name: "OpenAI read 1,240 pages and sent you 3 visitors." });
  await expect(verdict).toBeVisible();
  const tabs = page.getByRole("navigation", { name: "Crawlward screens" });
  await page.getByRole("link", { name: "7 days" }).click();
  await expect(page).toHaveURL(/days=7/);
  await tabs.getByRole("link", { name: "Bots" }).click();
  await expect(page).toHaveURL(/tab=bots.*days=7/);
  await page.reload();
  await expect(tabs.getByRole("link", { name: "Bots" })).toHaveAttribute("aria-current", "page");
  await expect(page.getByRole("link", { name: "7 days" })).toHaveAttribute("aria-current", "true");
  await page.goBack();
  await expect(tabs.getByRole("link", { name: "Overview" })).toHaveAttribute("aria-current", "page");
  await page.goBack();
  await expect(verdict).toBeVisible();
});

test("notices of WordPress and other plugins stay above our page", async ({ page }) => {
  demo("busy");
  // As a plugin prints it: at the top of the page, before WordPress moves it.
  await page.route("**/wp-admin/admin.php?page=crawlward", async (route) => {
    const answer = await route.fetch();
    await route.fulfill({ response: answer, body: (await answer.text()).replace('<div class="wrap">', '<div class="notice notice-info"><p>Another plugin</p></div><div class="wrap">') });
  });
  await open(page);
  await expect(page.getByRole("heading", { name: HEADING.overview })).toBeVisible();
  await expect(page.getByText("Another plugin")).toBeVisible();
  await expect(page.locator("#crawlward-admin .notice")).toHaveCount(0);
  await expect(page.locator(".wrap > .notice")).not.toHaveCount(0);
});

for (const permalinks of ["pretty", "plain"]) {
  test(`${permalinks} permalinks: the screens load and a CSV can be downloaded`, async ({ page }) => {
    demo("busy");
    const before = wp(["option", "get", "permalink_structure"], config).out.split(/\r?\n/).pop() ?? "";
    const structure = (value: string) => wp(["option", "update", "permalink_structure", `"${value}"`], config);
    try {
      structure(permalinks === "plain" ? "" : "/%postname%/");
      wp(["rewrite", "flush", "--hard"], config);
      await open(page);
      await expect(page.getByRole("heading", { name: /^OpenAI read/ })).toBeVisible();
      await open(page, "settings");
      const started = page.waitForEvent("download");
      await page.getByRole("button", { name: "Bots (CSV)" }).click();
      const file = await started;
      expect(file.suggestedFilename()).toMatch(/^crawlward-bots-.*\.csv$/);
      expect((await readFile(await file.path(), "utf8")).startsWith("﻿day,bot_id,bot,")).toBe(true);
    } finally {
      structure(before);
      wp(["rewrite", "flush", "--hard"], config);
    }
  });
}

test("settings: a feedback link to the WordPress.org forum", async ({ page }) => {
  await open(page, "settings");
  await expect(page.getByRole("link", { name: /Send feedback/ })).toHaveAttribute("href", "https://wordpress.org/support/plugin/crawlward/");
});

test("usage ping: see what is sent, before and after switching it on", async ({ page }) => {
  demo("busy");
  await open(page, "settings");
  const toggle = page.getByRole("button", { name: "See what is sent" });
  await toggle.click();
  await expect(page.getByRole("button", { name: "Hide what is sent" })).toHaveAttribute("aria-expanded", "true");
  const report = page.locator(".cw-ping pre");
  await expect(report).toContainText('"blocking"');
  await expect(page.getByText("The number is an example; a new one is made when you switch this on.")).toBeVisible();
  const example = JSON.parse(await report.innerText()).install_id;

  await page.getByRole("checkbox", { name: "Send anonymous usage numbers" }).click();
  await expect(page.getByText("Not sent yet.")).toBeVisible();
  await expect(page.getByText(/The number is an example/)).toHaveCount(0);
  // The report stays open, so the change of number is visible.
  const real = JSON.parse(await report.innerText()).install_id;
  expect(real).toMatch(/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/);
  expect(real).not.toBe(example);

  await page.getByRole("checkbox", { name: "Send anonymous usage numbers" }).click();
  await expect(page.getByText("Not sent yet.")).toHaveCount(0);
  await expect(page.getByText("The number is an example; a new one is made when you switch this on.")).toBeVisible();
});

test("the weekly email: where it goes, when it comes, and a test that says what happened", async ({ page }) => {
  demo("busy");
  await open(page, "settings");
  await expect(page.getByText(/Goes to .+@.+\./)).toBeVisible();
  await expect(page.getByText(/Next email/)).toHaveCount(0);
  await page.getByRole("checkbox", { name: "Weekly email" }).click();
  await expect(page.getByText(/Next email: /)).toBeVisible();
  // The test site has no mail server, so either answer is right; none at all is not.
  await page.getByRole("button", { name: "Send a test email" }).click();
  await expect(page.getByText(/Last email: |The last email could not be sent .*Technical reason: ./)).toBeVisible({ timeout: 30_000 });
  await page.getByRole("link", { name: "Change the address" }).click();
  await expect(page).toHaveURL(/options-general\.php/);
});
