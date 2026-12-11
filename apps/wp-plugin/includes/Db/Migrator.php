<?php
/**
 * Schema versioning: runs ordered, idempotent migrations up to CRAWLWARD_DB_VERSION.
 *
 * @package Crawlward
 */

namespace Crawlward\Db;

use Crawlward\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Migration list and the upgrade check.
 */
class Migrator {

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
		return array(
			1 => function ( $prefix, $charset_collate ) {
				require_once ABSPATH . 'wp-admin/includes/upgrade.php';
				dbDelta( array_values( Schema::create_statements( $prefix, $charset_collate ) ) );
			},
		);
	}

	/**
	 * Runs pending migrations and records the version after each one.
	 */
	public static function maybe_upgrade() {
		global $wpdb;
		$installed  = (int) get_option( Options::DB_VERSION, 0 );
		$migrations = self::migrations();
		foreach ( self::pending( $installed, CRAWLWARD_DB_VERSION ) as $version ) {
			call_user_func( $migrations[ $version ], $wpdb->prefix, $wpdb->get_charset_collate() );
			update_option( Options::DB_VERSION, $version, true );
		}
	}
}
