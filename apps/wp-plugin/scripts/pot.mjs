// Makes languages/crawlward.pot with WP-CLI in the wp-env site. Usage: pnpm pot | pnpm pot:check
import { mkdirSync, readdirSync, readFileSync, rmSync, writeFileSync } from "node:fs";
import { dirname, join, relative } from "node:path";
import { fileURLToPath } from "node:url";
import ts from "typescript";
import { wp } from "./demo.mjs";

const PLUGIN_DIR = fileURLToPath(new URL("../", import.meta.url));
/** WP-CLI reads no TypeScript: the admin screens are turned into plain JS here for the length of one run. */
const JS_COPY = "pot-js";
/** What WordPress loads the admin screens' strings from. */
const BUNDLE = "build/index.js";

const POT = "languages/crawlward.pot";
const SITE = "wp-content/plugins/wp-plugin";
const EXCLUDE = ["tests", "scripts", "e2e", "vendor", "node_modules", "build", "dist", "admin", "email-preview", "test-results", "languages"];
const HEADERS = { "Report-Msgid-Bugs-To": "https://wordpress.org/support/plugin/crawlward/" };

/** The template without the headers that change on every run, so two runs can be compared. */
export function potWithoutVolatileHeaders(text) {
  return text.replace(/^"(POT-Creation-Date|X-Generator): [^"\n]*\\n"\r?\n/gm, "");
}

/** References without their line numbers: a moved line is no new string, so the check does not ask for a new template. */
export function withoutLineNumbers(pot) {
  return pot.replace(/^#: .*$/gm, (line) => line.replace(/:\d+/g, ""));
}

function* sources(dir) {
  for (const entry of readdirSync(dir, { withFileTypes: true })) {
    const path = join(dir, entry.name);
    if (entry.isDirectory()) yield* sources(path);
    else if (/\.tsx?$/.test(entry.name) && !entry.name.endsWith(".d.ts")) yield path;
  }
}

/** Plain JS copies of admin/src under JS_COPY; returns copy path → source path, both relative to the plugin. */
function copyAdminAsJs() {
  const map = new Map();
  for (const file of sources(join(PLUGIN_DIR, "admin/src"))) {
    const source = relative(PLUGIN_DIR, file).replaceAll("\\", "/");
    // Not under an "admin" folder: --exclude=admin leaves out every folder of that name.
    const copy = `${JS_COPY}/${source.replace(/^admin\//, "").replace(/\.tsx?$/, ".js")}`;
    const { outputText } = ts.transpileModule(readFileSync(file, "utf8"), {
      compilerOptions: { jsx: ts.JsxEmit.React, target: ts.ScriptTarget.ES2022, module: ts.ModuleKind.ESNext },
      fileName: file,
    });
    mkdirSync(dirname(join(PLUGIN_DIR, copy)), { recursive: true });
    writeFileSync(join(PLUGIN_DIR, copy), outputText);
    map.set(copy, source);
  }
  return map;
}

/**
 * References to the JS copies name the bundle WordPress loads, once per line: `wp i18n make-json` and translation
 * plugins name their JSON files after the referenced file, and WordPress looks for the bundle's. `map` (copy →
 * TypeScript source) says which references are copies.
 */
export function pointAtSources(pot, map) {
  return pot.replace(/^#: .*$/gm, (line) => {
    const refs = line.slice(3).split(" ").map((ref) => (map.has(ref.replace(/:\d+$/, "")) ? BUNDLE : ref));
    return `#: ${[...new Set(refs)].join(" ")}`;
  });
}

/** Sets HEADERS in the template (passing them to WP-CLI does not survive the Windows shell's quoting). */
export function withHeaders(pot) {
  return Object.entries(HEADERS).reduce((text, [name, value]) => text.replace(new RegExp(`^"${name}: [^"\\n]*\\\\n"$`, "m"), `"${name}: ${value}\\n"`), pot);
}

function make(target) {
  rmSync(join(PLUGIN_DIR, JS_COPY), { recursive: true, force: true });
  const map = copyAdminAsJs();
  try {
    run(target);
  } finally {
    rmSync(join(PLUGIN_DIR, JS_COPY), { recursive: true, force: true });
  }
  const file = join(PLUGIN_DIR, target);
  writeFileSync(file, withHeaders(pointAtSources(readFileSync(file, "utf8"), map)));
}

function run(target) {
  const r = wp([
    "i18n", "make-pot", SITE, `${SITE}/${target}`,
    "--slug=crawlward", "--domain=crawlward", `--exclude=${EXCLUDE.join(",")}`,
  ]);
  if (r.code !== 0) throw new Error(r.err || r.out || "make-pot failed");
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
  try {
    if (process.argv.includes("--check")) {
      const fresh = "languages/.crawlward.check.pot";
      make(fresh);
      const read = (file) => withoutLineNumbers(potWithoutVolatileHeaders(readFileSync(new URL(`../${file}`, import.meta.url), "utf8")));
      const same = read(fresh) === read(POT);
      rmSync(new URL(`../${fresh}`, import.meta.url));
      if (!same) throw new Error(`${POT} is out of date: run pnpm --filter @crawlward/wp-plugin pot`);
      console.log(`${POT} is up to date.`);
    } else {
      make(POT);
      console.log(`Wrote ${POT}.`);
    }
  } catch (e) {
    console.error(e.message);
    process.exit(1);
  }
}
