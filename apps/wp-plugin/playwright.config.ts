import { defineConfig } from "@playwright/test";

/** Run through `node scripts/wp.mjs ui`, which builds the plugin and starts the site. */
export default defineConfig({
  testDir: "e2e",
  workers: 1, // One site, one database.
  retries: 0,
  timeout: 90_000,
  expect: { timeout: 15_000 },
  reporter: [["list"]],
  outputDir: "test-results",
  use: {
    baseURL: process.env.CRAWLWARD_SITE ?? "http://localhost:8888",
    viewport: { width: 1280, height: 900 },
    locale: "en-US",
    contextOptions: { reducedMotion: "reduce" }, // Colours are measured when a dialog has finished opening.
    trace: "retain-on-failure",
    screenshot: "only-on-failure",
  },
});
