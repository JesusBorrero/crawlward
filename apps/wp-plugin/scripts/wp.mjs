// WordPress integration checks in @wordpress/env. Usage: node scripts/wp.mjs integration|integration-oldest|schemas|admin|referrals|demo|cache|ui [newest|oldest]|release
import { spawnSync } from "node:child_process";
import { cpSync, existsSync, readFileSync, rmSync } from "node:fs";
import { fileURLToPath } from "node:url";
import vm from "node:vm";
import { demo, wp } from "./demo.mjs";
import { buildZip, unzipTo } from "./package.mjs";
import { pluginCheckFindings, pluginCheckProblems } from "./plugin-check.mjs";

const PLUGIN_DIR = fileURLToPath(new URL("../", import.meta.url));
const SLUG = "wp-plugin"; // folder name, as wp-env mounts it

function run(cmd, args, { capture = false, env = {} } = {}) {
  const r = spawnSync(cmd, args, { env: { ...process.env, ...env }, cwd: PLUGIN_DIR, shell: true, encoding: "utf8", stdio: capture ? ["ignore", "pipe", "inherit"] : "inherit" });
  if (r.error) throw r.error;
  return { code: r.status ?? 1, out: (r.stdout ?? "").trim() };
}

const wpEnv = (...args) => run("pnpm", ["exec", "wp-env", ...args]);
const wpCli = (args) => run("pnpm", ["exec", "wp-env", "run", "cli", "--", "wp", ...args], { capture: true });

function fail(msg) {
  console.error(`uninstall check: FAILED — ${msg}`);
  return 1;
}

/** Runs one step of a scripts/*-e2e.php file inside WordPress. */
function evalStep(file, ...args) {
  const r = wpCli(["eval-file", `wp-content/plugins/${SLUG}/scripts/${file}`, ...args]);
  if (r.code !== 0) throw new Error(`step ${args[0]} failed`);
  return JSON.parse(r.out.split(/\r?\n/).pop());
}

/** Writes .htaccess for the current permalinks. The browser tests leave it empty, and eval-file steps can't write it. */
const writeHtaccess = () => wpCli(["rewrite", "flush", "--hard"]);

function check(ok, msg) {
  if (!ok) throw new Error(msg);
}

/** Uninstall exactly the way WordPress does it, through WP-CLI on the development site. */
function uninstallCheck() {
  const tables = () => wpCli(["db", "query", `"SHOW TABLES LIKE '%crawlward%'"`, "--skip-column-names"]).out.split(/\r?\n/).filter((l) => l.includes("crawlward"));
  if (wpCli(["plugin", "activate", SLUG]).code !== 0) return fail("activate");
  if (tables().length !== 4) return fail(`expected 4 tables after activation, found: ${tables().join(", ") || "none"}`);
  if (wpCli(["option", "get", "crawlward_matcher", "--format=json"]).code !== 0) return fail("registry not installed on activation");
  wpCli(["transient", "set", "crawlward_probe", "1", "3600"]);
  if (wpCli(["plugin", "deactivate", SLUG]).code !== 0) return fail("deactivate");
  if (wpCli(["plugin", "uninstall", SLUG, "--skip-delete"]).code !== 0) return fail("uninstall");
  const left = tables();
  if (left.length) return fail(`tables left: ${left.join(", ")}`);
  const options = wpCli(["option", "list", "--search=*crawlward*", "--format=count"]).out.split(/\r?\n/).pop();
  if (options !== "0") return fail(`${options} crawlward options left`);
  wpCli(["plugin", "activate", SLUG]); // leave the dev site as wp-env set it up
  console.log("uninstall check: ok");
  return 0;
}

const BROWSER = "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36";
const GPTBOT = "Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; GPTBot/1.2; +https://openai.com/gptbot)";
const GOOGLEBOT = "Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)";
const WPSC = "wp-super-cache";
const WPSC_VERSION = "3.1.7"; // the release includes/Cache/Adapter/WpSuperCache.php was checked against

