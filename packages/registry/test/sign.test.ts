import { generateKeyPairSync } from "node:crypto";
import { describe, expect, it } from "vitest";
import { generateKeyPair } from "../src/keygen.js";
import { loadSigningKey, signRegistry, verifyRegistry } from "../src/sign.js";

const JSON_TEXT = '{"version":"2026.12.18-abcdef12","bots":[]}\n';

describe("signRegistry / verifyRegistry", () => {
  it("round-trips with the generated pair", () => {
    const { privateKeyPem, publicKeyB64 } = generateKeyPair();
    const sig = signRegistry(JSON_TEXT, privateKeyPem);
    expect(Buffer.from(sig, "base64")).toHaveLength(64);
    expect(verifyRegistry(JSON_TEXT, sig, publicKeyB64)).toBe(true);
  });

  it("fails for changed text, another key or garbage", () => {
    const { privateKeyPem, publicKeyB64 } = generateKeyPair();
    const sig = signRegistry(JSON_TEXT, privateKeyPem);
    expect(verifyRegistry(JSON_TEXT.replace("[]", "[ ]"), sig, publicKeyB64)).toBe(false);
    expect(verifyRegistry(JSON_TEXT, sig, generateKeyPair().publicKeyB64)).toBe(false);
    expect(verifyRegistry(JSON_TEXT, "not base64!", publicKeyB64)).toBe(false);
    expect(verifyRegistry(JSON_TEXT, sig, "short")).toBe(false);
  });

  it("refuses a key that is not Ed25519", () => {
    const { privateKey } = generateKeyPairSync("ec", { namedCurve: "P-256" });
    expect(() => signRegistry(JSON_TEXT, privateKey.export({ type: "pkcs8", format: "pem" }).toString())).toThrow(/Ed25519/);
  });
});

describe("loadSigningKey", () => {
  it("accepts a PEM, a base64 PEM, and nothing", () => {
    const { privateKeyPem } = generateKeyPair();
    expect(loadSigningKey({ REGISTRY_SIGNING_KEY: privateKeyPem })).toBe(privateKeyPem);
    expect(loadSigningKey({ REGISTRY_SIGNING_KEY: Buffer.from(privateKeyPem).toString("base64") })).toBe(privateKeyPem);
    expect(loadSigningKey({})).toBeNull();
    expect(loadSigningKey({ REGISTRY_SIGNING_KEY: "  " })).toBeNull();
  });

  it("throws on a value that is neither", () => {
    expect(() => loadSigningKey({ REGISTRY_SIGNING_KEY: "nonsense" })).toThrow(/REGISTRY_SIGNING_KEY/);
  });
});
