// Local definition of done: every JS and PHP check, stopping at the first failure. Usage: pnpm verify
import { spawnSync } from "node:child_process";

const STEPS = [
  ["lint", ["lint"]],
  ["typecheck", ["typecheck"]],
  ["test", ["test", "--force"]],
  ["lint:php", ["lint:php"]],
  ["test:php", ["test:php"]],
  ["build", ["build"]],
  ["test:php:wp", ["test:php:wp"]],
  ["test:php:wp:oldest", ["test:php:wp:oldest"]],
  ["test:ui", ["test:ui"]],
  ["release", ["--filter", "@crawlward/wp-plugin", "release"]],
];

const docker = spawnSync("docker", ["info"], { stdio: "ignore" });
if (docker.error || docker.status !== 0) {
  console.error("✗ Start Docker Desktop: PHP checks need it.");
  process.exit(1);
}

for (const [name, args] of STEPS) {
  const r = spawnSync("pnpm", args, { stdio: "inherit", shell: true });
  if (r.status !== 0) {
    console.error(`✗ ${name} failed`);
    process.exit(r.status ?? 1);
  }
  console.log(`✓ ${name}`);
}
console.log("verify: all checks passed");
