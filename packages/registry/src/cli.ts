import { copyFileSync, existsSync, mkdirSync, readFileSync, writeFileSync } from "node:fs";
import { join, resolve } from "node:path";
import { fileURLToPath } from "node:url";
import { parseArgs } from "node:util";
import { RegistrySchema, type Registry } from "@crawlward/shared";
import { buildRegistry, type FetchLike } from "./build.js";
import { fakeFetch, offlineBodies } from "./offline.js";
import { loadSigningKey, signRegistry, verifyRegistry } from "./sign.js";
import { keysFromPhp } from "./verify-dist.js";

const REPO_ROOT = fileURLToPath(new URL("../../../", import.meta.url));

export interface CliDeps {
  fetch?: FetchLike;
  now?: () => Date;
  /** Repository root, where `--snapshot` writes `apps/wp-plugin/data/`. */
  root?: string;
  /** Wait between retries of the previous-registry fetch (injectable for tests). */
  sleep?: (ms: number) => Promise<void>;
  /** Environment holding REGISTRY_SIGNING_KEY (defaults to process.env). */
  env?: NodeJS.ProcessEnv;
}

const HEADERS = fileURLToPath(new URL("../public/_headers", import.meta.url));

const PREVIOUS_ATTEMPTS = 3;

async function fetchWithRetry(ref: string, fetch: FetchLike, sleep: (ms: number) => Promise<void>): Promise<string> {
  let last = "";
  for (let attempt = 1; attempt <= PREVIOUS_ATTEMPTS; attempt++) {
    try {
      const res = await fetch(ref);
      if (res.ok) return await res.text();
      last = `HTTP ${res.status}`;
    } catch (e) {
      last = e instanceof Error ? e.message : String(e);
    }
    if (attempt < PREVIOUS_ATTEMPTS) await sleep(2000 * 2 ** (attempt - 1));
  }
  throw new Error(`could not fetch previous registry ${ref} after ${PREVIOUS_ATTEMPTS} attempts: ${last}`);
}

/** Public keys the plugin trusts (`Keys.php` under `root`). */
function trustedKeys(root: string): string[] {
  const file = join(root, "apps", "wp-plugin", "includes", "Registry", "Keys.php");
  return existsSync(file) ? keysFromPhp(readFileSync(file, "utf8")) : [];
}

/**
 * The previously published list. Its data flows into the new one, so when the new one is signed, a list from the web
 * must carry a signature the plugin trusts: otherwise whoever controls the host could plant data that CI then signs.
 */
async function loadPrevious(ref: string, fetch: FetchLike, sleep: (ms: number) => Promise<void>, signed: boolean, root: string): Promise<Registry> {
  let text: string;
  if (/^http:\/\//i.test(ref)) {
    throw new Error(`previous registry must be https: ${ref}`);
  } else if (/^https:\/\//i.test(ref)) {
    text = await fetchWithRetry(ref, fetch, sleep);
    if (signed) {
      const keys = trustedKeys(root);
      const sig = keys.length === 0 ? "" : (await fetchWithRetry(`${ref}.sig`, fetch, sleep).catch(() => "")).trim();
      if (!keys.some((key) => verifyRegistry(text, sig, key))) {
        throw new Error(`previous registry ${ref} has no signature from a key in Keys.php; build with BOOTSTRAP to start without it`);
      }
    }
  } else {
    text = readFileSync(ref, "utf8");
  }
  return RegistrySchema.parse(JSON.parse(text));
}

function writePair(dir: string, file: string, json: string, sha256: string): void {
  mkdirSync(dir, { recursive: true });
  writeFileSync(join(dir, file), json);
  writeFileSync(join(dir, `${file}.sha256`), `${sha256}  ${file}\n`);
}

/** `build:registry [--offline] [--previous <url|path>] [--out <dir>] [--snapshot]`. Returns the exit code. */
export async function runCli(argv: string[], deps: CliDeps = {}): Promise<number> {
  try {
    const { values } = parseArgs({
      args: argv,
      strict: true,
      options: {
        offline: { type: "boolean", default: false },
        previous: { type: "string" },
        out: { type: "string", default: "dist" },
        snapshot: { type: "boolean", default: false },
      },
    });
    const fetch: FetchLike = values.offline ? fakeFetch(offlineBodies()) : (deps.fetch ?? globalThis.fetch);
    const key = loadSigningKey(deps.env ?? process.env);
    const previous = values.previous ? await loadPrevious(
          values.previous,
          deps.fetch ?? globalThis.fetch,
          deps.sleep ?? ((ms) => new Promise((r) => setTimeout(r, ms))),
          key !== null,
          deps.root ?? REPO_ROOT,
        ) : undefined;
    const result = await buildRegistry({ fetch, now: (deps.now ?? (() => new Date()))(), previous });

    const out = resolve(values.out);
    writePair(out, "registry.json", result.json, result.sha256);
    if (key !== null) writeFileSync(join(out, "registry.json.sig"), `${signRegistry(result.json, key)}\n`);
    copyFileSync(HEADERS, join(out, "_headers"));
    const report = `${result.report.trimEnd()}\n\nSigned: ${key === null ? "no (REGISTRY_SIGNING_KEY not set)" : "yes"}\n`;
    writeFileSync(join(out, "report.md"), report);
    if (values.snapshot) {
      writePair(join(deps.root ?? REPO_ROOT, "apps", "wp-plugin", "data"), "registry.snapshot.json", result.json, result.sha256);
    }
    console.log(report);
    console.log(`wrote ${out} (version ${result.registry.version}, ${Buffer.byteLength(result.json)} bytes)`);
    return 0;
  } catch (e) {
    console.error(`build:registry failed: ${e instanceof Error ? e.message : String(e)}`);
    return 1;
  }
}

if (process.argv[1] && resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
  process.exitCode = await runCli(process.argv.slice(2));
}