/** Runs the beacon a page printed as a browser coming from ChatGPT would; returns the calls it makes. */
function runBeacon(html, url) {
  const script = /<script[^>]*id="crawlward-beacon"[^>]*>([\s\S]*?)<\/script>/.exec(html);
  check(script, "the home page has no counting script");
  const calls = [];
  const context = {
    URL,
    URLSearchParams,
    location: new URL(url),
    document: { referrer: "https://chatgpt.com/" },
    navigator: { sendBeacon: (to, body) => calls.push({ url: new URL(to, url).href, body: String(body) }) },
  };
  context.window = context;
  vm.runInNewContext(script[1], context);
  return calls;
}

/** The real page, its real script and the real endpoint over HTTP: a visitor from ChatGPT is counted once. */
async function referralsE2e() {
  const step = (...args) => evalStep("referrals-e2e.php", ...args);
  let site;
  let start = 0;
  const request = async (url, options = {}) => {
    const res = await fetch(url, { redirect: "manual", ...options, headers: { "user-agent": BROWSER, connection: "close", ...options.headers } });
    return { status: res.status, text: await res.text() };
  };
  const post = (url, body, origin = new URL(site.home).origin) =>
    request(url, { method: "POST", body, headers: { origin, referer: site.home, "content-type": "application/x-www-form-urlencoded;charset=UTF-8" } });

  try {
    site = step("setup");
    writeHtaccess();
    start = step("visits");
    let visits = start;
    let endpoint;
    for (const permalinks of ["pretty", "plain"]) {
      if (permalinks === "plain") step("plain");
      const page = await request(site.home);
      check(page.status === 200, `${permalinks} permalinks: HTTP ${page.status} for the home page`);
      const calls = runBeacon(page.text, site.home);
      check(calls.length === 1, `${permalinks} permalinks: the script sent ${calls.length} calls`);
      endpoint = calls[0].url;
      const answer = await post(endpoint, calls[0].body);
      check(answer.status === 204 && answer.text === "", `${permalinks} permalinks: HTTP ${answer.status} from ${endpoint}`);
      visits += 1;
      check(step("visits") === visits, `${permalinks} permalinks: the visit was not counted once`);
    }
    const unknown = await post(endpoint, "path=%2F&source=example.com");
    check(unknown.status === 400, `unknown source: HTTP ${unknown.status}`);
    const foreign = await post(endpoint, "path=%2F&source=chatgpt.com", "https://evil.test");
    check(foreign.status === 403, `request from another site: HTTP ${foreign.status}`);
    check(step("visits") === visits, "a rejected request was counted");
    const { result } = step("check");
    check(result === "ok", `automatic check says ${result}`);
    console.log("referrals e2e: ok");
    return 0;
  } catch (e) {
    console.error(`referrals e2e: FAILED — ${e.message}${e.cause ? ` (${e.cause.code ?? e.cause.message})` : ""}`);
    return 1;
  } finally {
    if (site) {
      try {
        step("cleanup", String(start), ...(site.permalinks ? [`"${site.permalinks}"`] : []));
      } catch {
        console.error("referrals e2e: cleanup failed");
      }
    }
  }
}

/** The admin API through the web server: login, JSON and a CSV download exactly as a browser gets them. */
async function adminE2e() {
  try {
    const { api, user, password } = evalStep("admin-e2e.php", "setup");
    const get = async (path, login = true) => {
      const headers = { connection: "close", ...(login ? { authorization: `Basic ${Buffer.from(`${user}:${password}`).toString("base64")}` } : {}) };
      const res = await fetch(api + path, { redirect: "manual", headers });
      return { status: res.status, type: res.headers.get("content-type") ?? "", name: res.headers.get("content-disposition") ?? "", body: Buffer.from(await res.arrayBuffer()) };
    };
    const closed = await get("/overview", false);
    check(closed.status === 401, `without a login: HTTP ${closed.status}`);
    const overview = await get("/overview");
    check(overview.status === 200, `overview: HTTP ${overview.status} ${overview.body.toString("utf8", 0, 200)}`);
    check(typeof JSON.parse(overview.body.toString("utf8")).totals?.ai_visits === "number", "overview: not the expected JSON");
    const refused = await get("/export/bots", false);
    check(refused.status === 401 && !refused.type.includes("csv"), `export without a login: HTTP ${refused.status}`);
    const csv = await get("/export/bots");
    check(csv.status === 200 && csv.type === "text/csv; charset=utf-8", `export: HTTP ${csv.status}, ${csv.type}`);
    check(/^attachment; filename="crawlward-bots-.*\.csv"$/.test(csv.name), `export: ${csv.name}`);
    check(csv.body.toString("utf8").startsWith("\uFEFFday,bot_id,bot,"), "export: the file does not start with its header");
    console.log("admin e2e: ok");
    return 0;
  } catch (e) {
    console.error(`admin e2e: FAILED — ${e.message}${e.cause ? ` (${e.cause.code ?? e.cause.message})` : ""}`);
    return 1;
  } finally {
    try {
      evalStep("admin-e2e.php", "cleanup");
    } catch {
      console.error("admin e2e: cleanup failed");
    }
  }
}

