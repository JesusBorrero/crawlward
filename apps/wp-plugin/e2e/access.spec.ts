import { AxeBuilder } from "@axe-core/playwright";
import type { Locator, Page } from "@playwright/test";
import { demo, expect, HEADING, login, open, TABS, test } from "./helpers.js";

test.beforeEach(({ page }) => login(page));

/** Serious problems for people who use a screen reader or a keyboard, or see little; only on our part of the page. */
async function inspect(page: Page, where: string) {
  const { violations } = await new AxeBuilder({ page }).include(where).analyze();
  const found = violations.filter(({ impact }) => impact === "serious" || impact === "critical");
  expect(found.map(({ id, nodes }) => `${id}: ${nodes.map((node) => node.html).join(" | ")}`)).toEqual([]);
}

/** Presses Tab until `target` has the focus; the focus has to be visible all the way. */
async function tabTo(page: Page, target: Locator, most = 80) {
  for (let i = 0; i < most; i++) {
    if (await target.evaluate((element) => element === document.activeElement)) return;
    await page.keyboard.press("Tab");
    const unmarked = await page.evaluate(() => {
      const element = document.activeElement as HTMLElement | null;
      if (!element?.closest("#crawlward-admin, .components-modal__frame")) return null;
      const seen = [element, element.nextElementSibling, element.parentElement, element.closest("label, .components-toggle-control, .components-form-toggle, .components-combobox-control__suggestions-container")]
        .filter((e): e is Element => e !== null)
        .some((e) => {
          const style = getComputedStyle(e);
          return (style.outlineStyle !== "none" && style.outlineWidth !== "0px") || style.boxShadow !== "none";
        });
      return seen ? null : element.outerHTML;
    });
    expect(unmarked, "the focus cannot be seen").toBeNull();
  }
  throw new Error(`Tab does not reach ${target}`);
}

test("no serious accessibility problem on any tab, in a dialog, or in setup", async ({ page }) => {
  demo("busy");
  for (const tab of TABS) {
    await open(page, tab);
    await expect(page.getByRole("heading", { name: HEADING[tab] }).first()).toBeVisible();
    await inspect(page, "#crawlward-admin");
  }
  await open(page, "settings");
  await page.getByRole("combobox", { name: "Keep single visits for" }).selectOption("7");
  await expect(page.getByRole("dialog")).toBeVisible();
  await inspect(page, ".components-modal__frame");

  demo("problems");
  for (const tab of ["overview", "health"] as const) {
    await open(page, tab);
    await expect(page.getByRole("heading", { name: HEADING[tab] }).first()).toBeVisible();
    await inspect(page, "#crawlward-admin");
  }

  demo("new");
  await open(page);
  await expect(page.getByRole("heading", { name: "Can we see every bot visit?" })).toBeVisible();
  await inspect(page, "#crawlward-admin");
  await page.getByRole("button", { name: "Continue" }).click();
  await inspect(page, "#crawlward-admin");
  await page.getByRole("button", { name: "Apply Balanced" }).click();
  await expect(page.getByRole("heading", { name: "A few extras" })).toBeVisible();
  await inspect(page, "#crawlward-admin");
});

/** What sticks out to the side, if anything. Tables and text boxes may scroll on their own. */
const tooWide = (page: Page) =>
  page.evaluate(() => {
    const { scrollWidth, clientWidth } = document.documentElement;
    if (scrollWidth <= clientWidth) return [];
    return [...document.querySelectorAll("#crawlward-admin *")].filter((e) => e.getBoundingClientRect().right > clientWidth + 1 || e.getBoundingClientRect().left < -1).map((e) => e.outerHTML.slice(0, 120));
  });

for (const direction of ["ltr", "rtl"]) {
  test(`${direction}: nothing scrolls sideways on a phone`, async ({ page }) => {
    demo("busy");
    await page.setViewportSize({ width: 375, height: 800 });
    for (const tab of TABS) {
      await open(page, tab);
      await expect(page.getByRole("heading", { name: HEADING[tab] }).first()).toBeVisible();
      if (direction === "rtl") {
        await page.evaluate(async () => {
          document.documentElement.dir = "rtl";
          document.body.classList.add("rtl");
          const style = document.querySelector<HTMLLinkElement>('link[href*="build/index.css"]')!;
          const loaded = new Promise((resolve) => style.addEventListener("load", resolve, { once: true }));
          style.href = style.href.replace("index.css", "index-rtl.css");
          await loaded;
        });
      }
      expect(await tooWide(page), tab).toEqual([]);
    }
  });
}

test("setup and a changed rule with the keyboard only", async ({ page }) => {
  demo("new");
  await open(page);
  const button = (name: string) => page.getByRole("button", { name, exact: true });
  await expect(page.getByRole("heading", { name: "Can we see every bot visit?" })).toBeVisible();
  await tabTo(page, button("Continue"));
  await page.keyboard.press("Enter");
  await tabTo(page, page.getByRole("radio", { name: "Balanced" }));
  await page.keyboard.press("ArrowDown");
  await expect(page.getByRole("radio", { name: "Strict" })).toBeChecked();
  await tabTo(page, button("Apply Strict"));
  await page.keyboard.press("Enter");
  await expect(page.getByRole("heading", { name: "A few extras" })).toBeFocused();
  await tabTo(page, button("Finish"));
  await page.keyboard.press("Enter");
  await expect(page.getByText("Blocking is on")).toBeVisible();

  await tabTo(page, page.getByRole("navigation", { name: "Crawlward screens" }).getByRole("link", { name: "Rules" }));
  await page.keyboard.press("Enter");
  await expect(page.getByRole("heading", { name: "Rules by purpose" })).toBeVisible();
  await tabTo(page, button("Allow AI search"));
  await page.keyboard.press("Space");
  await tabTo(page, button("Save rules"));
  await page.keyboard.press("Enter");
  await expect(page.getByRole("status").getByText("Your rules are saved.")).toBeVisible();
});
