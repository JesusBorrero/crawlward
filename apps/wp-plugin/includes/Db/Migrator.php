<?php
/**
 * Schema versioning: runs ordered, idempotent migrations up to CRAWLWARD_DB_VERSION.
 *
 * @package Crawlward
 */

namespace Crawlward\Db;

use Crawlward\Data\Days;
use Crawlward\Lock;
use Crawlward\Options;
use Crawlward\Referrals\Tracking;

defined( 'ABSPATH' ) || exit;

/**
 * Migration list and the upgrade check.
 */
class Migrator {

	/** Held while migrations run, so two requests never migrate at once. */
	const LOCK = 'crawlward_upgrade_lock';

	/** A lock older than this (seconds) belongs to a run that died and is taken over. */
	const LOCK_TTL = 600;

	/**
	 * Versions still to run, in order.
	 *
	 * @param int $installed Stored schema version (0 when never installed).
	 * @param int $target    Version this code expects.
	 * @return int[]
	 */
	public static function pending( $installed, $target ) {
		return $installed >= $target ? array() : range( $installed + 1, $target );
	}

	/**
	 * Migrations keyed by the version they bring the schema to.
	 *
	 * @return array<int,callable> Each takes ( string $prefix, string $charset_collate ).
	 */
	public static function migrations() {
		$delta = function ( $prefix, $charset_collate ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			dbDelta( array_values( Schema::create_statements( $prefix, $charset_collate ) ) );
		};
		return array(
			1 => $delta,
			2 => $delta, // events.behind_proxy (T05).
			3 => $delta, // daily_bot.delivered (T10).
			4 => $delta, // daily_bot.fake_blocked (T13).
		);
	}

	/**
	 * Runs pending migrations and records the version after each one. dbDelta() never throws, so the
	 * tables are checked after every migration: a missing table throws and the version is not stored,
	 * so the upgrade is retried on the next request.
	 *
	 * @throws \RuntimeException When a table is missing after a migration.
	 */
	public static function maybe_upgrade() {
		$installed = (int) get_option( Options::DB_VERSION, 0 );
		$pending   = self::pending( $installed, CRAWLWARD_DB_VERSION );
		if ( array() === $pending || ! Lock::take( self::LOCK, time(), self::LOCK_TTL ) ) {
			return;
		}
		try {
			self::run( $pending );
			if ( $installed > 0 && $installed < 3 && false === get_option( Options::REFERRALS_SINCE ) ) {
				// Visitors were not counted before version 3: suggestions must wait for a week of counting.
				Tracking::restart( Days::today( time(), wp_timezone() ) );
			}
		} finally {
			delete_option( self::LOCK );
		}
	}

	/**
	 * Runs the given migrations in order.
	 *
	 * @param int[] $pending Versions.
	 * @throws \RuntimeException When a table is missing after a migration.
	 */
	private static function run( array $pending ) {
		global $wpdb;
		$migrations = self::migrations();
		foreach ( $pending as $version ) {
			call_user_func( $migrations[ $version ], $wpdb->prefix, $wpdb->get_charset_collate() );
			$missing = self::missing_tables();
			$missing = $missing ? $missing : self::missing_columns();
			if ( $missing ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- not output; Activator escapes it when shown.
				throw new \RuntimeException( 'missing tables or columns after migration ' . $version . ': ' . implode( ', ', $missing ) . ( $wpdb->last_error ? ' (' . $wpdb->last_error . ')' : '' ) );
			}
			update_option( Options::DB_VERSION, $version, true );
		}
	}

	/**
	 * `table.column` for every column in Schema::DEFINITIONS that the tables lack (a failed ALTER). Call only
	 * when all tables exist.
	 *
	 * @return string[]
	 */
	public static function missing_columns() {
		global $wpdb;
		$missing = array();
		foreach ( Schema::table_names( $wpdb->prefix ) as $short => $table ) {
			$have = $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from Schema.
			foreach ( Schema::DEFINITIONS[ $short ] as $line ) {
				if ( preg_match( '/^(PRIMARY KEY|KEY)\b/', $line ) ) {
					continue;
				}
				$column = strtok( $line, ' ' );
				if ( ! in_array( $column, $have, true ) ) {
					$missing[] = $table . '.' . $column;
				}
			}
		}
		return $missing;
	}

	/**
	 * Plugin tables that do not exist.
	 *
	 * @return string[]
	 */
	public static function missing_tables() {
		global $wpdb;
		$missing = array();
		foreach ( Schema::table_names( $wpdb->prefix ) as $table ) {
			if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$missing[] = $table;
			}
		}
		return $missing;
	}
}
