-- Gate numbers from the usage ping (spec §2.3, §4.11). Each query stands alone and starts after a "-- name:" line.
-- A site is active when its latest report arrived in the last 14 days; numbers about sites read that latest report.
-- Run one: wrangler d1 execute crawlward-ping --remote --command "<query>"; all: --file sql/metrics.sql

-- name: active_sites
-- How many sites report.
WITH latest AS (
  SELECT p.* FROM pings p
  JOIN (SELECT install_id, MAX(received_at) AS received_at FROM pings GROUP BY install_id) m USING (install_id, received_at)
  WHERE p.received_at >= unixepoch('now') - 14 * 86400
)
SELECT COUNT(*) AS active FROM latest;

-- name: g2
-- G2: share of active sites with blocking on (the default is only watching). "changed": blocking on and rules other
-- than plain Balanced (another preset, or customized), the stricter reading.
WITH latest AS (
  SELECT p.* FROM pings p
  JOIN (SELECT install_id, MAX(received_at) AS received_at FROM pings GROUP BY install_id) m USING (install_id, received_at)
  WHERE p.received_at >= unixepoch('now') - 14 * 86400
)
SELECT
  COUNT(*) AS active,
  SUM(blocking) AS blocking,
  ROUND(100.0 * SUM(blocking) / COUNT(*), 1) AS blocking_pct,
  SUM(blocking = 1 AND (preset <> 'balanced' OR policy_customized = 1)) AS changed,
  ROUND(100.0 * SUM(blocking = 1 AND (preset <> 'balanced' OR policy_customized = 1)) / COUNT(*), 1) AS changed_pct
FROM latest;

-- name: by_policy
-- Active sites by starting point, whether it was changed, and whether blocking is on.
WITH latest AS (
  SELECT p.* FROM pings p
  JOIN (SELECT install_id, MAX(received_at) AS received_at FROM pings GROUP BY install_id) m USING (install_id, received_at)
  WHERE p.received_at >= unixepoch('now') - 14 * 86400
)
SELECT preset, policy_customized, blocking, COUNT(*) AS sites FROM latest
GROUP BY preset, policy_customized, blocking ORDER BY sites DESC;

-- name: by_coverage
-- Active sites by whether bot visits reach the plugin past the page cache.
WITH latest AS (
  SELECT p.* FROM pings p
  JOIN (SELECT install_id, MAX(received_at) AS received_at FROM pings GROUP BY install_id) m USING (install_id, received_at)
  WHERE p.received_at >= unixepoch('now') - 14 * 86400
)
SELECT coverage, COUNT(*) AS sites FROM latest GROUP BY coverage ORDER BY sites DESC;

-- name: by_bucket
-- Active sites by bot visits in their last 7 days.
WITH latest AS (
  SELECT p.* FROM pings p
  JOIN (SELECT install_id, MAX(received_at) AS received_at FROM pings GROUP BY install_id) m USING (install_id, received_at)
  WHERE p.received_at >= unixepoch('now') - 14 * 86400
)
SELECT bot_hits_bucket, COUNT(*) AS sites FROM latest GROUP BY bot_hits_bucket
ORDER BY CASE bot_hits_bucket WHEN '0' THEN 0 WHEN '1-100' THEN 1 WHEN '100-1k' THEN 2 WHEN '1k-10k' THEN 3 ELSE 4 END;

-- name: by_version
-- Active sites by Crawlward, WordPress, PHP and bot list version.
WITH latest AS (
  SELECT p.* FROM pings p
  JOIN (SELECT install_id, MAX(received_at) AS received_at FROM pings GROUP BY install_id) m USING (install_id, received_at)
  WHERE p.received_at >= unixepoch('now') - 14 * 86400
)
SELECT 'crawlward' AS of, plugin_version AS version, COUNT(*) AS sites FROM latest GROUP BY plugin_version
UNION ALL SELECT 'wordpress', wp_version, COUNT(*) FROM latest GROUP BY wp_version
UNION ALL SELECT 'php', php_version, COUNT(*) FROM latest GROUP BY php_version
UNION ALL SELECT 'bot_list', registry_version, COUNT(*) FROM latest GROUP BY registry_version
ORDER BY of, sites DESC;

-- name: g2_by_week
-- G2 week by week, over every site that reported that week.
SELECT
  week,
  COUNT(*) AS sites,
  SUM(blocking) AS blocking,
  ROUND(100.0 * SUM(blocking) / COUNT(*), 1) AS blocking_pct
FROM pings GROUP BY week ORDER BY week;

-- name: retention
-- Sites by the week they first reported (cohort), and how many still reported k weeks later.
WITH first AS (SELECT install_id, MIN(week) AS cohort FROM pings GROUP BY install_id)
SELECT f.cohort, CAST((julianday(p.week) - julianday(f.cohort)) / 7 AS INTEGER) AS weeks_later, COUNT(*) AS sites
FROM pings p JOIN first f USING (install_id)
GROUP BY f.cohort, weeks_later ORDER BY f.cohort, weeks_later;
