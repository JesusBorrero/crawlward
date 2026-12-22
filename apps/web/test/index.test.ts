import { mkdirSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from "node:fs";
import { tmpdir } from "node:os";
import { dirname, join } from "node:path";
import { fileURLToPath } from "node:url";
import { afterEach, describe, expect, it } from "vitest";
import { buildSite, checkSite } from "../src/index.js";

const PUBLIC = fileURLToPath(new URL("../public/", import.meta.url));
const dirs: string[] = [];
afterEach(() => {
  for (const d of dirs.splice(0)) rmSync(d, { recursive: true, force: true });
});

const page = (body: string, head = '<title>T</title><meta name="description" content="D">') =>
  `<!doctype html><html lang="en"><head>${head}</head><body>${body}</body></html>`;

function site(files: Record<string, string>) {
  const dir = mkdtempSync(join(tmpdir(), "cw-web-"));
  dirs.push(dir);
  for (const [path, text] of Object.entries(files)) {
    mkdirSync(dirname(join(dir, path)), { recursive: true });
    writeFileSync(join(dir, path), text);
  }
  return dir;
}

describe("site checks", () => {
  it("a clean site has no problems", () => {
    expect(checkSite(site({ "index.html": page('<a href="/privacy/">P</a><a href="terms/">T</a><a href="mailto:privacy@crawlward.com">M</a>'), "privacy/index.html": page('<a href="../">Home</a>'), "terms/index.html": page("") }))).toEqual([]);
  });

  it("names a script, an outside address, a missing title or description, a missing lang and a broken link", () => {
    const dir = site({
      "index.html": page('<script>x</script><a href="https://evil.example/">E</a><img src="//cdn.example/x.png"><a href="/nowhere/">N</a>'),
      "a.html": page("", '<meta name="description" content="D">'),
      "b.html": '<html><head><title>B</title></head></html>',
    });
    expect(checkSite(dir).sort()).toEqual([
      "a.html: no <title>",
      "b.html: no description",
      'b.html: no lang="en"',
      "index.html: broken link /nowhere/",
      "index.html: has a <script>",
      "index.html: outside address //cdn.example/x.png",
      "index.html: outside address https://evil.example/",
    ]);
  });

  it("the real site has no problems and builds into dist", () => {
    const out = join(site({}), "dist");
    expect(buildSite(PUBLIC, out)).toEqual([]);
    expect(readFileSync(join(out, "privacy", "index.html"), "utf8")).toContain("privacy@crawlward.com");
  });

  it("the privacy page names what each server receives and keeps", () => {
    const privacy = readFileSync(join(PUBLIC, "privacy", "index.html"), "utf8");
    for (const fact of ["registry.crawlward.com", "ping.crawlward.com", "User-Agent", "two years", "no cookies"]) expect(privacy).toContain(fact);
  });

  it("the privacy page says who is responsible, why data is used, who else handles it, and what people can ask for", () => {
    const privacy = readFileSync(join(PUBLIC, "privacy", "index.html"), "utf8");
    expect(privacy).not.toContain("run by Crawlward");
    for (const fact of ["Jesús Borrero", "Spain", "legitimate interest", "consent", "Data Privacy Framework", "object", "Agencia Española de Protección de Datos"]) expect(privacy).toContain(fact);
  });

  it("has a page for wrong addresses: without one, Cloudflare Pages shows the home page for them", () => {
    const missing = readFileSync(join(PUBLIC, "404.html"), "utf8");
    expect(missing).toContain("This page does not exist");
    expect(missing).not.toMatch(/(?:src|href)="(?!\/|mailto:)/); // Shown at any depth, so links start at the root.
  });

  it("sends strict security headers", () => {
    const headers = readFileSync(join(PUBLIC, "_headers"), "utf8");
    expect(headers).toContain("Content-Security-Policy: default-src 'none'; style-src 'self'; img-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
    expect(headers).toContain("Strict-Transport-Security: max-age=31536000; includeSubDomains");
    expect(headers).not.toContain("preload");
    expect(headers).toContain("X-Content-Type-Options: nosniff");
    expect(headers).toContain("Referrer-Policy: no-referrer");
    expect(headers).toMatch(/Permissions-Policy: \S/);
  });
});
