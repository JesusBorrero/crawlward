import { test as base, expect, request } from "@playwright/test";
import type { Page } from "@playwright/test";
import { demo as write } from "../scripts/demo.mjs";

export { expect };
export type Tab = "overview" | "companies" | "bots" | "pages" | "rules" | "health" | "settings";
export const TABS: Tab[] = ["overview", "companies", "bots", "pages", "rules", "health", "settings"];
/** A heading every tab shows with data. */
export const HEADING: Record<Tab, string | RegExp> = {
  overview: /read [\d,]+ pages/,
  companies: "What does each company do here?",
  bots: "Which bots visit you?",
  pages: "Most read by AI bots",
  rules: "Rules by purpose",
  health: "Seeing every visit",
  settings: "Download your data",
};

/** Fills the site with made-up data. */
export const demo = (scenario: string) => write(scenario, process.env.CRAWLWARD_CONFIG ? { config: process.env.CRAWLWARD_CONFIG } : {});

/** Signs in with wp-env's own account of the local test site. */
export async function login(page: Page) {
  await page.goto("/wp-login.php");
  // wp-login.php moves the cursor to the username 200 ms after it loads: typing before that can fill the wrong box.
  await expect(page.locator("#user_login")).toBeFocused();
  await page.locator("#user_login").fill("admin");
  await page.locator("#user_pass").fill("password");
  await page.locator("#wp-submit").click();
  await page.waitForURL(/wp-admin/);
}

export async function open(page: Page, tab: Tab | "setup" = "overview", query = "") {
  await page.goto(`/wp-admin/admin.php?page=crawlward${tab === "overview" || tab === "setup" ? "" : `&tab=${tab}`}${query}`);
}

export const AGENT = {
  GPTBot: "Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; GPTBot/1.2; +https://openai.com/gptbot)",
  ClaudeBot: "Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; ClaudeBot/1.0; +claudebot@anthropic.com)",
  OAISearchBot: "Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; OAI-SearchBot/1.0; +https://openai.com/searchbot)",
  browser: "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36",
};

/** What the home page answers to somebody who is not signed in. */
export async function visit(baseURL: string | undefined, userAgent: string): Promise<number> {
  const visitor = await request.newContext({ userAgent });
  const answer = await visitor.get(`${baseURL}/`, { maxRedirects: 0 });
  await visitor.dispose();
  return answer.status();
}

/** Fails a test on any error in the console, on the page, or in an answer of our API. `allow` names the expected ones. */
export const test = base.extend<{ allow: RegExp[]; problems: string[] }>({
  allow: [[], { option: true }],
  problems: [
    async ({ page, allow }, use) => {
      const problems: string[] = [];
      const add = (text: string) => {
        if (!allow.some((expected) => expected.test(text))) problems.push(text);
      };
      page.on("pageerror", (error) => add(`page: ${error.message}`));
      page.on("console", (message) => {
        if (message.type() === "error") add(`console: ${message.text()} (${message.location().url})`);
      });
      page.on("response", (response) => {
        if (response.status() >= 400 && decodeURIComponent(response.url()).includes("/crawlward/v1")) add(`answer: ${response.status()} ${response.url()}`);
      });
      page.on("requestfailed", (failed) => {
        const reason = failed.failure()?.errorText ?? "";
        if (failed.url().includes("crawlward") && !reason.includes("ERR_ABORTED")) add(`request: ${reason} ${failed.url()}`);
      });
      await use(problems);
      expect(problems).toEqual([]);
    },
    { auto: true },
  ],
});
