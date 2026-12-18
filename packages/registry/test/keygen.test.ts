import { existsSync, mkdtempSync, readFileSync, rmSync, statSync, writeFileSync } from "node:fs";
import { tmpdir } from "node:os";
import { join } from "node:path";
import { afterEach, expect, it, vi } from "vitest";
import { runKeygen } from "../src/keygen.js";
import { signRegistry, verifyRegistry } from "../src/sign.js";

const dirs: string[] = [];
const temp = () => {
  const d = mkdtempSync(join(tmpdir(), "cw-keygen-"));
  dirs.push(d);
  return d;
};
afterEach(() => {
  for (const d of dirs.splice(0)) rmSync(d, { recursive: true, force: true });
  vi.restoreAllMocks();
});

function capture() {
  const out: string[] = [];
  vi.spyOn(console, "log").mockImplementation((line: string) => void out.push(line));
  vi.spyOn(console, "error").mockImplementation((line: string) => void out.push(line));
  return out;
}

it("refuses a path inside the repository", () => {
  const repo = temp();
  const out = capture();
  expect(runKeygen(["--out", join(repo, "keys", "x.pem")], { repoRoot: repo })).toBe(1);
  expect(existsSync(join(repo, "keys", "x.pem"))).toBe(false);
  expect(out.join("\n")).toMatch(/outside the repository/);
});

it("refuses an existing file and a missing --out", () => {
  const dir = temp();
  writeFileSync(join(dir, "k.pem"), "old");
  capture();
  expect(runKeygen(["--out", join(dir, "k.pem")], { repoRoot: temp() })).toBe(1);
  expect(readFileSync(join(dir, "k.pem"), "utf8")).toBe("old");
  expect(runKeygen([], { repoRoot: temp() })).toBe(1);
});

it("writes the private key outside and prints a public key that verifies it", () => {
  const dir = temp();
  const out = capture();
  const file = join(dir, "registry-signing.pem");
  expect(runKeygen(["--out", file], { repoRoot: temp() })).toBe(0);
  const pem = readFileSync(file, "utf8");
  expect(pem).toMatch(/^-----BEGIN PRIVATE KEY-----/);
  if (process.platform !== "win32") expect(statSync(file).mode & 0o777).toBe(0o600);
  const printed = out.join("\n");
  const match = /const TRUSTED = array\( '([A-Za-z0-9+/=]{44})' \);/.exec(printed);
  expect(match).not.toBeNull();
  const text = '{"a":1}';
  expect(verifyRegistry(text, signRegistry(text, pem), match![1]!)).toBe(true);
  expect(printed).not.toContain("PRIVATE KEY");
});
