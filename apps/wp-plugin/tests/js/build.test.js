// The built admin app: what it depends on and how big it is. `turbo run test` and `pnpm build` build it first.
import { readFileSync } from "node:fs";
import { gzipSync } from "node:zlib";
import { expect, test } from "vitest";

const file = (name) => readFileSync(new URL(`../../build/${name}`, import.meta.url), "utf8");

test("works on WordPress 6.4, which has no react-jsx-runtime script", () => {
  const handles = /'dependencies' => array\(([^)]*)\)/.exec(file("index.asset.php"))[1];
  expect(handles).toContain("wp-element");
  expect(handles).not.toContain("react-jsx-runtime");
});

test("is small and leaves the schemas out", () => {
  const script = file("index.js");
  expect(gzipSync(script).length).toBeLessThanOrEqual(100 * 1024);
  expect(script).not.toContain("ZodError");
});

test("has a mirrored style for right-to-left languages", () => {
  expect(file("index-rtl.css").length).toBeGreaterThan(0);
});
