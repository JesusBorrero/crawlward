// Made-up data for the local test site. Usage: pnpm --filter @crawlward/wp-plugin demo <scenario>
import { spawnSync } from "node:child_process";
import { fileURLToPath } from "node:url";

const PLUGIN_DIR = fileURLToPath(new URL("../", import.meta.url));
export const SCENARIOS = ["busy", "blocking", "new", "first-week", "problems", "reset"];

/** Runs WP-CLI in a wp-env site: the normal one, or the one of another configuration file. */
export function wp(args, { config } = {}) {
  const env = ["exec", "wp-env", "run", ...(config ? ["--config", config] : []), "cli", "--", "wp", ...args];
  const r = spawnSync("pnpm", env, { cwd: PLUGIN_DIR, shell: true, encoding: "utf8" });
  if (r.error) throw r.error;
  return { code: r.status ?? 1, out: (r.stdout ?? "").trim(), err: (r.stderr ?? "").trim() };
}

export function demo(scenario, options = {}) {
  if (!SCENARIOS.includes(scenario)) throw new Error(`usage: demo <${SCENARIOS.join("|")}>`);
  const r = wp(["eval-file", "wp-content/plugins/wp-plugin/scripts/demo.php", scenario], options);
  if (r.code !== 0) throw new Error(r.err || r.out || "demo data could not be written");
  return JSON.parse(r.out.split(/\r?\n/).pop());
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
  try {
    console.log(demo(process.argv[2]));
  } catch (e) {
    console.error(e.message);
    process.exit(1);
  }
}
