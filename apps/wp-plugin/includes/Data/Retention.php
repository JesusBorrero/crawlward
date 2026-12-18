<?php
/**
 * Raw event retention.
 *
 * @package Crawlward
 */

namespace Crawlward\Data;

use Crawlward\Db\Schema;
use Crawlward\FailSafe;
use Crawlward\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Retention setting and purge.
 */
class Retention {

	const MIN_DAYS     = 7;
	const MAX_DAYS     = 90;
	const DEFAULT_DAYS = 30;
	const BATCH        = 5000;
	const MAX_BATCHES  = 200;

	/**
	 * Cron callback.
	 */
	public static function hook() {
		FailSafe::run(
			function () {
				self::purge( time() );
			}
		);
	}

	/**
	 * Deletes events older than the retention setting, in batches. Daily tables are kept.
	 *
	 * @param int $now   Unix time.
	 * @param int $batch Rows per DELETE.
	 * @return int Rows deleted.
	 */
	public static function purge( $now, $batch = self::BATCH ) {
		global $wpdb;
		$table   = Schema::table_names( $wpdb->prefix )['events'];
		$cutoff  = gmdate( 'Y-m-d H:i:s', $now - self::days( Options::settings() ) * DAY_IN_SECONDS );
		$deleted = 0;
		for ( $i = 0; $i < self::MAX_BATCHES; $i++ ) {
			$n = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE ts < %s ORDER BY ts LIMIT %d', $table, $cutoff, $batch ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from Schema.
			if ( false === $n ) {
				break;
			}
			$deleted += (int) $n;
			if ( $n < $batch ) {
				break;
			}
		}
		return $deleted;
	}

	/**
	 * `retention_days` clamped to 7–90; anything non-numeric gives 30.
	 *
	 * @param mixed $settings Settings array.
	 * @return int
	 */
	public static function days( $settings ) {
		if ( ! is_array( $settings ) || ! isset( $settings['retention_days'] ) || ! is_numeric( $settings['retention_days'] ) ) {
			return self::DEFAULT_DAYS;
		}
		return max( self::MIN_DAYS, min( self::MAX_DAYS, (int) $settings['retention_days'] ) );
	}
}
