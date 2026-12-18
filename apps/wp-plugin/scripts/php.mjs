// Runs PHP tooling in Docker (the host has no PHP). Usage: node scripts/php.mjs <composer|unit|lint>
import { spawnSync } from "node:child_process";
import { existsSync } from "node:fs";
import { resolve } from "node:path";
import { fileURLToPath } from "node:url";

const ROOT = fileURLToPath(new URL("../../../", import.meta.url)).replace(/[\\/]$/, "");
const PLUGIN = fileURLToPath(new URL("../", import.meta.url));
const WORKDIR = "/repo/apps/wp-plugin";
export const PHP_VERSIONS = ["7.4", "8.1", "8.3"];

function docker(args) {
  const r = spawnSync("docker", args, { stdio: "inherit" });
  if (r.error) throw r.error;
  return r.status ?? 1;
}

/**
 * `--user uid:gid` on Linux/macOS, so files the container writes (vendor/, caches) belong to the person running the
 * script and not to root. Docker Desktop on Windows maps owners itself, so nothing is added there.
 */
export function dockerUserArgs(platform, getuid, getgid) {
  if (platform === "win32" || typeof getuid !== "function" || typeof getgid !== "function") return [];
  return ["--user", `${getuid()}:${getgid()}`];
}

const user = dockerUserArgs(process.platform, process.getuid, process.getgid);
const mount = [...user, "-v", `${ROOT}:/repo`, "-w", WORKDIR];

function composer() {
  return docker(["run", "--rm", ...mount, "-v", "crawlward-composer-cache:/tmp/cache", "composer:2", "install", "--no-interaction", "--no-progress"]);
}

function ensureVendor() {
  return existsSync(`${PLUGIN}vendor/autoload.php`) ? 0 : composer();
}

function php(version, cmd) {
  return docker(["run", "--rm", ...mount, `php:${version}-cli`, ...cmd]);
}

const tasks = {
  composer,
  unit() {
    // Unit tests read packages/shared/dist/schemas (JSON Schemas + presets.json): build them first.
    const build = spawnSync("pnpm", ["--filter", "@crawlward/shared", "build"], { stdio: "inherit", shell: true });
    if (build.status !== 0) return build.status ?? 1;
    let code = ensureVendor();
    for (const v of PHP_VERSIONS) {
      if (code !== 0) return code;
      code = php(v, ["vendor/bin/phpunit", "--colors=never"]);
      if (code === 0) console.log(`PHP ${v}: ok`);
      else console.error(`PHP ${v}: FAILED`);
    }
    return code;
  },
  lint() {
    const code = ensureVendor();
    return code !== 0 ? code : php("8.3", ["vendor/bin/phpcs"]);
  },
};

if (process.argv[1] && resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
  const task = tasks[process.argv[2]];
  if (!task) {
    console.error(`usage: node scripts/php.mjs <${Object.keys(tasks).join("|")}>`);
    process.exit(1);
  }
  process.exit(task());
}
