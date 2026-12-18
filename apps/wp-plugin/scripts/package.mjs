// Builds the plugin zip from an allow-list. Usage: pnpm --filter @crawlward/wp-plugin package [--release]
import { spawnSync } from "node:child_process";
import { createHash } from "node:crypto";
import { existsSync, mkdirSync, readdirSync, readFileSync, statSync, writeFileSync } from "node:fs";
import { dirname, join } from "node:path";
import { fileURLToPath } from "node:url";
import { crc32, deflateRawSync, inflateRawSync } from "node:zlib";

const PLUGIN_DIR = fileURLToPath(new URL("../", import.meta.url));

/** Everything the zip may hold. An allow-list, so a new development file never ends up in a release by accident. */
export const ALLOW = [
  "crawlward.php",
  "uninstall.php",
  "readme.txt",
  "LICENSE.txt",
  "NOTICE.txt",
  "includes/**/*.php",
  "build/**",
  "admin/src/**",
  "webpack.config.cjs",
  "data/registry.snapshot.json",
  "data/registry.snapshot.json.sha256",
  "data/guard-user-agents.json",
  "languages/**",
];

/** Editor and system leftovers: never shipped, even inside an allowed folder. */
const JUNK = [/(^|\/)\.DS_Store$/, /(^|\/)Thumbs\.db$/, /~$/, /\.swp$/, /\.orig$/, /(^|\/)\.crawlward\.check\.pot$/];

const toRegex = (glob) =>
  new RegExp(
    `^${glob
      .split(/(\*\*\/|\*\*|\*)/)
      .map((part) => (part === "**/" ? "(?:.*/)?" : part === "**" ? ".*" : part === "*" ? "[^/]*" : part.replace(/[.+?^${}()|[\]\\]/g, "\\$&")))
      .join("")}$`,
  );
const ALLOWED = ALLOW.map(toRegex);
/** Folders worth walking: the first segment of each allowed path that has one. */
const TOP = [...new Set(ALLOW.filter((g) => g.includes("/")).map((g) => g.split("/")[0]))];

function* walk(root, dir) {
  for (const entry of readdirSync(join(root, dir), { withFileTypes: true })) {
    const path = dir === "" ? entry.name : `${dir}/${entry.name}`;
    if (entry.isDirectory()) yield* walk(root, path);
    else if (entry.isFile()) yield path;
  }
}

/** Files for the zip (sorted, relative to `root`), and what must stop the build (source maps). */
export function selectFiles(root) {
  const candidates = [
    ...readdirSync(root, { withFileTypes: true }).filter((e) => e.isFile()).map((e) => e.name),
    ...TOP.filter((dir) => existsSync(join(root, dir))).flatMap((dir) => [...walk(root, dir)]),
  ];
  const files = candidates.filter((f) => ALLOWED.some((re) => re.test(f)) && !JUNK.some((re) => re.test(f))).sort();
  const problems = files.filter((f) => f.endsWith(".map")).map((f) => `source map in the zip: ${f}`);
  return { files, problems };
}

/** Where the version in the header, the constant, readme.txt and package.json disagree. */
export function checkVersions(root) {
  const php = readFileSync(join(root, "crawlward.php"), "utf8");
  const found = {
    "plugin header": /^\s*\*\s*Version:\s*(\S+)/m.exec(php)?.[1],
    CRAWLWARD_VERSION: /define\(\s*'CRAWLWARD_VERSION',\s*'([^']+)'\s*\)/.exec(php)?.[1],
    "readme.txt Stable tag": /^Stable tag:\s*(\S+)/m.exec(readFileSync(join(root, "readme.txt"), "utf8"))?.[1],
    "package.json": JSON.parse(readFileSync(join(root, "package.json"), "utf8")).version,
  };
  const want = found["plugin header"];
  return Object.entries(found)
    .filter(([, version]) => version === undefined || version !== want)
    .map(([where, version]) => `version ${version ?? "missing"} in ${where}, ${want ?? "missing"} in the plugin header`);
}

/** The quoted keys in `const TRUSTED = array( … );` of includes/Registry/Keys.php (as packages/registry reads them). */
export function trustedKeys(root) {
  const file = join(root, "includes", "Registry", "Keys.php");
  if (!existsSync(file)) return [];
  const block = /const\s+TRUSTED\s*=\s*array\s*\(([^)]*)\)/.exec(readFileSync(file, "utf8"));
  if (!block) return [];
  return [...block[1].matchAll(/'([^']*)'|"([^"]*)"/g)].map((m) => m[1] ?? m[2] ?? "").filter((k) => k !== "");
}

