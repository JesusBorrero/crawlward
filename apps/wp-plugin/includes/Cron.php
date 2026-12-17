<?php
/**
 * Names of every scheduled hook the plugin may register (later tickets schedule them).
 *
 * @package Crawlward
 */

namespace Crawlward;

defined( 'ABSPATH' ) || exit;

/**
 * Deactivation clears all of these.
 */
class Cron {

	const HOOKS = array( 'crawlward_rollup', 'crawlward_retention', 'crawlward_registry_sync', 'crawlward_weekly_email', 'crawlward_selftest', 'crawlward_selftest_once', 'crawlward_llms_check', 'crawlward_usage_ping' );
}
