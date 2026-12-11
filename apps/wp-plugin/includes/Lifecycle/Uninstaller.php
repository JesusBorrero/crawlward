<?php
/**
 * Plugin uninstall. Called from uninstall.php, where WordPress has NOT loaded crawlward.php,
 * so nothing here may rely on hooks the plugin registers.
 *
 * @package Crawlward
 */

namespace Crawlward\Lifecycle;

use Crawlward\Db\Schema;
use Crawlward\FailSafe;
use Crawlward\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Removes everything the plugin created.
 */
class Uninstaller {

	/**
	 * Other modules' uninstall steps, run before tables are dropped (T09 adds its cache-plugin revert).
	 */
	const TASKS = array();

	/**
	 * Runs module tasks, drops tables, deletes options and transients. Each step is fail-safe.
	 *
	 * @param callable[]|null $tasks Module tasks; null means self::TASKS (the parameter exists for tests).
	 */
	public static function run( $tasks = null ) {
		foreach ( null === $tasks ? self::TASKS : $tasks as $task ) {
			FailSafe::run( $task );
		}
		FailSafe::run( array( __CLASS__, 'drop_tables' ) );
		FailSafe::run( array( __CLASS__, 'delete_options' ) );
	}

	/**
	 * Drops the plugin's tables.
	 */
	public static function drop_tables() {
		global $wpdb;
		foreach ( Schema::table_names( $wpdb->prefix ) as $table ) {
			$wpdb->query( "DROP TABLE IF EXISTS {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery,WordPress.DB.SchemaChange -- table names come from Schema.
		}
	}

	/**
	 * Deletes the plugin's options and transients.
	 */
	public static function delete_options() {
		global $wpdb;
		foreach ( array_merge( array_keys( Options::defaults() ), array( Options::DB_VERSION ) ) as $name ) {
			delete_option( $name );
		}
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_crawlward\\_%' OR option_name LIKE '\\_transient\\_timeout\\_crawlward\\_%'"
		);
		wp_cache_flush();
	}
}
