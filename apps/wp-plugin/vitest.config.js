import { defineConfig } from "vitest/config";

export default defineConfig({
  test: {
    projects: [
      { test: { name: "plugin", include: ["tests/js/**/*.test.js"] } },
      {
        oxc: { jsx: { runtime: "automatic" } },
        test: { name: "admin", include: ["admin/test/**/*.test.{ts,tsx}"], environment: "jsdom", environmentOptions: { jsdom: { url: "http://site.test/wp-admin/admin.php?page=crawlward" } }, setupFiles: ["admin/test/setup.ts"] },
      },
    ],
  },
});
