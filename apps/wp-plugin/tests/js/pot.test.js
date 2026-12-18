import { readFileSync } from "node:fs";
import { describe, expect, it } from "vitest";
import { pointAtSources, potWithoutVolatileHeaders, withoutLineNumbers } from "../../scripts/pot.mjs";

const pot = readFileSync(new URL("../../languages/crawlward.pot", import.meta.url), "utf8");

describe("translation template", () => {
  it("leaves out only the headers that change on every run", () => {
    const text = ['msgid ""', 'msgstr ""', '"Project-Id-Version: Crawlward 0.1.0\\n"', '"POT-Creation-Date: 2026-12-18T10:00:00+00:00\\n"', '"X-Generator: WP-CLI 2.12.0\\n"', '"X-Domain: crawlward\\n"', ""].join("\n");
    expect(potWithoutVolatileHeaders(text)).toBe(['msgid ""', 'msgstr ""', '"Project-Id-Version: Crawlward 0.1.0\\n"', '"X-Domain: crawlward\\n"', ""].join("\n"));
  });

  it("compares references without line numbers, and only references", () => {
    expect(withoutLineNumbers('#: includes/A.php:12 includes/B.php:3\nmsgid "x:1"\n')).toBe('#: includes/A.php includes/B.php\nmsgid "x:1"\n');
  });

  it("has the PHP strings and the strings of the admin screens", () => {
    expect(pot).toContain('msgid "The old one is still used."'); // includes/Email/Words.php only
    expect(pot).toContain('msgid "Send feedback"'); // admin/src/screens/Settings.tsx
    expect(pot).toContain('msgid "Bot list"'); // admin/src/screens/Health.tsx
  });

  it("sends translators to the forum and leaves test code out", () => {
    expect(pot).toContain('"Report-Msgid-Bugs-To: https://wordpress.org/support/plugin/crawlward/\\n"');
    expect(pot).not.toMatch(/#: (tests|scripts|e2e|vendor|node_modules|email-preview)\//);
  });

  it("points the admin screens' strings at the bundle WordPress loads, so translations made from it are found", () => {
    const map = new Map([["pot-js/screens/Health.js", "admin/src/screens/Health.tsx"], ["pot-js/words.js", "admin/src/words.ts"]]);
    expect(pointAtSources("#: includes/A.php:3 pot-js/screens/Health.js:12 pot-js/words.js:4\nmsgid \"x\"\n", map)).toBe(
      "#: includes/A.php:3 build/index.js\nmsgid \"x\"\n",
    );
    expect(pot).toContain("#: build/index.js");
    expect(pot).not.toMatch(/#: .*admin\/src\//);
  });
});