/** The demo scenarios say what they promise, survive the refresh a screen starts, and stay off real sites. */
function demoCheck() {
  const ask = (route) => evalStep("rest-get.php", route);
  const email = () => evalStep("email-preview.php");
  const says = (text, pattern, what) => check(pattern.test(text), `${what}: ${JSON.stringify(text)}`);
  try {
    demo("busy");
    const busy = ask("overview");
    const openai = busy.operators[0];
    check(openai.operator_id === "openai" && openai.read === 1240 && openai.visits === 3, `busy: OpenAI is ${JSON.stringify(openai)}`);
    check(busy.suggestions[0]?.operator_id === "openai", "busy: OpenAI is not the first suggestion");
    check(new Set(busy.suggestions.map((s) => s.reason)).size === 3, "busy: not every kind of suggestion is there");
    check(busy.totals.fake === 41, `busy: ${busy.totals.fake} fakes`);
    check(busy.warnings.length === 0, `busy: warnings ${JSON.stringify(busy.warnings)}`);
    says(email().subject, /^OpenAI read /, "busy: subject of the email");
    demo("blocking");
    const blocking = ask("overview");
    check(blocking.meta.enforcement.on && blocking.totals.blocked > 0, "blocking: nothing is blocked");
    const turnedAway = email();
    says(turnedAway.subject, /^[\d,]+ bot visits turned away · /, "blocking: subject of the email");
    says(turnedAway.text, /ByteDance|OpenAI/, "blocking: no company in the email");
    says(turnedAway.text, /using a false name\. All were turned away/, "blocking: no fakes in the email");
    demo("first-week");
    check(ask("overview").totals.ai_read === 212, "first-week: not 212 pages read");
    demo("problems");
    const problems = ask("health").warnings.map((w) => w.code);
    for (const code of ["cache_cached", "counting_broken", "proxy", "only_fakes", "policy_invalid", "llms", "registry_install", "registry_signature", "cron"]) {
      check(problems.includes(code), `problems: no ${code}, only ${problems}`);
    }
    const trouble = email().text;
    says(trouble, /Every checked bot looks fake/, "problems: no problem in the email");
    check(!/using a false name/.test(trouble), `problems: fakes in the email: ${trouble}`);
    const before = wpCli(["option", "get", "crawlward_selftest", "--format=json"]).out;
    const refused = wp(["eval-file", `wp-content/plugins/${SLUG}/scripts/demo.php`, "reset", `"--exec=define('WP_ENVIRONMENT_TYPE','production');"`]);
    check(refused.code !== 0 && refused.err.includes("not a local test site"), `a production site was not refused: ${refused.err}`);
    check(wpCli(["option", "get", "crawlward_selftest", "--format=json"]).out === before, "a production site was changed");
    demo("reset");
    const empty = ask("overview");
    check(empty.meta.data_since === null && empty.warnings.every((w) => w.code === "counting_unconfirmed"), `reset: something is left ${JSON.stringify(empty.warnings)}`);
    says(email().subject, /No AI bot visited last week/, "reset: subject of the email");
    console.log("demo data: ok");
    return 0;
  } catch (e) {
    console.error(`demo data: FAILED — ${e.message}`);
    return 1;
  }
}

