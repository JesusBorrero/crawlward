import { PRESETS } from "../../src/policy.js";

const rule = { action: "block", reason: "category", override: null };
const enforcement = { on: true, dormant_rules: false, allows_all: false };
const period = { from: "2026-12-06", to: "2026-12-12" };
const meta = { period: { ...period, days: 7 }, updated_at: 1765512000, data_since: "2026-12-01", counting: "working", enforcement };
const ratio = { operator_id: "openai", name: "OpenAI", read: 1240, blocked: 0, visits: 3, ratio: 413.3333, state: "ratio", search_excluded: false, since: null };
const suggestion = {
  operator_id: "openai", name: "OpenAI", reason: "ratio", read: 1240, visits: 3, ratio: 413.3333,
  block: [{ id: "gptbot", name: "GPTBot" }], keep: [{ id: "oai-searchbot", name: "OAI-SearchBot" }],
  period, search_excluded: false,
};
const botRow = {
  id: "gptbot", name: "GPTBot", operator_id: "openai", operator_name: "OpenAI", category: "training", docs_url: null,
  in_registry: true, robots_only: false, verifiable: true, verified: 5, unverifiable: 0, fake: 2, blocked: 1, read: 4, rule,
};
const cache = {
  enabled: true,
  adapters: [{ id: "wp_rocket", name: "WP Rocket", active: true, supported: true, added_count: 160, applied: 1765512000, error: null, pending_revert: false, pending_rules: false }],
  hosts: ["cloudflare"], search_engines_cached: true, multisite_unsupported: false,
  selftest: {
    result: "ok", time: 1765512000, hosts: [],
    pages: [{ url: "https://example.test/", results: [{ result: "ok", reason: null, http: 200 }], cache_headers: { "cf-cache-status": "HIT" } }],
  },
};
const llms = { enabled: true, mode: "virtual", conflicts: [], check: { result: "ours", http: 200, time: 1765512000 } };
const settings = {
  retention_days: 30, email_enabled: false, trusted_header: null, usage_ping: false, llms_txt: false,
  registry_sync: true, cache_autoconfig: false, referral_tracking: true,
};
const robotsConflict = { token: "CloudVertexBot", blocked: [{ id: "cloudvertexbot", name: "CloudVertexBot" }], allowed: [{ id: "google-cloudvertexbot", name: "Google-CloudVertexBot" }] };
const health = {
  warnings: [{ code: "proxy", data: { total: 10, behind_proxy: 9, suggested_header: "X-Forwarded-For" } }],
  cache, llms,
  referrals: { status: "working", result: "ok", time: 1765512000, broken: null },
  robots: { mode: "virtual", conflicts: [robotsConflict] },
  ip: { trusted_header: null, visits: { total: 10, behind_proxy: 9 }, headers_present: ["X-Forwarded-For"], suggested_header: "X-Forwarded-For" },
  spoof_gate: { on: true, companies: [{ operator_id: "openai", name: "OpenAI", state: "active", last_verified: 1765512000, fake: 2 }] },
  registry: { version: "2026.12.11-1", source: "bundled", sync: true, last_sync: null, last_attempt: null, last_error: null, install_error: null, signed_build: true, signature_failed: false },
  system: { db_expected: 3, db_installed: 3, updated_at: 1765512000 },
};

/** One filled answer per admin response. */
export const ADMIN_SAMPLES = {
  overview: {
    meta, ratio_period: period, operators: [ratio], suggestions: [suggestion],
    totals: { ai_visits: 8, ai_verified: 5, ai_unverifiable: 3, ai_read: 7, search_visits: 7, fake: 2, blocked: 1 },
    turned_away: { type: "company", share: "all", name: "OpenAI", count: 1 },
    coverage: { result: "ok", time: 1765512000 }, warnings: health.warnings,
  },
  operators: {
    meta, ratio_period: period, bot_list: true, suggestions: [],
    operators: [{
      operator_id: "openai", name: "OpenAI", grouped: false, ai_visits: 8, search_visits: 0, fake: 2, blocked: 1, policy: "mixed",
      bots: [{ id: "gptbot", name: "GPTBot", category: "training", robots_only: false, in_registry: true, visits: 8, rule }], ratio,
    }],
  },
  bots: { meta, bots: [botRow] },
  bot: { meta, bot: botRow, series: [{ day: "2026-12-11", counts: { verified: 5, unverifiable: 0, fake: 2, blocked: 1, read: 4 } }, { day: "2026-12-12", counts: null }] },
  pages: {
    meta, report_period: period,
    pages: [{ path: "/caf%C3%A9", label: "/café", url: "https://example.test/caf%C3%A9", reads: 3, visits: null, by_category: { training: 3, ai_search: 0, user_fetch: 0, ai_other: 0, scraper: 0 } }],
    visited: [{ path: "/a", label: "/a", url: "https://example.test/a", visits: 2 }],
  },
  rules: {
    enforcement, policy: PRESETS.balanced, policy_invalid: false, presets: PRESETS,
    bots: [{ id: "gptbot", name: "GPTBot", operator_name: "OpenAI", category: "training", robots_only: false, rule }],
    robots: { mode: "virtual", block: "# BEGIN Crawlward\n", training_signal: true, conflicts: [robotsConflict] },
    llms: { ...llms, preview: null },
  },
  settings,
  "settings-saved": { settings, cache },
  onboarding: { completed_at: null, cache, presets: PRESETS, enforcement, settings },
  suggestions: { suggestions: [suggestion], enforcement },
  health,
  email: { to: "anna@example.test", last: { time: 1765512000, ok: true, error: null }, next: 1765785600 },
  "email-test": { to: "anna@example.test", last: { time: 1765512000, ok: false, error: "No route to host" }, next: null, ok: false },
  check: { outcome: "ok", health },
  "usage-ping": {
    on: false,
    payload: {
      install_id: "3f1c2b8e-9a4d-4e6f-8b7a-1c2d3e4f5a6b",
      plugin_version: "0.1.0",
      wp_version: "6.7.1",
      php_version: "8.3.14",
      preset: "balanced",
      policy_customized: false,
      blocking: false,
      coverage: "unknown",
      bot_hits_bucket: "0",
      registry_version: "2026.12.11-1",
    },
    example: true,
    error: null,
    last: null,
    next: null,
  },
};
