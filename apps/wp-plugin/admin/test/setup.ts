import "@testing-library/jest-dom/vitest";
import { cleanup } from "@testing-library/react";
import { afterEach, beforeEach, vi } from "vitest";

beforeEach(() => {
  window.scrollTo = () => {}; // jsdom has none.
  window.history.replaceState(null, "", "/wp-admin/admin.php?page=crawlward");
  window.crawlwardAdmin = {
    setupDone: true,
    enforcement: { on: false, dormant_rules: false, allows_all: false },
    restUrl: "http://site.test/wp-json/crawlward/v1",
    readingUrl: "http://site.test/wp-admin/options-reading.php",
    permalinkUrl: "http://site.test/wp-admin/options-permalink.php",
    generalUrl: "http://site.test/wp-admin/options-general.php",
    locale: "en-US",
  };
});
afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
});
