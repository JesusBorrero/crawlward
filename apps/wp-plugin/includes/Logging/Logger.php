<?php
/**
 * Writes the current request's events row on shutdown.
 *
 * @package Crawlward
 */

namespace Crawlward\Logging;

use Crawlward\Cache\SelfTest;
use Crawlward\Db\Schema;
use Crawlward\FailSafe;
use Crawlward\Request;

defined( 'ABSPATH' ) || exit;

/**
 * Registered on `shutdown` only for classified (bot) requests.
 */
class Logger {

	/**
	 * Whether this request's row was already written (shutdown may fire twice) or is not wanted.
	 *
	 * @var bool
	 */
	private static $written = false;

	/**
	 * Shutdown callback; never throws.
	 */
	public static function shutdown() {
		FailSafe::run( array( __CLASS__, 'on_shutdown' ) );
	}

	/**
	 * Inserts one row for the classified request. Skips our own self-test, cron requests and repeated calls.
	 *
	 * @param int|null $status HTTP status served; null reads http_response_code().
	 */
	public static function on_shutdown( $status = null ) {
		$classification = Request::classification();
		if ( self::$written || null === $classification || SelfTest::BOT_ID === $classification->bot_id || wp_doing_cron() ) {
			return;
		}
		self::$written = true;
		global $wpdb;
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- EventRow reduces REQUEST_URI to a capped, filtered path.
		$server = $_SERVER;
		$now    = isset( $server['REQUEST_TIME'] ) ? (int) $server['REQUEST_TIME'] : time();
		$row    = EventRow::build( $classification, Request::action(), $server, null === $status ? http_response_code() : $status, $now );
		$table  = Schema::table_names( $wpdb->prefix )['events'];
		// One plain query: $wpdb->insert() would first run SHOW FULL COLUMNS once per PHP process to check
		// charsets. Every value is ASCII (registry ids, ASCII path, hex IP), so that check is not needed.
		$ip = null === $row['ip_trunc'] ? 'NULL' : $wpdb->prepare( 'UNHEX(%s)', bin2hex( $row['ip_trunc'] ) );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from Schema, $ip prepared above.
		$sql = $wpdb->prepare(
			"INSERT INTO {$table} (ts, bot_id, operator_id, category, verification, action, path, status, behind_proxy, ip_trunc)
			VALUES (%s, %s, %s, %s, %d, %d, %s, %d, %d, {$ip})",
			$row['ts'],
			$row['bot_id'],
			$row['operator_id'],
			$row['category'],
			$row['verification'],
			$row['action'],
			$row['path'],
			$row['status'],
			$row['behind_proxy']
		);
		// phpcs:enable
		// A failed insert must not print a database error into the bot's page (WP_DEBUG display on).
		$suppressed = $wpdb->suppress_errors( true );
		$wpdb->query( $sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
		$wpdb->suppress_errors( $suppressed );
	}

	/**
	 * Keeps this request out of the log (the referral endpoint: not a page).
	 */
	public static function skip() {
		self::$written = true;
	}

	/**
	 * Clears per-request state (tests).
	 */
	public static function reset() {
		self::$written = false;
	}
}
