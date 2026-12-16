import { AGENT, demo, expect, login, open, test, visit } from "./helpers.js";

test("a new site: setup in three steps, then blocking works", async ({ page, baseURL }) => {
  demo("new");
  await login(page);
  await open(page, "bots");
  await expect(page.getByRole("heading", { name: "Can we see every bot visit?" })).toBeVisible();
  // Whether a local site can visit itself depends on Docker; both are a result.
  await expect(page.getByText(/^Bot visits reach us\.$|^We could not test this/)).toBeVisible({ timeout: 45_000 });
  expect(await visit(baseURL, AGENT.GPTBot)).toBe(200);

  await page.getByRole("button", { name: "Continue" }).click();
  await expect(page.getByRole("radio", { name: "Balanced" })).toBeChecked();
  await page.getByRole("button", { name: "Apply Balanced" }).click();
  await expect(page.getByRole("heading", { name: "A few extras" })).toBeFocused();
  await page.getByRole("button", { name: "Finish" }).click();

  await expect(page.getByRole("status").getByText("You're set.")).toBeVisible();
  await expect(page.getByText("Blocking is on")).toBeVisible();
  expect(await visit(baseURL, AGENT.GPTBot)).toBe(403);
  expect(await visit(baseURL, AGENT.browser)).toBe(200);

  await open(page, "rules");
  await expect(page.getByRole("heading", { name: "Rules by purpose" })).toBeVisible();
});
