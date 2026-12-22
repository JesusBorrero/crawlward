// WordPress.org screenshots, icon and banner, made from the demo data and assets-src/. Usage: pnpm --filter @crawlward/wp-plugin screenshots
// Needs Docker (the local test site) and Chromium (pnpm --filter @crawlward/wp-plugin exec playwright install chromium).
import { spawnSync } from "node:child_process";
import { copyFileSync, mkdirSync, readFileSync } from "node:fs";
import { fileURLToPath } from "node:url";
import { chromium } from "@playwright/test";
import { demo, wp } from "./demo.mjs";

const PLUGIN_DIR = fileURLToPath(new URL("../", import.meta.url));
const OUT = `${PLUGIN_DIR}.wordpress-org/`;
const SITE = "http://localhost:8888";

/** In readme.txt order (== Screenshots ==). */
const SHOTS = [
  { file: "screenshot-1.png", path: "", ready: /read [\d,]+ pages/ },
  { file: "screenshot-2.png", path: "&tab=companies", ready: "What does each company do here?" },
  { file: "screenshot-3.png", path: "&tab=rules", ready: "Rules by purpose" },
  { file: "screenshot-4.png", path: "&tab=health", ready: "Seeing every visit" },
  { file: "screenshot-5.png", path: "&view=setup", ready: null },
];

/** Graphics: the source SVG and the sizes WordPress.org shows. */
const ART = [
  { source: "assets-src/icon.svg", file: "icon-128x128.png", width: 128, height: 128 },
  { source: "assets-src/icon.svg", file: "icon-256x256.png", width: 256, height: 256 },
  { source: "assets-src/banner.svg", file: "banner-772x250.png", width: 772, height: 250 },
  { source: "assets-src/banner.svg", file: "banner-1544x500.png", width: 1544, height: 500 },
];

function run(cmd, args) {
  const r = spawnSync(cmd, args, { cwd: PLUGIN_DIR, shell: true, stdio: "inherit" });
  if (r.status !== 0) throw new Error(`${cmd} ${args.join(" ")} failed`);
}

async function art(browser) {
  for (const { source, file, width, height } of ART) {
    const page = await browser.newPage({ viewport: { width, height } });
    const svg = readFileSync(`${OUT}${source}`, "utf8");
    await page.setContent(`<!doctype html><style>html,body{margin:0}svg{display:block;width:${width}px;height:${height}px}</style>${svg}`);
    await page.screenshot({ path: `${OUT}${file}`, omitBackground: true });
    await page.close();
  }
  copyFileSync(`${OUT}assets-src/icon.svg`, `${OUT}icon.svg`);
}

async function screens(browser) {
  const context = await browser.newContext({ baseURL: SITE, viewport: { width: 1280, height: 800 }, locale: "en-US", reducedMotion: "reduce" });
  const page = await context.newPage();
  // wp-env's own account of the local test site.
  await page.goto("/wp-login.php");
  // wp-login.php moves the cursor to the username 200 ms after it loads: typing before that can fill the wrong box.
  await page.waitForFunction(() => document.activeElement?.id === "user_login");
  await page.locator("#user_login").fill("admin");
  await page.locator("#user_pass").fill("password");
  await page.locator("#wp-submit").click();
  await page.waitForURL(/wp-admin/);
  for (const { file, path, ready } of SHOTS) {
    await page.goto(`/wp-admin/admin.php?page=crawlward${path}`);
    if (ready) await page.getByRole("heading", { name: ready }).first().waitFor();
    else await page.getByRole("button").first().waitFor();
    await page.waitForLoadState("networkidle");
    await page.screenshot({ path: `${OUT}${file}` });
  }
  await context.close();
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
  mkdirSync(OUT, { recursive: true });
  const browser = await chromium.launch();
  try {
    await art(browser);
    if (!process.argv.includes("--art")) {
      run("pnpm", ["run", "build"]);
      run("pnpm", ["exec", "wp-env", "start"]);
      demo("busy");
      const title = wp(["option", "get", "blogname"]).out.split(/\r?\n/).pop();
      // Not the test site's folder name in the admin bar. Double quotes: the Windows shell keeps single ones.
      wp(["option", "update", "blogname", '"My Site"']);
      try {
        await screens(browser);
      } finally {
        wp(["option", "update", "blogname", `"${title.replaceAll('"', "")}"`]);
        demo("reset");
      }
    }
    console.log(`Wrote ${OUT}`);
  } catch (e) {
    console.error(`screenshots: ${e.message}`);
    process.exitCode = 1;
  } finally {
    await browser.close();
  }
}