/** Real WP Super Cache on the development site: bots reach WordPress while the switch is on, and only then. */
async function cacheE2e() {
  const step = (...args) => evalStep("cache-e2e.php", ...args);
  let home;
  let permalinks = "";
  const visit = async (userAgent, { path = "", headers = {} } = {}) => {
    // A new connection each time: the server closes idle ones between our WP-CLI calls.
    const res = await fetch(home + path, { headers: { "user-agent": userAgent, connection: "close", ...headers }, redirect: "manual" });
    await res.text();
    check(res.status === 200, `HTTP ${res.status} for /${path} as ${userAgent}`);
    return { cached: res.headers.has("x-wp-super-cache"), echo: res.headers.get("x-crawlward") };
  };
  const twice = async (...args) => [await visit(...args), await visit(...args)];
  const none = (visits) => visits.every((v) => !v.cached);
  // WP-CLI writes wp-cache-config.php, but only its own (disabled) opcache is told. The web server rereads the file
  // once its copy is opcache.revalidate_freq (2 s in the WordPress image) old. On a site the admin screen does the
  // writing, in the web server itself, so this wait exists only here.
  const settle = () => new Promise((resolve) => setTimeout(resolve, 2500));

  try {
    check(wpCli(["plugin", "install", WPSC, `--version=${WPSC_VERSION}`, "--force", "--activate"]).code === 0, "install WP Super Cache");
    ({ home, permalinks } = step("setup"));
    writeHtaccess();
    const untouched = step("config");
    await twice(BROWSER);
    check((await visit(BROWSER)).cached, "WP Super Cache does not cache: the check proves nothing");

    let before = step("events");
    check((await twice(GPTBOT)).every((v) => v.cached), "switch off: a bot should get the cached page");
    check(step("events") === before, "switch off: cached visits cannot be logged");

    check(step("on")?.added?.includes("GPTBot"), "switch on: WP Super Cache was not configured");
    await settle();
    check(none(await twice(GPTBOT)), "switch on: GPTBot got a cached page");
    check(step("events") === before + 2, "switch on: both GPTBot visits should be logged");
    check((await visit(BROWSER)).cached, "switch on: visitors lost the cache");
    check((await visit(GOOGLEBOT)).cached, "switch on: search engines should keep the cache");
    const nonce = step("probe");
    const probe = await visit("Crawlward-SelfTest/0", { headers: { "x-crawlward-probe": nonce } });
    check(probe.echo === `selftest ${nonce}`, `switch on: self-test request got "${probe.echo}"`);

    step("llms");
    check(none(await twice(BROWSER, { path: "llms.txt" })), "llms.txt came from the cache");

    step("off");
    check(step("config") === untouched, "switch off: wp-cache-config.php is not as it was");
    await settle();
    await visit(BROWSER);
    before = step("events");
    check((await twice(GPTBOT)).every((v) => v.cached) && step("events") === before, "switch off again: a bot should get the cached page");

    // Deleted while an undo was still waiting for WP Super Cache to come back: uninstall.php finishes it.
    step("on");
    check(step("leftovers") > 0, "switch on again: nothing written");
    for (const args of [["deactivate", WPSC], ["deactivate", SLUG], ["activate", WPSC], ["uninstall", SLUG, "--skip-delete"]]) {
      check(wpCli(["plugin", ...args]).code === 0, `plugin ${args.join(" ")}`);
    }
    check(step("leftovers") === 0, "uninstall left our lines in wp-cache-config.php");
    console.log("cache e2e: ok");
    return 0;
  } catch (e) {
    console.error(`cache e2e: FAILED — ${e.message}${e.cause ? ` (${e.cause.code ?? e.cause.message})` : ""}`);
    return 1;
  } finally {
    wpCli(["plugin", "activate", SLUG]);
    const r = wpCli(["eval-file", `wp-content/plugins/${SLUG}/scripts/cache-e2e.php`, "cleanup", ...(permalinks ? [`"${permalinks}"`] : [])]);
    if (r.code !== 0) console.error("cache e2e: cleanup failed");
    wpCli(["plugin", "uninstall", WPSC, "--deactivate"]);
  }
}

