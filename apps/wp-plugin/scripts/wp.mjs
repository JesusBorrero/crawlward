// WordPress integration checks in @wordpress/env. Usage: node scripts/wp.mjs integration
import { spawnSync } from "node:child_process";
import { existsSync } from "node:fs";
import { fileURLToPath } from "node:url";

const PLUGIN_DIR = fileURLToPath(new URL("../", import.meta.url));
const SLUG = "wp-plugin"; // folder name, as wp-env mounts it

function run(cmd, args, { capture = false } = {}) {
  const r = spawnSync(cmd, args, { cwd: PLUGIN_DIR, shell: true, encoding: "utf8", stdio: capture ? ["ignore", "pipe", "inherit"] : "inherit" });
  if (r.error) throw r.error;
  return { code: r.status ?? 1, out: (r.stdout ?? "").trim() };
}

const wpEnv = (...args) => run("pnpm", ["exec", "wp-env", ...args]);
const wpCli = (args) => run("pnpm", ["exec", "wp-env", "run", "cli", "--", "wp", ...args], { capture: true });

function fail(msg) {
  console.error(`uninstall check: FAILED — ${msg}`);
  return 1;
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

function integration() {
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
  return uninstallCheck();
}

const tasks = { integration };
const task = tasks[process.argv[2]];
if (!task) {
  console.error(`usage: node scripts/wp.mjs <${Object.keys(tasks).join("|")}>`);
  process.exit(1);
}
process.exit(task());
