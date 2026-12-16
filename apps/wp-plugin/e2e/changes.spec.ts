import { AGENT, demo, expect, login, open, test, visit } from "./helpers.js";

test.beforeEach(async ({ page }) => {
  await login(page);
});

test("a suggestion from the first screen works at once, and pausing undoes it", async ({ page, baseURL }) => {
  demo("busy");
  await open(page);
  await page.getByRole("button", { name: "Block OpenAI training" }).click();
  await expect(page.getByText("Blocking is on")).toBeVisible();
  expect(await visit(baseURL, AGENT.GPTBot)).toBe(403);
  expect(await visit(baseURL, AGENT.OAISearchBot)).toBe(200);
  expect(await visit(baseURL, AGENT.ClaudeBot)).toBe(200);
  await open(page, "rules");
  await page.getByRole("button", { name: "Pause blocking" }).click();
  await expect(page.getByText("Only watching, nothing is blocked")).toBeVisible();
  expect(await visit(baseURL, AGENT.GPTBot)).toBe(200);
});

test("a changed rule is there after a reload", async ({ page, baseURL }) => {
  demo("blocking");
  await open(page, "rules");
  const blocked = page.getByRole("button", { name: "Block AI search" });
  await blocked.click();
  await page.getByRole("button", { name: "Save rules" }).click();
  await expect(page.getByRole("status").getByText("Your rules are saved.")).toBeVisible();
  expect(await visit(baseURL, AGENT.OAISearchBot)).toBe(403);
  await page.reload();
  await expect(blocked).toHaveAttribute("aria-pressed", "true");
});

test.describe("search engines", () => {
  test.use({ allow: [[/409/], { scope: "test" }] });
  test("blocking one asks; Cancel changes nothing", async ({ page }) => {
    demo("blocking");
    const block = page.getByRole("button", { name: "Block Googlebot", exact: true });
    await open(page, "bots", "&bot=googlebot");
    await block.click();
    const dialog = page.getByRole("dialog");
    await expect(dialog).toContainText("can remove your site");
    await dialog.getByRole("button", { name: "Cancel" }).click();
    await expect(dialog).toBeHidden();
    await page.reload();
    await expect(block).toHaveAttribute("aria-pressed", "false");
    await block.click();
    await dialog.getByRole("button", { name: "Block Googlebot anyway" }).click();
    await expect(dialog).toBeHidden();
    await page.reload();
    await expect(block).toHaveAttribute("aria-pressed", "true");
  });
});

test("a setting survives a reload", async ({ page }) => {
  demo("busy");
  await open(page, "settings");
  const email = page.getByRole("checkbox", { name: "Weekly email" });
  await expect(email).not.toBeChecked();
  await email.click();
  await expect(page.getByRole("status").getByText("Saved.")).toBeVisible();
  await page.reload();
  await expect(email).toBeChecked();
});
