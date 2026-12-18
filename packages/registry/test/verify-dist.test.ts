import { mkdtempSync, rmSync, writeFileSync } from "node:fs";
import { tmpdir } from "node:os";
import { join } from "node:path";
import { afterEach, expect, it, vi } from "vitest";
import { generateKeyPair } from "../src/keygen.js";
import { signRegistry } from "../src/sign.js";
import { keysFromPhp, verifyDist } from "../src/verify-dist.js";

const dirs: string[] = [];
const temp = () => {
  const d = mkdtempSync(join(tmpdir(), "cw-vd-"));
  dirs.push(d);
  return d;
};
afterEach(() => {
  for (const d of dirs.splice(0)) rmSync(d, { recursive: true, force: true });
  vi.restoreAllMocks();
});

const A = "MCowBQYDK2VwAyEA+aaaaaaaaaaaaaaaaaaaaaaaaaa=";

it("reads the trusted keys from Keys.php", () => {
  expect(keysFromPhp("const TRUSTED = array();")).toEqual([]);
  expect(keysFromPhp(`\tconst TRUSTED = array( '${A}' );`)).toEqual([A]);
  expect(keysFromPhp(`const TRUSTED = array(\n\t\t'${A}', // current\n\t\t"B${A.slice(1)}",\n\t);`)).toEqual([A, `B${A.slice(1)}`]);
  expect(keysFromPhp("no keys here")).toEqual([]);
});

it("passes only when a trusted key verifies the built file", () => {
  vi.spyOn(console, "log").mockImplementation(() => {});
  vi.spyOn(console, "error").mockImplementation(() => {});
  const dist = temp();
  const pair = generateKeyPair();
  const json = '{"version":"x"}\n';
  writeFileSync(join(dist, "registry.json"), json);
  writeFileSync(join(dist, "registry.json.sig"), `${signRegistry(json, pair.privateKeyPem)}\n`);
  expect(verifyDist(dist, [pair.publicKeyB64])).toBe(0);
  expect(verifyDist(dist, [generateKeyPair().publicKeyB64])).toBe(1);
  expect(verifyDist(dist, [])).toBe(1);
  expect(verifyDist(temp(), [pair.publicKeyB64])).toBe(1);
});
