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
use Crawlward\Db\Migrator;
use Crawlward\Db\Schema;
use Crawlward\FailSafe;
use Crawlward\Llms\Check;
use Crawlward\Llms\Content;
use Crawlward\Options;
use Crawlward\Ping\State as PingState;
use Crawlward\Ping\Weekly;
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
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery,WordPress.DB.SchemaChange -- table names come from Schema.
		}
	}

	/**
	 * Deletes the plugin's options and transients.
	 */
	public static function delete_options() {
		global $wpdb;
		$names = array_merge( array_keys( Options::defaults() ), array( Options::DB_VERSION, Options::MATCHER, Options::REGISTRY_INDEX, Options::ROLLUP_LAST_DAY, Check::OPTION, Sync::LOCK, SelfTest::OPTION, SelfTest::NONCE, Options::REFERRALS_SINCE, Options::REFERRAL_CHECK, Options::REFERRAL_OPERATORS_SINCE, Options::ROLLUP_STATUS, Options::DISMISSED, Options::ONBOARDING, Options::EMAIL, Setup::MARKER, PingState::OPTION ) );
		foreach ( array_merge( $names, Store::stored_range_options(), array( Migrator::LOCK, Weekly::LOCK ) ) as $name ) {
			delete_option( $name );
		}
		// Transients by name, so a persistent object cache forgets them too; only Crawlward's keys are touched.
		foreach ( self::transient_names( $wpdb->options, 'option_name', '_transient_' ) as $name ) {
			delete_transient( $name );
		}
		$site_table = is_multisite() ? $wpdb->sitemeta : $wpdb->options;
		$site_col   = is_multisite() ? 'meta_key' : 'option_name';
		foreach ( self::transient_names( $site_table, $site_col, '_site_transient_' ) as $name ) {
			delete_site_transient( $name );
		}
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
	}

	/**
	 * Crawlward transient names stored in a table (without their prefix), plus the ones the plugin knows by name
	 * (a persistent object cache may hold those without any database row).
	 *
	 * @param string $table  Options or sitemeta table.
	 * @param string $column Name column.
	 * @param string $prefix '_transient_' or '_site_transient_'.
	 * @return string[]
	 */
	private static function transient_names( $table, $column, $prefix ) {
		global $wpdb;
		$like  = $wpdb->esc_like( $prefix . 'crawlward_' ) . '%';
		$found = $wpdb->get_col( $wpdb->prepare( 'SELECT %i FROM %i WHERE %i LIKE %s', $column, $table, $column, $like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- core table and column names.
		$names = '_transient_' === $prefix ? array( Content::CACHE, SelfTest::LOCK, Store::FAILED_TRANSIENT ) : array();
		foreach ( (array) $found as $row ) {
			$names[] = substr( $row, strlen( $prefix ) );
		}
		return array_values( array_unique( $names ) );
	}
}
