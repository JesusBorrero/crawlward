import { createPrivateKey, createPublicKey, sign, verify } from "node:crypto";

/** DER prefix of an Ed25519 SubjectPublicKeyInfo; the raw 32-byte key follows it. */
export const SPKI_ED25519_PREFIX = Buffer.from("302a300506032b6570032100", "hex");

/** Base64 Ed25519 signature of the file's UTF-8 bytes (the plugin checks it with sodium_crypto_sign_verify_detached). */
export function signRegistry(json: string, privateKeyPem: string): string {
  const key = createPrivateKey(privateKeyPem);
  if (key.asymmetricKeyType !== "ed25519") throw new Error("the signing key must be an Ed25519 key");
  return sign(null, Buffer.from(json, "utf8"), key).toString("base64");
}

/** Whether `sigB64` is a valid signature of `json` by the raw 32-byte public key `publicKeyB64`. */
export function verifyRegistry(json: string, sigB64: string, publicKeyB64: string): boolean {
  const raw = Buffer.from(publicKeyB64, "base64");
  const sig = Buffer.from(sigB64, "base64");
  if (raw.length !== 32 || sig.length !== 64) return false;
  try {
    const key = createPublicKey({ key: Buffer.concat([SPKI_ED25519_PREFIX, raw]), format: "der", type: "spki" });
    return verify(null, Buffer.from(json, "utf8"), key, sig);
  } catch {
    return false;
  }
}

/** The private key from REGISTRY_SIGNING_KEY: a PEM, or base64 of a PEM (easier to paste into a CI secret). Null when unset. */
export function loadSigningKey(env: NodeJS.ProcessEnv): string | null {
  const value = env.REGISTRY_SIGNING_KEY?.trim();
  if (!value) return null;
  if (value.startsWith("-----BEGIN")) return value.endsWith("\n") ? value : `${value}\n`;
  const decoded = Buffer.from(value, "base64").toString("utf8");
  if (decoded.startsWith("-----BEGIN")) return decoded;
  throw new Error("REGISTRY_SIGNING_KEY is neither a PEM private key nor base64 of one");
}