/** A zip of `entries` ([name, bytes]) with fixed dates, so the same files always give the same bytes. */
export function zipBytes(entries) {
  const DATE = (0 << 9) | (1 << 5) | 1; // 1980-01-01, the earliest a zip can say.
  const locals = [];
  const centrals = [];
  let offset = 0;
  for (const [name, data] of entries) {
    const nameBytes = Buffer.from(name, "utf8");
    const packed = deflateRawSync(data, { level: 9 });
    const crc = crc32(data);
    const local = Buffer.alloc(30);
    local.writeUInt32LE(0x04034b50, 0);
    local.writeUInt16LE(20, 4);
    local.writeUInt16LE(0x0800, 6); // Names are UTF-8.
    local.writeUInt16LE(8, 8); // Deflate.
    local.writeUInt16LE(0, 10);
    local.writeUInt16LE(DATE, 12);
    local.writeUInt32LE(crc, 14);
    local.writeUInt32LE(packed.length, 18);
    local.writeUInt32LE(data.length, 22);
    local.writeUInt16LE(nameBytes.length, 26);
    local.writeUInt16LE(0, 28);
    const central = Buffer.alloc(46);
    central.writeUInt32LE(0x02014b50, 0);
    central.writeUInt16LE((3 << 8) | 20, 4); // Made on Unix, so the file mode below is read.
    central.writeUInt16LE(20, 6);
    central.writeUInt16LE(0x0800, 8);
    central.writeUInt16LE(8, 10);
    central.writeUInt16LE(0, 12);
    central.writeUInt16LE(DATE, 14);
    central.writeUInt32LE(crc, 16);
    central.writeUInt32LE(packed.length, 20);
    central.writeUInt32LE(data.length, 24);
    central.writeUInt16LE(nameBytes.length, 28);
    central.writeUInt32LE(((0o100644 << 16) >>> 0), 38);
    central.writeUInt32LE(offset, 42);
    locals.push(local, nameBytes, packed);
    centrals.push(central, nameBytes);
    offset += local.length + nameBytes.length + packed.length;
  }
  const directory = Buffer.concat(centrals);
  const end = Buffer.alloc(22);
  end.writeUInt32LE(0x06054b50, 0);
  end.writeUInt16LE(entries.length, 8);
  end.writeUInt16LE(entries.length, 10);
  end.writeUInt32LE(directory.length, 12);
  end.writeUInt32LE(offset, 16);
  return Buffer.concat([...locals, directory, end]);
}

/** Unpacks a zip made by zipBytes (deflate or stored entries) into `dir`. */
export function unzipTo(zip, dir) {
  const bytes = readFileSync(zip);
  const end = bytes.lastIndexOf(Buffer.from([0x50, 0x4b, 0x05, 0x06]));
  if (end < 0) throw new Error(`not a zip: ${zip}`);
  let at = bytes.readUInt32LE(end + 16);
  for (let i = bytes.readUInt16LE(end + 10); i > 0; i--) {
    const method = bytes.readUInt16LE(at + 10);
    const packed = bytes.readUInt32LE(at + 20);
    const nameLength = bytes.readUInt16LE(at + 28);
    const local = bytes.readUInt32LE(at + 42);
    const name = bytes.subarray(at + 46, at + 46 + nameLength).toString("utf8");
    if (name.split("/").some((part) => part === ".." || part === "") || /^[a-z]:|\\/i.test(name)) throw new Error(`unsafe name in zip: ${name}`);
    const start = local + 30 + bytes.readUInt16LE(local + 26) + bytes.readUInt16LE(local + 28);
    const data = bytes.subarray(start, start + packed);
    mkdirSync(dirname(join(dir, name)), { recursive: true });
    writeFileSync(join(dir, name), method === 8 ? inflateRawSync(data) : data);
    at += 46 + nameLength + bytes.readUInt16LE(at + 30) + bytes.readUInt16LE(at + 32);
  }
}

/**
 * Builds the JS bundle, checks the tree and writes dist/crawlward-<version>.zip with its .sha256. `release` refuses a
 * build that trusts no signing key (it could never update its bot list). `build: false` skips the bundle (tests).
 */
export async function buildZip({ root = PLUGIN_DIR, release = false, build = true } = {}) {
  if (release && trustedKeys(root).length === 0) throw new Error("Release build needs a signing key in includes/Registry/Keys.php");
  const versions = checkVersions(root);
  if (versions.length > 0) throw new Error(versions.join("\n"));
  if (build) {
    const r = spawnSync("pnpm", ["run", "build"], { cwd: root, shell: true, stdio: "inherit" });
    if (r.status !== 0) throw new Error("the JS bundle could not be built");
  }
  const selected = selectFiles(root);
  if (selected.problems.length > 0) throw new Error(selected.problems.join("\n"));
  // The bundle is also built from the shared package (`@crawlward/shared`); its source ships beside admin/src.
  const sharedDir = join(root, "..", "..", "packages", "shared", "src");
  const shared = existsSync(sharedDir) ? [...walk(sharedDir, "")].filter((f) => !JUNK.some((re) => re.test(f))) : [];
  if (shared.length === 0) throw new Error("missing from the zip: admin/shared (the source in packages/shared/src)");
  const sources = new Map([
    ...selected.files.map((f) => [f, join(root, f)]),
    ...shared.map((f) => [`admin/shared/${f}`, join(sharedDir, f)]),
  ]);
  const files = [...sources.keys()].sort();
  for (const needed of ["crawlward.php", "readme.txt", "build/index.js", "data/registry.snapshot.json", "admin/src/index.tsx"]) {
    if (!files.includes(needed)) throw new Error(`missing from the zip: ${needed}`);
  }
  const version = JSON.parse(readFileSync(join(root, "package.json"), "utf8")).version;
  const name = `crawlward-${version}.zip`;
  const bytes = zipBytes(files.map((f) => [`crawlward/${f}`, readFileSync(sources.get(f))]));
  const sha256 = createHash("sha256").update(bytes).digest("hex");
  mkdirSync(join(root, "dist"), { recursive: true });
  const zip = join(root, "dist", name);
  writeFileSync(zip, bytes);
  writeFileSync(`${zip}.sha256`, `${sha256}  ${name}\n`);
  return { zip, sha256, files };
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
  try {
    const release = process.argv.includes("--release");
    const { zip, sha256, files } = await buildZip({ release });
    console.log(`Wrote ${zip} (${files.length} files, ${statSync(zip).size} bytes)${release ? "" : " — release candidate, not for WordPress.org (no --release)"}\nsha256 ${sha256}`);
  } catch (e) {
    console.error(`package: ${e.message}`);
    process.exit(1);
  }
}
