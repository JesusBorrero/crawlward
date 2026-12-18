# Changelog

All notable changes to Crawlward are written down here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and versions follow
[Semantic Versioning](https://semver.org/).

## [0.1.0] - unreleased

### Added
- AI bot analytics: visits per bot and per company, with the pages they read, stored on the site itself.
- Verification of bots against the addresses their companies publish; fake bots counted apart and optionally blocked.
- Rules by intent (Open, Balanced, Strict presets; per kind of bot or per bot), enforced with a real 403 and written
  into robots.txt. Search engines stay allowed unless confirmed otherwise.
- Counting of visitors sent by AI assistants (no cookies, no IDs) and the crawl-to-visit ratio per company.
- Cache coverage: a self-test of the site's pages, detection of host and CDN caches, and optional configuration of
  WP Rocket, W3 Total Cache, WP Super Cache, LiteSpeed Cache and WP Fastest Cache so bot visits reach WordPress.
- Optional /llms.txt.
- Weekly email summary (off by default).
- Health screen with every problem, what it means and how to fix it.
- CSV downloads of the daily totals (bots, pages, visitors).
- Opt-in anonymous usage numbers, with the exact report shown before anything is sent.
- Bot list updates that are signed (Ed25519), checksummed and fetched over HTTPS only.
- Works on multisite (cache plugin configuration on single sites only); full clean-up on uninstall.