/** The container sees only the plugin folder, so the admin API and ping schemas the contract tests need are copied into it. */
function copySchemas() {
  const build = run("pnpm", ["--filter", "@crawlward/shared", "build"]);
  if (build.code !== 0) return build.code;
  const to = `${PLUGIN_DIR}tests/integration/schemas`;
  rmSync(to, { recursive: true, force: true });
  cpSync(fileURLToPath(new URL("../../../packages/shared/dist/schemas/admin", import.meta.url)), to, { recursive: true });
  cpSync(fileURLToPath(new URL("../../../packages/shared/dist/schemas/ping.schema.json", import.meta.url)), `${to}/ping.schema.json`);
  return 0;
}

async function integration() {
  const schemas = copySchemas();
  if (schemas !== 0) return schemas;
  if (!existsSync(`${PLUGIN_DIR}vendor/autoload.php`)) {
    const c = run("node", ["scripts/php.mjs", "composer"]).code;
    if (c !== 0) return c;
  }
  let code = wpEnv("start");
  if (code.code !== 0) return code.code;
  const phpunit = ["vendor/bin/phpunit", "-c", "phpunit-integration.xml.dist", "--colors=never"];
  code = wpEnv("run", "tests-cli", `--env-cwd=wp-content/plugins/${SLUG}`, ...phpunit);
  if (code.code !== 0) return code.code;
  console.log("multisite pass:");
  code = wpEnv("run", "tests-cli", `--env-cwd=wp-content/plugins/${SLUG}`, "env", "WP_MULTISITE=1", ...phpunit);
  if (code.code !== 0) return code.code;
  const uninstall = uninstallCheck();
  if (uninstall !== 0) return uninstall;
  const admin = await adminE2e();
  if (admin !== 0) return admin;
  const referrals = await referralsE2e();
  if (referrals !== 0) return referrals;
  const data = demoCheck();
  return data !== 0 ? data : cacheE2e();
}

const OLDEST_TESTS = ".wp-env.oldest-tests.json";

/** The WordPress tests again, single site, on the oldest WordPress and PHP we support (CI runs the same pair). */
function integrationOldest() {
  const schemas = copySchemas();
  if (schemas !== 0) return schemas;
  if (!existsSync(`${PLUGIN_DIR}vendor/autoload.php`)) {
    const c = run("node", ["scripts/php.mjs", "composer"]).code;
    if (c !== 0) return c;
  }
  const option = `--config=${OLDEST_TESTS}`;
  try {
    const started = wpEnv("start", option);
    if (started.code !== 0) return started.code;
    const phpunit = ["vendor/bin/phpunit", "-c", "phpunit-integration.xml.dist", "--colors=never"];
    return wpEnv("run", option, "tests-cli", `--env-cwd=wp-content/plugins/${SLUG}`, ...phpunit).code;
  } finally {
    wpEnv("stop", option);
  }
}

/** The sites the browser tests run on: the newest WordPress, and the oldest one we support with the oldest PHP. */
const SITES = {
  newest: { url: "http://localhost:8888" },
  oldest: { url: "http://localhost:8898", config: ".wp-env.oldest.json" },
};

/** The admin screens in a real browser. Arguments after the site go to Playwright, e.g. `ui newest setup`. */
function ui(which, ...args) {
  const names = which ? [which] : Object.keys(SITES);
  if (names.some((name) => !SITES[name])) {
    console.error(`usage: node scripts/wp.mjs ui [${Object.keys(SITES).join("|")}]`);
    return 1;
  }
  const built = run("pnpm", ["exec", "turbo", "run", "build", "--filter=@crawlward/wp-plugin"]);
  if (built.code !== 0) return built.code;
  if (!existsSync(`${PLUGIN_DIR}vendor/autoload.php`)) {
    const c = run("node", ["scripts/php.mjs", "composer"]).code;
    if (c !== 0) return c;
  }
  for (const name of names) {
    const { url, config } = SITES[name];
    const option = config ? [`--config=${config}`] : [];
    console.log(`browser tests, ${name} WordPress:`);
    try {
      const started = wpEnv("start", ...option);
      if (started.code !== 0) return started.code;
      const tested = run("pnpm", ["exec", "playwright", "test", ...args], { env: { CRAWLWARD_SITE: url, CRAWLWARD_CONFIG: config ?? "" } });
      if (tested.code !== 0) return tested.code;
    } finally {
      try {
        demo("reset", { config });
      } catch (e) {
        console.error(`browser tests: the demo data could not be removed — ${e.message}`);
      }
      if (config) wpEnv("stop", ...option);
    }
  }
  return 0;
}

