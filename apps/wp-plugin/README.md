# Crawlward WordPress plugin

PHP 7.4+, WordPress 6.4+, single site. No runtime dependencies: `composer.json` holds dev tooling only.
Design: [`docs/superpowers/specs/2026-12-11-t03-plugin-skeleton-design.md`](../../docs/superpowers/specs/2026-12-11-t03-plugin-skeleton-design.md).

## Layout

- `crawlward.php`: header, constants, autoloader, `Plugin::boot()`.
- `includes/`: namespaced classes, PSR-4 (`Crawlward\Db\Schema` → `includes/Db/Schema.php`).
- `uninstall.php`: runs `Lifecycle\Uninstaller` without loading the plugin (that is how WordPress uninstalls).
  Modules that change things outside our tables add their undo step to `Uninstaller::TASKS`.
- `data/registry.snapshot.json`: bundled bot registry (from `packages/registry`).
- `includes/Net`, `includes/Detection`: client IP, User-Agent matching, IP-range verification (pure, unit-tested).
- `includes/Registry`: compiles the registry into options (`crawlward_matcher` autoloaded, `crawlward_registry_index`,
  `crawlward_ranges_{bot}`), installed on activation, plugin update and admin loads — never during a visitor's request.
  A human request reads only `crawlward_matcher` (no query) and runs one regex; the result is in `Request::classification()`.
  Design: [`T04`](../../docs/superpowers/specs/2026-12-12-t04-detection-verification-design.md).

- `includes/Rest`: admin API under `/wp-json/crawlward/v1/`, administrators only. Bodies are described once, in
  `packages/shared/src/admin.ts`; the WordPress tests check real answers against those schemas. Rules change only through
  `Policy\Writer`. Design: [`T11`](../../docs/superpowers/specs/2026-12-16-t11-admin-rest-api-design.md).

  | Route | Methods |
  |---|---|
  | `/overview`, `/operators`, `/bots`, `/bots/{id}`, `/pages` (`?days=7\|30`) | GET |
  | `/rules` | GET, POST |
  | `/rules/preset`, `/rules/enforcement`, `/rules/bots/{id}` | POST |
  | `/suggestions/{company}/accept`, `/suggestions/{company}/dismiss` | POST |
  | `/settings`, `/onboarding` | GET, POST |
  | `/health` | GET |
  | `/health/checks/{cache\|cache_config\|referrals\|llms\|registry}` | POST |
  | `/export/{bots\|pages\|visitors}` (`?from=&to=`) | GET (CSV) |

## Admin screens
TypeScript and React in `admin/src`, built by `pnpm --filter @crawlward/wp-plugin build` into `build/` (git-ignored; `start` rebuilds on
every change). The page uses the React and the components of the WordPress it runs on (6.4 and newer).
Design: [`T12`](../../docs/superpowers/specs/2026-12-16-t12-admin-ui-design.md).

- `src/app`: the frame: address, loading, changes with their questions, messages. `src/screens`: one file per tab, and setup.
- `src/parts`: pieces of screens. `src/logic`: pure decisions (headline, rules form, warnings). `src/words.ts`: the words for every code
  the server sends.
- `admin/test`: component tests, with answers checked against the API schemas. `e2e`: browser tests on a real site.
- `includes/Admin`: menu item, the page with its start values, and opening setup once after activation.

**Made-up data** for the local test site (http://localhost:8888, after `wp-env start`). It replaces everything Crawlward stored there and
refuses to run on a site that is not `local`:

```sh
pnpm --filter @crawlward/wp-plugin demo busy        # 30 days of visits, suggestions, nothing blocked
pnpm --filter @crawlward/wp-plugin demo blocking    # the same with rules in force and exceptions
pnpm --filter @crawlward/wp-plugin demo first-week  # 3 days after installing
pnpm --filter @crawlward/wp-plugin demo problems    # as many warnings as can exist together
pnpm --filter @crawlward/wp-plugin demo new         # just installed: setup opens
pnpm --filter @crawlward/wp-plugin demo reset       # no data, setup finished
pnpm --filter @crawlward/wp-plugin demo:email       # writes the weekly email about that data to email-preview/, sends nothing
```

## Checks (all run in Docker; the host needs no PHP)

```powershell
pnpm --filter @crawlward/wp-plugin test:php      # unit tests on PHP 7.4, 8.1, 8.3
pnpm --filter @crawlward/wp-plugin test:php:wp   # WordPress tests (single site, then multisite), real WP-CLI uninstall, then admin API, referrals and cache over HTTP
pnpm --filter @crawlward/wp-plugin test:ui       # the admin screens in Chromium, on the newest WordPress and on 6.4 with PHP 7.4
pnpm --filter @crawlward/wp-plugin lint:php      # WordPress Coding Standards + PHP 7.4 compatibility
pnpm --filter @crawlward/wp-plugin release       # the zip on a fresh WordPress (port 8908): Plugin Check, uninstall, .pot current
```

Unit tests cover pure classes (no WordPress loaded); anything calling WordPress belongs in `tests/integration`.
The browser tests need Chromium once: `pnpm --filter @crawlward/wp-plugin exec playwright install chromium`. One site or one file alone:
`node scripts/wp.mjs ui newest setup`. They replace the data of the local site and leave it empty.
One HTTP check alone: `node scripts/wp.mjs admin|referrals|cache`. `node scripts/wp.mjs schemas` copies the API schemas into
`tests/integration/schemas/` (git-ignored); the full run does it first.
`pnpm --filter @crawlward/wp-plugin wp-env stop` stops the WordPress containers.

## Release

```powershell
pnpm --filter @crawlward/wp-plugin package             # dist/crawlward-<version>.zip + .sha256 (release candidate)
pnpm --filter @crawlward/wp-plugin package --release   # the same, refused while includes/Registry/Keys.php trusts no key
pnpm --filter @crawlward/wp-plugin pot                 # languages/crawlward.pot from PHP and the admin TypeScript
```

The zip takes only the paths in `scripts/package.mjs` `ALLOW`, so a new development file never ships by accident. It
carries the readable source of the admin screens (`admin/src`, and `packages/shared/src` as `admin/shared`) beside the
bundle, as WordPress.org asks. `pnpm verify` ends with `release`: the zip is unpacked into its own fresh WordPress
(`.wp-env.release.json`) with Plugin Check installed by WP-CLI, runtime checks included. A run that does not finish
fails, so does any error, and so does any warning beyond those listed with their count and reason in
`scripts/plugin-check-accepted.json`. Then it uninstalls the plugin and checks nothing is left. The `.pot` check ignores
line numbers in references, so only new or changed strings ask for `pnpm pot`.
