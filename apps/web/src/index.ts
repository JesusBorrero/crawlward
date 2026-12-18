import { cpSync, existsSync, readdirSync, readFileSync, rmSync, statSync } from "node:fs";
import { dirname, join, posix, relative, sep } from "node:path";

/** The only outside addresses a page may name. */
export const OUTSIDE = ["mailto:privacy@crawlward.com", "mailto:security@crawlward.com", "https://wordpress.org/plugins/crawlward/"];

function* pages(dir: string): Generator<string> {
  for (const entry of readdirSync(dir, { withFileTypes: true })) {
    const path = join(dir, entry.name);
    if (entry.isDirectory()) yield* pages(path);
    else if (entry.name.endsWith(".html")) yield path;
  }
}

/** The file an internal link opens: "/privacy/" → privacy/index.html, relative to the page's folder. */
function target(dir: string, page: string, link: string): string {
  const path = link.split(/[?#]/)[0]!;
  const from = path.startsWith("/") ? dir : dirname(page);
  const file = join(from, ...path.split("/").filter((p) => p !== ""));
  return path === "" ? page : path.endsWith("/") || (existsSync(file) && statSync(file).isDirectory()) ? join(file, "index.html") : file;
}

/** What is wrong with the site in `dir`: scripts, outside addresses, missing page facts, broken links. */
export function checkSite(dir: string): string[] {
  const problems: string[] = [];
  for (const page of pages(dir)) {
    const name = relative(dir, page).split(sep).join(posix.sep);
    const html = readFileSync(page, "utf8");
    if (/<script/i.test(html)) problems.push(`${name}: has a <script>`);
    if (!/<html[^>]*\blang="en"/i.test(html)) problems.push(`${name}: no lang="en"`);
    if (!/<title>[^<]+<\/title>/i.test(html)) problems.push(`${name}: no <title>`);
    if (!/<meta name="description" content="[^"]+"/i.test(html)) problems.push(`${name}: no description`);
    for (const [, link] of html.matchAll(/\b(?:src|href)="([^"]*)"/gi)) {
      if (/^[a-z][a-z0-9+.-]*:|^\/\//i.test(link!)) {
        if (!OUTSIDE.includes(link!)) problems.push(`${name}: outside address ${link}`);
      } else if (!existsSync(target(dir, page, link!))) {
        problems.push(`${name}: broken link ${link}`);
      }
    }
  }
  return problems;
}

/** Copies `from` to `to` and returns the problems of the copy (nothing is copied over a non-empty list's site). */
export function buildSite(from: string, to: string): string[] {
  rmSync(to, { recursive: true, force: true });
  cpSync(from, to, { recursive: true });
  return checkSite(to);
}
