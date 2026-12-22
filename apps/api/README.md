# @crawlward/api — usage ping Worker

Receives the weekly opt-in usage report of Crawlward sites (spec §4.11) and keeps it in Cloudflare D1, to measure
gate G2. Nothing here is deployed by the build; deploying is the owner's step (T16).

## What it does

- `POST /v1/ping` takes one JSON report, checked against `PingPayloadSchema` from `@crawlward/shared` (unknown fields
  are refused). Answers: `204` stored · `400 {"error":"invalid"}` · `413` body over 2 KiB · `429` too many from one
  address (10 a minute) · `404`/`405` anything else.
- Stores one row per site per week (`week` = Monday, UTC, of the day it arrived); a second report in the same week
  replaces the first.
- Every day at 03:17 UTC, deletes weeks that began more than 730 days ago.

## What it never keeps

No IP address, country or request header. The sending address is used only as the rate limiter's key and is not
stored; request logs (`observability`) are off.

## Local use

```sh
pnpm --filter @crawlward/api test       # Vitest against a real local D1 (Miniflare)
pnpm --filter @crawlward/api db:local   # apply migrations to the local dev database
pnpm --filter @crawlward/api dev        # wrangler dev
```

## Deploying (T16, the owner)

1. `pnpm --filter @crawlward/api exec wrangler d1 create crawlward-ping --jurisdiction eu` (reports stay in the EU; this
   cannot be changed later) and put the printed id in `wrangler.toml`.
2. `pnpm --filter @crawlward/api exec wrangler d1 migrations apply crawlward-ping --remote`.
3. Check `namespace_id` of the rate limiter is not used by another limiter in the account.
4. `pnpm --filter @crawlward/api exec wrangler deploy`. It also sets up the address `ping.crawlward.com` (`routes`).

## Gate numbers

`sql/metrics.sql` holds the queries, each after a `-- name:` line. Run one with
`wrangler d1 execute crawlward-ping --remote --command "<query>"`, or the whole file with `--file sql/metrics.sql`.
