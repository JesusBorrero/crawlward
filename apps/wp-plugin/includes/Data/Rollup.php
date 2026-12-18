<?php
/**
 * Rebuilds daily_bot and daily_page from events, one site-local day at a time.
 *
 * @package Crawlward
 */

namespace Crawlward\Data;

use Crawlward\Db\Schema;
use Crawlward\FailSafe;
use Crawlward\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Hourly job. Each day is deleted and re-inserted inside one transaction, so running it again never
 * double-counts. A grouped SELECT does the counting; PHP writes the small result back (a literal
 * INSERT … SELECT would hold shared locks on events and stall bot visits' shutdown inserts).
 */
class Rollup {

	/**
	 * SQL condition for "the bot really got this page": allowed, not spoofed, 2xx. robots.txt is not a page, and bots
	 * fetch it all the time. Both daily tables use it, so the ratio and the Pages screen count alike.
	 */
	const DELIVERED = "action = 0 AND verification <> 2 AND status BETWEEN 200 AND 299 AND path <> '/robots.txt'";

	/** Rows kept per day in daily_page. */
	const TOP_PAGES = 500;

	/** Rows per multi-row INSERT. */
	const CHUNK = 500;

	/** Seconds after which opening a screen rebuilds the totals. */
	const REFRESH_AFTER = 300;

	/**
	 * Cron callback.
	 */
	public static function hook() {
		FailSafe::run(
			function () {
				self::run( time() );
			}
		);
	}

	/**
	 * Pure: MySQL lock name for one site's rollup. MySQL lock names are server-wide and at most 64 characters, so
	 * the database name and table prefix are hashed in.
	 *
	 * @param string $db_name Database name.
	 * @param string $prefix  Table prefix.
	 * @return string
	 */
	public static function lock_name( $db_name, $prefix ) {
		return 'crawlward_rollup_' . md5( $db_name . $prefix );
	}

	/**
	 * Rebuilds every day still due, oldest first.
	 *
	 * @param int $now Unix time.
	 * @return bool False when another run holds the lock.
	 * @throws \Throwable When a day cannot be rebuilt (the lock is released first).
	 */
	public static function run( $now ) {
		global $wpdb;
		$lock = self::lock_name( DB_NAME, $wpdb->prefix );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 0 )', $lock ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return false;
		}
		try {
			self::save_status( array( 'attempted' => (int) $now ) );
			$tz    = wp_timezone();
			$today = Days::today( $now, $tz );
			$days  = self::days_due( $now, $tz, get_option( Options::ROLLUP_LAST_DAY ), Retention::days( Options::settings() ) );
			foreach ( $days as $day ) {
				self::run_day( $day, $tz );
				if ( $day < $today ) {
					update_option( Options::ROLLUP_LAST_DAY, $day, false );
				}
			}
			self::save_status( array( 'finished' => (int) $now ) );
		} finally {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $lock ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		return true;
	}

	/**
	 * Brings the totals up to date for someone looking at them, unless a run finished or failed in the last
	 * REFRESH_AFTER seconds. While there is no data for any day, a finished run does not count: the first visits show
	 * at once. Never throws: older totals are then shown with their real time.
	 *
	 * @param int $now Unix time.
	 */
	public static function refresh( $now ) {
		FailSafe::run(
			function () use ( $now ) {
				$last  = self::status();
				$tried = null !== $last['attempted'] && ( null === $last['finished'] || $last['attempted'] > $last['finished'] );
				if ( $tried && self::recent( $last['attempted'], $now ) ) {
					return;
				}
				if ( self::recent( $last['finished'], $now ) && null !== Repository::days_with_data()['first'] ) {
					return;
				}
				self::run( $now );
			}
		);
	}

	/**
	 * Whether a time lies in the last REFRESH_AFTER seconds.
	 *
	 * @param int|null $time Unix time.
	 * @param int      $now  Unix time.
	 * @return bool
	 */
	private static function recent( $time, $now ) {
		return null !== $time && $time <= $now && $now - $time <= self::REFRESH_AFTER;
	}

	/**
	 * When the totals were last rebuilt completely.
	 *
	 * @return int|null
	 */
	public static function updated_at() {
		return self::status()['finished'];
	}

	/**
	 * Times of the last complete run and the last try.
	 *
	 * @return array{finished: ?int, attempted: ?int}
	 */
	private static function status() {
		$stored = get_option( Options::ROLLUP_STATUS );
		$out    = array();
		foreach ( array( 'finished', 'attempted' ) as $key ) {
			$out[ $key ] = isset( $stored[ $key ] ) && is_int( $stored[ $key ] ) ? $stored[ $key ] : null;
		}
		return $out;
	}

	/**
	 * Records run times.
	 *
	 * @param array $changes Changed times.
	 */
	private static function save_status( array $changes ) {
		update_option( Options::ROLLUP_STATUS, array_merge( self::status(), $changes ), false );
	}

	/**
	 * Days to rebuild: from the day after the last finished one (but always yesterday) through today,
	 * never a day whose events may already be partly purged.
	 *
	 * @param int           $now            Unix time.
	 * @param \DateTimeZone $tz             Site timezone.
	 * @param mixed         $last_day       Stored ROLLUP_LAST_DAY.
	 * @param int           $retention_days Clamped retention.
	 * @return string[]
	 */
	public static function days_due( $now, \DateTimeZone $tz, $last_day, $retention_days ) {
		$today     = Days::today( $now, $tz );
		$yesterday = Days::add( $today, -1 );
		$from      = $yesterday;
		if ( is_string( $last_day ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $last_day ) ) {
			$from = min( $yesterday, Days::add( $last_day, 1 ) );
		}
		$floor = Days::add( Days::today( $now - $retention_days * DAY_IN_SECONDS, $tz ), 1 );
		$from  = max( $from, $floor );
		$days  = array();
		for ( $day = $from; $day <= $today; $day = Days::add( $day, 1 ) ) {
			$days[] = $day;
		}
		return $days;
	}

	/**
	 * Rebuilds both daily tables for one local day, atomically.
	 *
	 * @param string        $day Day `Y-m-d`.
	 * @param \DateTimeZone $tz  Site timezone.
	 * @throws \RuntimeException On a database error (the day is rolled back).
	 */
	public static function run_day( $day, \DateTimeZone $tz ) {
		global $wpdb;
		$tables    = Schema::table_names( $wpdb->prefix );
		$range     = Days::bounds( $day, $tz );
		$delivered = self::DELIVERED;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names come from Schema.
		$wpdb->query( 'START TRANSACTION' );
		try {
			self::check( $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE day = %s', $tables['daily_bot'], $day ) ) );
			$bots = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT bot_id, MAX(operator_id) AS operator_id, MAX(category) AS category,
						SUM(verification = 1) AS verified, SUM(verification = 0) AS unverifiable,
						SUM(verification = 2) AS spoofed, SUM(action = 1) AS blocked, SUM({$delivered}) AS delivered,
						SUM(action = 1 AND verification = 2) AS fake_blocked
					FROM %i WHERE ts >= %s AND ts < %s GROUP BY bot_id",
					$tables['events'],
					$range['start'],
					$range['end']
				),
				ARRAY_A
			);
			self::check( is_array( $bots ) );
			self::insert(
				$tables['daily_bot'],
				array( 'day', 'bot_id', 'operator_id', 'category', 'verified', 'unverifiable', 'spoofed', 'blocked', 'delivered', 'fake_blocked' ),
				array( '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%d', '%d' ),
				array_map(
					function ( $r ) use ( $day ) {
						return array( $day, $r['bot_id'], $r['operator_id'], $r['category'], (int) $r['verified'], (int) $r['unverifiable'], (int) $r['spoofed'], (int) $r['blocked'], (int) $r['delivered'], (int) $r['fake_blocked'] );
					},
					$bots
				)
			);

			self::check( $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE day = %s', $tables['daily_page'], $day ) ) );
			// Grouped by MD5 so paths differing only in case stay apart under case-insensitive collations.
			$pages = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT MD5(path) AS hash, MAX(path) AS path, category, COUNT(*) AS crawls
					FROM %i
					WHERE ts >= %s AND ts < %s AND {$delivered}
					GROUP BY MD5(path), category ORDER BY crawls DESC, hash, category LIMIT %d",
					$tables['events'],
					$range['start'],
					$range['end'],
					self::TOP_PAGES
				),
				ARRAY_A
			);
			self::check( is_array( $pages ) );
			self::insert(
				$tables['daily_page'],
				array( 'day', 'path_hash', 'path', 'category', 'crawls' ),
				array( '%s', 'UNHEX(%s)', '%s', '%s', '%d' ),
				array_map(
					function ( $r ) use ( $day ) {
						return array( $day, $r['hash'], $r['path'], $r['category'], (int) $r['crawls'] );
					},
					$pages
				)
			);
			$wpdb->query( 'COMMIT' );
		} catch ( \Throwable $e ) {
			$wpdb->query( 'ROLLBACK' );
			throw $e;
		}
		// phpcs:enable
	}

	/**
	 * Multi-row INSERT in chunks.
	 *
	 * @param string   $table        Table name.
	 * @param string[] $columns      Column names.
	 * @param string[] $placeholders One placeholder expression per column.
	 * @param array[]  $rows         Rows of values in column order.
	 * @throws \RuntimeException On a database error.
	 */
	private static function insert( $table, array $columns, array $placeholders, array $rows ) {
		global $wpdb;
		$tuple = '(' . implode( ',', $placeholders ) . ')';
		foreach ( array_chunk( $rows, self::CHUNK ) as $chunk ) {
			$values = array();
			foreach ( $chunk as $row ) {
				$values[] = $wpdb->prepare( $tuple, $row ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- placeholders are fixed above.
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- values prepared row by row.
			self::check( $wpdb->query( "INSERT INTO {$table} (" . implode( ',', $columns ) . ') VALUES ' . implode( ',', $values ) ) );
		}
	}

	/**
	 * Throws when the last query failed.
	 *
	 * @param mixed $result Query result.
	 * @throws \RuntimeException On a database error.
	 */
	private static function check( $result ) {
		global $wpdb;
		if ( false === $result || '' !== $wpdb->last_error ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- not output.
			throw new \RuntimeException( 'rollup failed: ' . $wpdb->last_error );
		}
	}
}
