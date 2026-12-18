<?php
/**
 * Adds one visit to daily_referral.
 *
 * @package Crawlward
 */

namespace Crawlward\Referrals;

use Crawlward\Data\Days;
use Crawlward\Db\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Only a counter per day, company and page: nothing about the visitor.
 */
class Counter {

	/** Rows per day. Beyond it, visits to pages without a row go to the company's '' row ("other pages"). */
	const MAX_ROWS = 1000;

	/**
	 * Counts one visit. Never prints a database error (the caller answers a public request).
	 *
	 * @param string $operator_id Operator.
	 * @param string $path        Path as EventRow::path() returns it, so it matches crawled paths.
	 * @param int    $now         Unix time.
	 * @return bool Whether it was stored.
	 */
	public static function add( $operator_id, $path, $now ) {
		global $wpdb;
		$table      = Schema::table_names( $wpdb->prefix )['daily_referral'];
		$day        = Days::today( $now, wp_timezone() );
		$suppressed = $wpdb->suppress_errors( true );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from Schema.
		try {
			$updated = $wpdb->query(
				$wpdb->prepare(
					'UPDATE %i SET visits = visits + 1 WHERE day = %s AND operator_id = %s AND path_hash = UNHEX(%s)',
					$table,
					$day,
					$operator_id,
					md5( $path )
				)
			);
			if ( false === $updated ) {
				return false;
			}
			if ( $updated > 0 ) {
				return true;
			}
			if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE day = %s', $table, $day ) ) >= self::MAX_ROWS ) {
				$path = '';
			}
			return false !== $wpdb->query(
				$wpdb->prepare(
					'INSERT INTO %i (day, operator_id, path_hash, path, visits) VALUES (%s, %s, UNHEX(%s), %s, 1)
					ON DUPLICATE KEY UPDATE visits = visits + 1',
					$table,
					$day,
					$operator_id,
					md5( $path ),
					$path
				)
			);
		} finally {
			$wpdb->suppress_errors( $suppressed );
		}
		// phpcs:enable
	}
}
