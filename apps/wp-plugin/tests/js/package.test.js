import { createHash } from "node:crypto";
import { cpSync, mkdirSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from "node:fs";
import { tmpdir } from "node:os";
import { dirname, join } from "node:path";
import { inflateRawSync } from "node:zlib";
import { afterEach, describe, expect, it } from "vitest";
import { buildZip, checkVersions, selectFiles, trustedKeys, unzipTo, zipBytes } from "../../scripts/package.mjs";

const PLUGIN = new URL("../../", import.meta.url);
const dirs = [];
afterEach(() => {
  for (const d of dirs.splice(0)) rmSync(d, { recursive: true, force: true });
});

/** A plugin tree in a temp folder: the real top files plus `extra` files ({ path: text }). */
function tree(extra = {}) {
  const root = mkdtempSync(join(tmpdir(), "cw-zip-"));
  dirs.push(root);
  for (const file of ["crawlward.php", "uninstall.php", "readme.txt", "LICENSE.txt", "NOTICE.txt", "package.json"]) {
    cpSync(new URL(file, PLUGIN), join(root, file));
  }
  const files = {
    "includes/Plugin.php": "<?php",
    "includes/Registry/Keys.php": "<?php\n\tconst TRUSTED = array();\n",
    "build/index.js": "x",
    "build/index.asset.php": "<?php return array();",
    "data/registry.snapshot.json": "{}",
    "data/registry.snapshot.json.sha256": "x",
    "data/guard-user-agents.json": "[]",
    "languages/crawlward.pot": "",
    ...extra,
  };
  for (const [path, text] of Object.entries(files)) {
    mkdirSync(dirname(join(root, path)), { recursive: true });
    writeFileSync(join(root, path), text);
  }
  return root;
}

/** Names and contents of a zip, read from its central directory. */
function unzip(bytes) {
  const end = bytes.lastIndexOf(Buffer.from([0x50, 0x4b, 0x05, 0x06]));
  const count = bytes.readUInt16LE(end + 10);
  let at = bytes.readUInt32LE(end + 16);
  const out = {};
  for (let i = 0; i < count; i++) {
    const size = bytes.readUInt32LE(at + 20);
    const nameLength = bytes.readUInt16LE(at + 28);
    const local = bytes.readUInt32LE(at + 42);
    const name = bytes.subarray(at + 46, at + 46 + nameLength).toString("utf8");
    const data = local + 30 + bytes.readUInt16LE(local + 26) + bytes.readUInt16LE(local + 28);
    out[name] = inflateRawSync(bytes.subarray(data, data + size)).toString("utf8");
    at += 46 + nameLength + bytes.readUInt16LE(at + 30) + bytes.readUInt16LE(at + 32);
  }
  return out;
}

describe("the plugin zip", () => {
  it("takes only allowed files, and no editor or system leftovers", () => {
    const root = tree({
      "tests/unit/FooTest.php": "", "admin/src/App.tsx": "", "scripts/demo.php": "", "vendor/autoload.php": "",
      "e2e/a.spec.ts": "", "email-preview/x.html": "", "includes/foo.php~": "", "includes/.DS_Store": "", "build/Thumbs.db": "",
      "includes/Notes.txt": "", ".wp-env.json": "{}", "composer.json": "{}", "dist/old.zip": "",
    });
    const { files, problems } = selectFiles(root);
    expect(problems).toEqual([]);
    expect(files).toEqual([
      "LICENSE.txt", "NOTICE.txt", "build/index.asset.php", "build/index.js", "crawlward.php",
      "data/guard-user-agents.json", "data/registry.snapshot.json", "data/registry.snapshot.json.sha256",
      "includes/Plugin.php", "includes/Registry/Keys.php", "languages/crawlward.pot", "readme.txt", "uninstall.php",
    ]);
  });

  it("stops at a source map in the bundle", () => {
    expect(selectFiles(tree({ "build/index.js.map": "{}" })).problems).toEqual(["source map in the zip: build/index.js.map"]);
  });

  it("names a version that differs from the plugin header", () => {
    const root = tree();
    expect(checkVersions(root)).toEqual([]);
    writeFileSync(join(root, "readme.txt"), readFileSync(join(root, "readme.txt"), "utf8").replace("Stable tag: 0.1.0", "Stable tag: 0.0.9"));
    expect(checkVersions(root)).toEqual(["version 0.0.9 in readme.txt Stable tag, 0.1.0 in the plugin header"]);
  });

  it("reads the trusted keys", () => {
    expect(trustedKeys(tree())).toEqual([]);
    expect(trustedKeys(tree({ "includes/Registry/Keys.php": "<?php\n\tconst TRUSTED = array( 'a2V5MQ==', \"a2V5Mg==\" );\n" }))).toEqual(["a2V5MQ==", "a2V5Mg=="]);
  });

  it("a release refuses a build without a signing key", async () => {
    await expect(buildZip({ root: tree(), release: true, build: false })).rejects.toThrow("Release build needs a signing key in includes/Registry/Keys.php");
  });

  it("writes crawlward/… entries and a matching checksum, the same bytes every time", async () => {
    const root = tree({ "includes/foo.php~": "" });
    const { zip, sha256 } = await buildZip({ root, build: false });
    expect(zip).toBe(join(root, "dist", "crawlward-0.1.0.zip"));
    const bytes = readFileSync(zip);
    expect(createHash("sha256").update(bytes).digest("hex")).toBe(sha256);
    expect(readFileSync(`${zip}.sha256`, "utf8")).toBe(`${sha256}  crawlward-0.1.0.zip\n`);
    const entries = unzip(bytes);
    expect(Object.keys(entries).every((name) => name.startsWith("crawlward/"))).toBe(true);
    expect(entries["crawlward/includes/Registry/Keys.php"]).toContain("TRUSTED");
    expect(Object.keys(entries)).not.toContain("crawlward/includes/foo.php~");
    expect((await buildZip({ root, build: false })).sha256).toBe(sha256);
  });

  it("unpacks its own zip, and refuses a name that leaves the folder", async () => {
    const root = tree();
    const { zip } = await buildZip({ root, build: false });
    const out = join(root, "unpacked");
    unzipTo(zip, out);
    expect(readFileSync(join(out, "crawlward", "includes", "Registry", "Keys.php"), "utf8")).toContain("TRUSTED");
    const bad = join(root, "bad.zip");
    writeFileSync(bad, zipBytes([["../escape.txt", Buffer.from("x")]]));
    expect(() => unzipTo(bad, join(root, "bad"))).toThrow("unsafe name in zip: ../escape.txt");
  });

  it("refuses a tree without the built bundle", async () => {
    const root = tree();
    rmSync(join(root, "build"), { recursive: true });
    await expect(buildZip({ root, build: false })).rejects.toThrow("missing from the zip: build/index.js");
  });
});
