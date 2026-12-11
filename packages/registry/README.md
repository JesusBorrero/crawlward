# @crawlward/registry

Builds `registry.json` (+ `registry.json.sha256`, `report.md`): every AI bot Crawlward knows,
its operator, category, robots.txt names, User-Agent tokens and verified IP ranges.
Design: [`docs/superpowers/specs/2026-12-11-t02-registry-pipeline-design.md`](../../docs/superpowers/specs/2026-12-11-t02-registry-pipeline-design.md).

## Build

```powershell
pnpm --filter @crawlward/shared build
pnpm --filter @crawlward/registry build:registry              # live sources, first build
pnpm --filter @crawlward/registry build:registry --previous https://<pages-url>/registry.json
pnpm --filter @crawlward/registry build:registry --offline    # fixtures only, no network
pnpm --filter @crawlward/registry build:registry --snapshot   # also refresh apps/wp-plugin/data/
```

Safety: a source that fails, returns no ranges, or shrinks by more than 50% keeps its previously
published data (`--previous`). Without previous data such a failure stops the build.

## Curate

- `data/operators.json`, `data/bots.json`: our data wins over the community list.
- Read `report.md` after each build: **Uncurated bots** and **Robots-only (generic name)** are the
  curation queue. Add a bot to `data/bots.json` to fix its category, operator or tokens.
- `ua_tokens: []` marks a robots.txt-only name (e.g. `Google-Extended`).

## Publish (owner, T16)

Cloudflare Pages project `crawlward-registry` (`wrangler.toml`). The `Registry` GitHub workflow runs
daily at 03:17 UTC. Configure repository variable `REGISTRY_URL` (the Pages URL) and secrets
`CLOUDFLARE_API_TOKEN`, `CLOUDFLARE_ACCOUNT_ID`; until `REGISTRY_URL` is set the workflow builds
without deploying. For the very first deploy, run it once without `--previous`.
