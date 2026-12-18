import { existsSync, readFileSync } from "node:fs";
import { join, resolve } from "node:path";
import { fileURLToPath } from "node:url";
import { verifyRegistry } from "./sign.js";

const REPO_ROOT = fileURLToPath(new URL("../../../", import.meta.url));

/** The quoted strings inside `const TRUSTED = array( … );` of the plugin's Keys.php. */
export function keysFromPhp(source: string): string[] {
  const block = /const\s+TRUSTED\s*=\s*array\s*\(([^)]*)\)/.exec(source);
  if (!block) return [];
  return [...block[1]!.matchAll(/'([^']*)'|"([^"]*)"/g)].map((m) => m[1] ?? m[2] ?? "").filter((k) => k !== "");
}

/** Exit code: 0 when one of `keys` verifies `<dist>/registry.json.sig`, else 1 (a deploy must never ship an unverifiable list). */
export function verifyDist(dist: string, keys: string[]): number {
  const json = join(dist, "registry.json");
  const sig = join(dist, "registry.json.sig");
  if (!existsSync(json) || !existsSync(sig)) {
    console.error("verify-dist: registry.json or registry.json.sig is missing");
    return 1;
  }
  if (keys.length === 0) {
    console.error("verify-dist: Keys.php trusts no key yet");
    return 1;
  }
  const text = readFileSync(json, "utf8");
  const signature = readFileSync(sig, "utf8").trim();
  if (!keys.some((key) => verifyRegistry(text, signature, key))) {
    console.error("verify-dist: no key in Keys.php verifies registry.json.sig");
    return 1;
  }
  console.log("verify-dist: registry.json.sig verifies with a key the plugin trusts");
  return 0;
}

if (process.argv[1] && resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
  const php = readFileSync(join(REPO_ROOT, "apps", "wp-plugin", "includes", "Registry", "Keys.php"), "utf8");
  process.exitCode = verifyDist(resolve(process.argv[2] ?? "dist"), keysFromPhp(php));
}
