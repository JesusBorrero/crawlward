// Writes the weekly email of the local test site to email-preview/, without sending it.
// Usage: pnpm --filter @crawlward/wp-plugin demo:email
import { mkdirSync, writeFileSync } from "node:fs";
import { fileURLToPath } from "node:url";
import { wp } from "./demo.mjs";

const r = wp(["eval-file", "wp-content/plugins/wp-plugin/scripts/email-preview.php"]);
if (r.code !== 0) {
  console.error(r.err || r.out || "the email could not be made");
  process.exit(1);
}
const { subject, html, text } = JSON.parse(r.out.split(/\r?\n/).pop());
const folder = new URL("../email-preview/", import.meta.url);
mkdirSync(folder, { recursive: true });
writeFileSync(new URL("index.html", folder), html);
writeFileSync(new URL("email.txt", folder), `Subject: ${subject}\n\n${text}`);
console.log(`${subject}\n${fileURLToPath(folder)}`);
