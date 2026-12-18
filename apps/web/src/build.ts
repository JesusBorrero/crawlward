import { resolve } from "node:path";
import { fileURLToPath } from "node:url";
import { buildSite } from "./index.js";

const root = fileURLToPath(new URL("../", import.meta.url));
const problems = buildSite(resolve(root, "public"), resolve(root, "dist"));
if (problems.length > 0) {
  console.error(`site: ${problems.length} problem(s)\n${problems.join("\n")}`);
  process.exitCode = 1;
} else {
  console.log("site: wrote dist/");
}
