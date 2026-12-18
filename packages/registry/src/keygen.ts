import { existsSync, writeFileSync } from "node:fs";
import { relative, resolve, isAbsolute } from "node:path";
import { fileURLToPath } from "node:url";
import { generateKeyPairSync } from "node:crypto";
import { parseArgs } from "node:util";

const REPO_ROOT = fileURLToPath(new URL("../../../", import.meta.url));

/** A new Ed25519 pair: PKCS#8 PEM private key, and the raw 32-byte public key in base64 (the last 32 bytes of its SPKI DER). */
export function generateKeyPair(): { privateKeyPem: string; publicKeyB64: string } {
  const { privateKey, publicKey } = generateKeyPairSync("ed25519");
  const spki = publicKey.export({ type: "spki", format: "der" });
  return {
    privateKeyPem: privateKey.export({ type: "pkcs8", format: "pem" }).toString(),
    publicKeyB64: spki.subarray(spki.length - 32).toString("base64"),
  };
}

function inside(path: string, root: string): boolean {
  const norm = (p: string) => (process.platform === "win32" ? resolve(p).toLowerCase() : resolve(p));
  const rel = relative(norm(root), norm(path));
  return rel === "" || (!rel.startsWith("..") && !isAbsolute(rel));
}

/** `keygen --out <path>`: writes a new private key (mode 600) outside the repository and prints the public key. */
export function runKeygen(argv: string[], deps: { repoRoot?: string } = {}): number {
  let out: string | undefined;
  try {
    out = parseArgs({ args: argv, strict: true, options: { out: { type: "string" } } }).values.out;
  } catch (e) {
    console.error(`keygen: ${e instanceof Error ? e.message : String(e)}`);
    return 1;
  }
  if (!out) {
    console.error("keygen: give --out <path>, a file outside the repository (for example in your password manager's folder)");
    return 1;
  }
  const file = resolve(out);
  if (inside(file, deps.repoRoot ?? REPO_ROOT)) {
    console.error("keygen: the private key must be written outside the repository, so it can never be committed");
    return 1;
  }
  if (existsSync(file)) {
    console.error(`keygen: ${file} already exists; refusing to overwrite a key`);
    return 1;
  }
  const { privateKeyPem, publicKeyB64 } = generateKeyPair();
  writeFileSync(file, privateKeyPem, { mode: 0o600, flag: "wx" });
  console.log(`Private key written to ${file}. Keep a backup; store it as the REGISTRY_SIGNING_KEY secret.`);
  console.log(`Public key: ${publicKeyB64}`);
  console.log("Put it in apps/wp-plugin/includes/Registry/Keys.php:");
  console.log(`\tconst TRUSTED = array( '${publicKeyB64}' );`);
  return 0;
}

if (process.argv[1] && resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
  process.exitCode = runKeygen(process.argv.slice(2));
}
