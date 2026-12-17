<?php
/**
 * Plugin uninstall. Called from uninstall.php, where WordPress has NOT loaded crawlward.php,
 * so nothing here may rely on hooks the plugin registers.
 *
 * @package Crawlward
 */

namespace Crawlward\Lifecycle;

use Crawlward\Admin\Setup;
use Crawlward\Cache\Integration;
use Crawlward\Cache\SelfTest;
use Crawlward\Db\Schema;
use Crawlward\FailSafe;
use Crawlward\Llms\Check;
use Crawlward\Options;
use Crawlward\Ping\State as PingState;
use Crawlward\Registry\Store;
use Crawlward\Registry\Sync;

defined( 'ABSPATH' ) || exit;

/**
 * Removes everything the plugin created.
 */
class Uninstaller {

	/**
	 * Other modules' uninstall steps, run before tables are dropped.
	 */
	const TASKS = array( array( Integration::class, 'revert_all' ) );

	/**
	 * Cleans up every site that may have the plugin (on multisite it can be activated per site), each
	 * with module tasks first, then tables, then options and transients. Each step is fail-safe.
	 *
	 * @param callable[]|null $tasks Module tasks; null means self::TASKS (the parameter exists for tests).
	 */
	public static function run( $tasks = null ) {
		$tasks = null === $tasks ? self::TASKS : $tasks;
		if ( ! is_multisite() ) {
			self::clean_site( $tasks );
			return;
		}
		$sites = FailSafe::run(
			function () {
				return get_sites(
					array(
						'fields' => 'ids',
						'number' => 0,
					)
				);
			},
			array()
		);
		foreach ( $sites as $site_id ) {
			switch_to_blog( $site_id );
			self::clean_site( $tasks );
			restore_current_blog();
		}
	}

	/**
	 * Cleans the current site.
	 *
	 * @param callable[] $tasks Module tasks.
	 */
	private static function clean_site( array $tasks ) {
		foreach ( $tasks as $task ) {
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
		$names = array_merge( array_keys( Options::defaults() ), array( Options::DB_VERSION, Options::MATCHER, Options::REGISTRY_INDEX, Options::ROLLUP_LAST_DAY, Check::OPTION, Sync::LOCK, SelfTest::OPTION, SelfTest::NONCE, Options::REFERRALS_SINCE, Options::REFERRAL_CHECK, Options::REFERRAL_OPERATORS_SINCE, Options::ROLLUP_STATUS, Options::DISMISSED, Options::ONBOARDING, Options::EMAIL, Setup::MARKER, PingState::OPTION ) );
		foreach ( array_merge( $names, Store::stored_range_options() ) as $name ) {
			delete_option( $name );
		}
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_crawlward\\_%' OR option_name LIKE '\\_transient\\_timeout\\_crawlward\\_%'"
		);
		wp_cache_flush();
	}
}
