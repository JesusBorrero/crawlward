import { createHash } from "node:crypto";
import { existsSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from "node:fs";
import { tmpdir } from "node:os";
import { join } from "node:path";
import { afterEach, describe, expect, it, vi } from "vitest";
import { runCli } from "../src/cli.js";
import { generateKeyPair } from "../src/keygen.js";
import { verifyRegistry } from "../src/sign.js";

const dirs: string[] = [];
const temp = () => {
  const d = mkdtempSync(join(tmpdir(), "cw-cli-"));
  dirs.push(d);
  return d;
};
afterEach(() => {
  for (const d of dirs.splice(0)) rmSync(d, { recursive: true, force: true });
  vi.restoreAllMocks();
});
const now = () => new Date("2026-12-11T03:17:00Z");
const quiet = () => {
  vi.spyOn(console, "log").mockImplementation(() => {});
  vi.spyOn(console, "error").mockImplementation(() => {});
};

describe("runCli", () => {
  it("--offline writes registry.json, a matching .sha256 and report.md", async () => {
    quiet();
    const out = temp();
    expect(await runCli(["--offline", "--out", out], { now })).toBe(0);
    const json = readFileSync(join(out, "registry.json"), "utf8");
    const hex = createHash("sha256").update(json, "utf8").digest("hex");
    expect(readFileSync(join(out, "registry.json.sha256"), "utf8")).toBe(`${hex}  registry.json\n`);
    expect(readFileSync(join(out, "report.md"), "utf8")).toMatch(/^# Registry build/);
  });

  it("signs registry.json when REGISTRY_SIGNING_KEY is set, and copies _headers", async () => {
    quiet();
    const out = temp();
    const pair = generateKeyPair();
    expect(await runCli(["--offline", "--out", out], { now, env: { REGISTRY_SIGNING_KEY: pair.privateKeyPem } })).toBe(0);
    const json = readFileSync(join(out, "registry.json"), "utf8");
    const sig = readFileSync(join(out, "registry.json.sig"), "utf8");
    expect(sig.endsWith("\n")).toBe(true);
    expect(verifyRegistry(json, sig.trim(), pair.publicKeyB64)).toBe(true);
    expect(readFileSync(join(out, "_headers"), "utf8")).toContain("Strict-Transport-Security: max-age=31536000; includeSubDomains");
  });

  it("without a key: no .sig, and the report says so", async () => {
    const lines: string[] = [];
    vi.spyOn(console, "log").mockImplementation((line: string) => void lines.push(line));
    const out = temp();
    expect(await runCli(["--offline", "--out", out], { now, env: {} })).toBe(0);
    expect(existsSync(join(out, "registry.json.sig"))).toBe(false);
    expect(lines.join("\n")).toContain("Signed: no (REGISTRY_SIGNING_KEY not set)");
    expect(readFileSync(join(out, "report.md"), "utf8")).toContain("Signed: no (REGISTRY_SIGNING_KEY not set)");
  });

  it("--snapshot also writes the plugin snapshot under the repo root", async () => {
    quiet();
    const root = temp();
    expect(await runCli(["--offline", "--out", join(root, "dist"), "--snapshot"], { now, root })).toBe(0);
    const data = join(root, "apps", "wp-plugin", "data");
    expect(existsSync(join(data, "registry.snapshot.json"))).toBe(true);
    const json = readFileSync(join(data, "registry.snapshot.json"), "utf8");
    const hex = createHash("sha256").update(json, "utf8").digest("hex");
    expect(readFileSync(join(data, "registry.snapshot.json.sha256"), "utf8")).toBe(`${hex}  registry.snapshot.json\n`);
  });

  it("--previous <path> is used as fallback", async () => {
    quiet();
    const first = temp();
    await runCli(["--offline", "--out", first], { now });
    const out = temp();
    expect(await runCli(["--offline", "--out", out, "--previous", join(first, "registry.json")], { now })).toBe(0);
  });

  it("exits 1 when --previous cannot be read or is invalid", async () => {
    quiet();
    const bad = join(temp(), "bad.json");
    writeFileSync(bad, '{"not":"a registry"}');
    expect(await runCli(["--offline", "--out", temp(), "--previous", bad], { now })).toBe(1);
    expect(await runCli(["--offline", "--out", temp(), "--previous", join(temp(), "missing.json")], { now })).toBe(1);
  });

  it("exits 1 on an unknown flag", async () => {
    quiet();
    expect(await runCli(["--nope"], { now })).toBe(1);
  });
});

describe("--previous retries", () => {
  it("retries a transient failure fetching the previous registry", async () => {
    quiet();
    const first = temp();
    await runCli(["--offline", "--out", first], { now });
    const body = readFileSync(join(first, "registry.json"), "utf8");
    let calls = 0;
    const fetch = async () => {
      calls++;
      return calls < 3
        ? { ok: false, status: 503, text: async () => "" }
        : { ok: true, status: 200, text: async () => body };
    };
    const code = await runCli(["--offline", "--out", temp(), "--previous", "https://example.test/registry.json"], {
      now,
      fetch,
      sleep: async () => {},
    });
    expect(code).toBe(0);
    expect(calls).toBe(3);
  });
});
