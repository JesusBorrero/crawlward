-- One row per site per week (Monday, UTC, of the day the report arrived). Never an address or a country.
CREATE TABLE pings (
  install_id TEXT NOT NULL,
  week TEXT NOT NULL,
  received_at INTEGER NOT NULL,
  plugin_version TEXT NOT NULL,
  wp_version TEXT NOT NULL,
  php_version TEXT NOT NULL,
  preset TEXT NOT NULL,
  policy_customized INTEGER NOT NULL,
  blocking INTEGER NOT NULL,
  coverage TEXT NOT NULL,
  bot_hits_bucket TEXT NOT NULL,
  registry_version TEXT NOT NULL,
  PRIMARY KEY (install_id, week)
);

CREATE INDEX pings_week ON pings (week);
