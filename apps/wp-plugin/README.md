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

## Checks (all run in Docker; the host needs no PHP)

```powershell
pnpm --filter @crawlward/wp-plugin test:php      # unit tests on PHP 7.4, 8.1, 8.3
pnpm --filter @crawlward/wp-plugin test:php:wp   # WordPress tests (single site, then multisite) + real WP-CLI uninstall check
pnpm --filter @crawlward/wp-plugin lint:php      # WordPress Coding Standards + PHP 7.4 compatibility
```

Unit tests cover pure classes (no WordPress loaded); anything calling WordPress belongs in `tests/integration`.
`pnpm --filter @crawlward/wp-plugin wp-env stop` stops the WordPress containers.