const RELEASE = ".wp-env.release.json";

/**
 * The zip as WordPress.org would get it: unpacked into a fresh WordPress with nothing else of ours, checked by Plugin
 * Check (no error; a warning only if accepted with a reason), then uninstalled without leftovers.
 */
async function release() {
  const wpRelease = (args) => wp(args, { config: RELEASE });
  const { zip } = await buildZip({ release: false });
  rmSync(`${PLUGIN_DIR}dist/release`, { recursive: true, force: true });
  unzipTo(zip, `${PLUGIN_DIR}dist/release`);
  try {
    const started = wpEnv("start", `--config=${RELEASE}`);
    if (started.code !== 0) return started.code;
    // WP-CLI fetches Plugin Check (wp-env's own download fails on Windows when renaming its temporary folder).
    const tool = wpRelease(["plugin", "install", "plugin-check", "--force"]);
    check(tool.code === 0, `release: Plugin Check could not be installed: ${tool.err || tool.out}`);
    for (const plugin of ["plugin-check", "crawlward"]) {
      const on = wpRelease(["plugin", "activate", plugin]);
      check(on.code === 0, `release: ${plugin} could not be activated: ${on.err || on.out}`);
    }
    // Loading cli.php first lets Plugin Check run its runtime checks too, as WordPress.org does.
    const checked = wpRelease(["plugin", "check", "crawlward", "--format=json", "--require=./wp-content/plugins/plugin-check/cli.php"]);
    const findings = pluginCheckFindings(checked.out);
    const accepted = JSON.parse(readFileSync(`${PLUGIN_DIR}scripts/plugin-check-accepted.json`, "utf8"));
    for (const f of findings) console.log(`plugin check: ${f.type} ${f.code} ${f.file}:${f.line ?? ""} ${f.message}`);
    const problems = pluginCheckProblems({ code: checked.code, findings, accepted });
    check(problems.length === 0, `release: Plugin Check: ${problems.join("; ")}${checked.code !== 0 ? `\n${checked.err}` : ""}`);

    check(wpRelease(["plugin", "deactivate", "crawlward"]).code === 0, "release: deactivate");
    check(wpRelease(["plugin", "uninstall", "crawlward", "--skip-delete"]).code === 0, "release: uninstall");
    // Only the site's own tables: Plugin Check's runtime checks run under a second prefix (wp_pc_) it never drops.
    const prefix = wpRelease(["db", "prefix"]).out.split(/\r?\n/).pop().trim();
    check(/^\w+$/.test(prefix), `release: no table prefix from WP-CLI: ${prefix}`);
    const tables = wpRelease(["db", "query", `"SHOW TABLES"`, "--skip-column-names"]).out.split(/\r?\n/).map((l) => l.trim()).filter((l) => l.startsWith(`${prefix}crawlward`));
    check(tables.length === 0, `release: tables left after uninstall: ${tables.join(", ")}`);
    const options = wpRelease(["option", "list", "--search=*crawlward*", "--format=count"]).out.split(/\r?\n/).pop();
    check(options === "0", `release: ${options} crawlward options left after uninstall`);
    const pot = run("node", ["scripts/pot.mjs", "--check"]);
    check(pot.code === 0, "release: languages/crawlward.pot is out of date (pnpm --filter @crawlward/wp-plugin pot)");
    console.log("release: ok");
    return 0;
  } catch (e) {
    console.error(e.message);
    return 1;
  } finally {
    wpEnv("stop", `--config=${RELEASE}`);
  }
}

const tasks = { release, integration, "integration-oldest": integrationOldest, schemas: copySchemas, admin: adminE2e, referrals: referralsE2e, demo: demoCheck, cache: cacheE2e, ui };
const task = tasks[process.argv[2]];
if (!task) {
  console.error(`usage: node scripts/wp.mjs <${Object.keys(tasks).join("|")}>`);
  process.exit(1);
}
process.exit(await task(...process.argv.slice(3)));
