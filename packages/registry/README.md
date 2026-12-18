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
- `data/aliases.json`: upstream operator names (lowercase) → curated operator id.
- `data/known-user-agents.json`: real User-Agents of curated bots and of ordinary clients. Uncurated
  tokens matching any of them are dropped (**Token collisions** in the report); curated tokens must
  never match an ordinary client (tested).
- `data/exclusions.json`: community-list names we never publish, with the reason (exact name, any case).
- `data/other-crawlers.json`: well-known crawlers outside our list. Some crawlers look for a robots.txt name
  anywhere inside their own, so a name that occurs inside one of these is left out (**Left out** in the report)
  or, when curated, stops the build. Add crawlers that site owners must not lose; never a name that contains a
  curated one (e.g. `Googlebot-Image`).

## Publish (owner, T16)

Cloudflare Pages project `crawlward-registry` (`wrangler.toml`). The `Registry` GitHub workflow runs
daily at 03:17 UTC. Configure repository variable `REGISTRY_URL` (the Pages URL) and secrets
`CLOUDFLARE_API_TOKEN`, `CLOUDFLARE_ACCOUNT_ID`; until `REGISTRY_URL` is set the workflow builds
without deploying. For the very first deploy, run the workflow manually with **bootstrap** ticked: it
builds without `--previous` (the site does not exist yet). The previous-registry fetch is retried 3 times.

## Signing (owner, T16)

Each build signs `registry.json` with Ed25519 and writes `dist/registry.json.sig` (base64, one line). The plugin
downloads the file, its `.sha256` and its `.sig`, and installs it only when a key in
`apps/wp-plugin/includes/Registry/Keys.php` (`TRUSTED`) verifies the signature. The checksum catches a damaged
download; the signature proves the list came from you, even if the host serving it were taken over.

1. Make the key pair once, **outside the repository** (the command refuses a path inside it and never overwrites a
   file):

   ```
   pnpm --filter @crawlward/registry keygen --out <path outside the repo>/crawlward-registry-signing.pem
   ```

   It prints the public key and the `const TRUSTED = array( '…' );` line for `Keys.php`.
2. Store the private key as the repository secret `REGISTRY_SIGNING_KEY` (the PEM as is, or base64 of it), and keep a
   backup in your password manager. Without the backup, a lost key means shipping a plugin update with a new key.
3. Put the public key in `Keys.php` and release the plugin with it.

Without `REGISTRY_SIGNING_KEY` the build still works and the report says `Signed: no`. Once `REGISTRY_URL` is set, the
workflow refuses to deploy unless `registry.json.sig` exists and a key in `Keys.php` verifies it
(`pnpm --filter @crawlward/registry verify-dist dist`).

**Changing the key:** add the new public key to `TRUSTED` next to the old one and release the plugin; switch the
secret once most sites run that release; drop the old key in a later release.

`dist/_headers` (copied from `public/_headers`) makes Cloudflare Pages send HSTS and `nosniff` with every file.
