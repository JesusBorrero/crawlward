import "@testing-library/jest-dom/vitest";
import { cleanup } from "@testing-library/react";
import { afterEach, beforeEach } from "vitest";

beforeEach(() => {
  window.crawlwardAdmin = {
    setupDone: true,
    pageUrl: "http://site.test/wp-admin/admin.php?page=crawlward",
    restUrl: "http://site.test/wp-json/crawlward/v1",
    readingUrl: "http://site.test/wp-admin/options-reading.php",
    permalinkUrl: "http://site.test/wp-admin/options-permalink.php",
    locale: "en-US",
  };
});
afterEach(cleanup);
