<?php
/**
 * Writes the current request's events row on shutdown.
 *
 * @package Crawlward
 */

namespace Crawlward\Logging;

use Crawlward\Db\Schema;
use Crawlward\FailSafe;
use Crawlward\Request;

defined( 'ABSPATH' ) || exit;

/**
 * Registered on `shutdown` only for classified (bot) requests.
 */
class Logger {

	/**
	 * Whether this request's row was already written (shutdown may fire twice).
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
	 * Inserts one row for the classified request. Skips cron requests and repeated calls.
	 *
	 * @param int|null $status HTTP status served; null reads http_response_code().
	 */
	public static function on_shutdown( $status = null ) {
		$classification = Request::classification();
		if ( self::$written || null === $classification || wp_doing_cron() ) {
			return;
		}
		self::$written = true;
		global $wpdb;
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- EventRow reduces REQUEST_URI to a capped, filtered path.
		$server = $_SERVER;
		$now    = isset( $server['REQUEST_TIME'] ) ? (int) $server['REQUEST_TIME'] : time();
		$row    = EventRow::build( $classification, Request::action(), $server, null === $status ? http_response_code() : $status, $now );
		if ( null === $row['ip_trunc'] ) {
			unset( $row['ip_trunc'] );
		}
		$formats = array();
		foreach ( array_keys( $row ) as $column ) {
			$formats[] = in_array( $column, array( 'verification', 'action', 'status', 'behind_proxy' ), true ) ? '%d' : '%s';
		}
		$wpdb->insert( Schema::table_names( $wpdb->prefix )['events'], $row, $formats ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
	}

	/**
	 * Clears per-request state (tests).
	 */
	public static function reset() {
		self::$written = false;
	}
}
