<?php
/**
 * Activation, upgrade, deactivation and uninstall against a real database.
 *
 * DDL commits implicitly, so these tests turn off the suite's temporary-table rewriting and clean up
 * with Uninstaller::run() themselves.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

use Crawlward\Cache\SelfTest;
use Crawlward\Cron;
use Crawlward\Data\Days;
use Crawlward\Db\Migrator;
use Crawlward\Db\Schema;
use Crawlward\Lifecycle\Activator;
use Crawlward\Lifecycle\Deactivator;
use Crawlward\Lifecycle\Uninstaller;
use Crawlward\Llms\Check;
use Crawlward\Llms\Content;
use Crawlward\Options;
use Crawlward\Registry\Store;
use WP_UnitTestCase;

class LifecycleTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		Uninstaller::run();
	}

	public function tear_down() {
		Uninstaller::run();
		parent::tear_down();
	}

	private function table( $short ) {
		global $wpdb;
		return Schema::table_names( $wpdb->prefix )[ $short ];
	}

	private function table_exists( $short ) {
		global $wpdb;
		return $this->table( $short ) === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $this->table( $short ) ) );
	}

	private function crawlward_options() {
		global $wpdb;
		return $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE '%crawlward%'" );
	}

	/** Expected [name => [type, nullable]] and [key => columns] derived from Schema::DEFINITIONS. */
	private static function expected( $short ) {
		$columns = array();
		$keys    = array();
		foreach ( Schema::DEFINITIONS[ $short ] as $line ) {
			if ( preg_match( '/^PRIMARY KEY\s+\((.+)\)$/', $line, $m ) ) {
				$keys['PRIMARY'] = explode( ',', $m[1] );
			} elseif ( preg_match( '/^KEY (\w+) \((.+)\)$/', $line, $m ) ) {
				$keys[ $m[1] ] = explode( ',', $m[2] );
			} elseif ( preg_match( '/^(\w+) (.+?) (NOT NULL|NULL)/', $line, $m ) ) {
				$columns[ $m[1] ] = array( self::normalize_type( $m[2] ), 'NULL' === $m[3] );
			}
		}
		return array( $columns, $keys );
	}

	/** Lowercase, integer display widths removed (MySQL 8 omits them, MariaDB shows them). */
	private static function normalize_type( $type ) {
		return preg_replace( '/^(tinyint|smallint|int|bigint)\(\d+\)/', '$1', strtolower( $type ) );
	}

	public function test_dbdelta_rerun_changes_nothing() {
		Activator::activate( false );
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		global $wpdb;
		$this->assertSame( array(), dbDelta( array_values( Schema::create_statements( $wpdb->prefix, $wpdb->get_charset_collate() ) ) ) );
	}

	public function test_migration_2_adds_behind_proxy() {
		global $wpdb;
		Activator::activate( false );
		$wpdb->query( 'ALTER TABLE ' . $this->table( 'events' ) . ' DROP COLUMN behind_proxy' );
		update_option( Options::DB_VERSION, 1 );
		Migrator::maybe_upgrade();
		$this->assertSame( 'behind_proxy', $wpdb->get_var( 'SHOW COLUMNS FROM ' . $this->table( 'events' ) . " LIKE 'behind_proxy'" ) );
		$this->assertSame( CRAWLWARD_DB_VERSION, (int) get_option( Options::DB_VERSION ) );
	}

	public function test_migration_3_adds_delivered() {
		global $wpdb;
		Activator::activate( false );
		$wpdb->query( 'ALTER TABLE ' . $this->table( 'daily_bot' ) . ' DROP COLUMN delivered' );
		update_option( Options::DB_VERSION, 2 );
		Migrator::maybe_upgrade();
		$this->assertSame( 'delivered', $wpdb->get_var( 'SHOW COLUMNS FROM ' . $this->table( 'daily_bot' ) . " LIKE 'delivered'" ) );
		$this->assertSame( CRAWLWARD_DB_VERSION, (int) get_option( Options::DB_VERSION ) );
	}

	public function test_upgrade_from_before_counting_starts_counting_today() {
		Activator::activate( false );
		delete_option( Options::REFERRALS_SINCE );
		update_option( Options::DB_VERSION, 2 );
		Migrator::maybe_upgrade();
		$this->assertSame( Days::today( time(), wp_timezone() ), get_option( Options::REFERRALS_SINCE ), 'no suggestion before 7 days of counting' );
		update_option( Options::REFERRALS_SINCE, '2026-01-01' );
		update_option( Options::DB_VERSION, 2 );
		Migrator::maybe_upgrade();
		$this->assertSame( '2026-01-01', get_option( Options::REFERRALS_SINCE ), 'a start day already set is kept' );
		delete_option( Options::REFERRALS_SINCE );
		update_option( Options::DB_VERSION, 3 );
		Migrator::maybe_upgrade();
		$this->assertFalse( get_option( Options::REFERRALS_SINCE ), 'sites that counted from the start keep their data' );
	}

	public function test_migration_4_adds_fake_blocked() {
		global $wpdb;
		Activator::activate( false );
		$wpdb->query( 'ALTER TABLE ' . $this->table( 'daily_bot' ) . ' DROP COLUMN fake_blocked' );
		update_option( Options::DB_VERSION, 3 );
		Migrator::maybe_upgrade();
		$this->assertSame( 'fake_blocked', $wpdb->get_var( 'SHOW COLUMNS FROM ' . $this->table( 'daily_bot' ) . " LIKE 'fake_blocked'" ) );
		$this->assertSame( 4, (int) get_option( Options::DB_VERSION ) );
	}

	public function test_migration_missing_a_column_is_not_recorded() {
		global $wpdb;
		Activator::activate( false );
		$wpdb->query( 'ALTER TABLE ' . $this->table( 'events' ) . ' DROP COLUMN behind_proxy' );
		update_option( Options::DB_VERSION, 1 );
		$no_column = function ( $queries ) {
			foreach ( $queries as $table => $sql ) {
				$queries[ $table ] = str_replace( "behind_proxy tinyint(1) unsigned NOT NULL DEFAULT 0,\n  ", '', $sql );
			}
			return $queries;
		};
		add_filter( 'dbdelta_create_queries', $no_column );
		try {
			Migrator::maybe_upgrade();
			$this->fail( 'expected the missing column to be reported' );
		} catch ( \RuntimeException $e ) {
			$this->assertStringContainsString( 'behind_proxy', $e->getMessage() );
		} finally {
			remove_filter( 'dbdelta_create_queries', $no_column );
		}
		$this->assertSame( 1, (int) get_option( Options::DB_VERSION ) );
		Migrator::maybe_upgrade();
		$this->assertSame( CRAWLWARD_DB_VERSION, (int) get_option( Options::DB_VERSION ) );
	}

	public function test_failed_migration_is_not_recorded() {
		$drop_events = function ( $queries ) {
			global $wpdb;
			unset( $queries[ Schema::table_names( $wpdb->prefix )['events'] ] );
			return $queries;
		};
		add_filter( 'dbdelta_create_queries', $drop_events );
		try {
			Migrator::maybe_upgrade();
			$this->fail( 'expected the missing table to be reported' );
		} catch ( \RuntimeException $e ) {
			$this->assertStringContainsString( 'crawlward_events', $e->getMessage() );
		} finally {
			remove_filter( 'dbdelta_create_queries', $drop_events );
		}
		$this->assertSame( 0, (int) get_option( Options::DB_VERSION, 0 ) );
		Migrator::maybe_upgrade();
		$this->assertTrue( $this->table_exists( 'events' ) );
		$this->assertSame( CRAWLWARD_DB_VERSION, (int) get_option( Options::DB_VERSION ) );
	}

	public function test_activation_reports_failed_table_creation() {
		$block = function () {
			return array();
		};
		add_filter( 'dbdelta_create_queries', $block );
		try {
			$this->expectException( \WPDieException::class );
			Activator::activate( false );
		} finally {
			remove_filter( 'dbdelta_create_queries', $block );
		}
	}

	public function test_uninstall_cleans_every_site_on_multisite() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Runs in the multisite pass of test:php:wp.' );
		}
		global $wpdb;
		$site = self::factory()->blog->create();
		switch_to_blog( $site );
		Activator::activate( false );
		update_option( Check::OPTION, array( 'result' => 'ours' ), false );
		$sub_events = Schema::table_names( $wpdb->prefix )['events'];
		restore_current_blog();
		Activator::activate( false );
		Uninstaller::run();
		$this->assertNull( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $sub_events ) ) );
		switch_to_blog( $site );
		$this->assertFalse( get_option( Options::POLICY ) );
		$this->assertFalse( get_option( Options::SPOOF_GATE ) );
		$this->assertFalse( get_option( Check::OPTION ) );
		restore_current_blog();
		wp_delete_site( $site ); // DDL committed the site row; remove it so later tests see one site.
	}

	public function test_uninstall_removes_selftest_data() {
		Activator::activate( false );
		update_option( SelfTest::OPTION, array( 'result' => 'ok' ), false );
		update_option( SelfTest::NONCE, array( 'nonce' => 'x' ), false );
		Uninstaller::run();
		$this->assertFalse( get_option( SelfTest::OPTION ) );
		$this->assertFalse( get_option( SelfTest::NONCE ) );
	}

	public function test_activation_creates_tables() {
		global $wpdb;
		Activator::activate( false );
		foreach ( Schema::TABLES as $short ) {
			list( $columns, $keys ) = self::expected( $short );
			$actual                 = array();
			foreach ( $wpdb->get_results( 'SHOW COLUMNS FROM ' . $this->table( $short ) ) as $col ) {
				$type                  = preg_replace( '/^(tinyint|smallint|int|bigint)\(\d+\)/', '$1', strtolower( $col->Type ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
				$actual[ $col->Field ] = array( $type, 'YES' === $col->Null ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			}
			$this->assertSame( $columns, $actual, $short );

			$actual_keys = array();
			foreach ( $wpdb->get_results( 'SHOW INDEX FROM ' . $this->table( $short ) ) as $index ) {
				$actual_keys[ $index->Key_name ][ $index->Seq_in_index - 1 ] = $index->Column_name; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			}
			$this->assertEquals( $keys, $actual_keys, $short );
		}
	}

	public function test_activation_adds_defaults_and_db_version() {
		Activator::activate( false );
		$this->assertSame( CRAWLWARD_DB_VERSION, (int) get_option( Options::DB_VERSION ) );
		foreach ( Options::defaults() as $name => $default ) {
			if ( Options::REGISTRY_META === $name ) {
				continue; // Filled in by the registry install; see test_activation_installs_registry.
			}
			$this->assertSame( $default['value'], get_option( $name ), $name );
		}
		$this->assertSame( 'balanced', get_option( Options::POLICY )['preset'] );
	}

	public function test_activation_installs_registry() {
		Activator::activate( false );
		$matcher = get_option( Options::MATCHER );
		$this->assertIsArray( $matcher );
		$this->assertSame( $matcher['registry_version'], get_option( Options::REGISTRY_META )['version'] );
		$this->assertSame( 'bundled', get_option( Options::REGISTRY_META )['source'] );
		$this->assertIsArray( get_option( Options::RANGES_PREFIX . 'googlebot' ) );
	}

	public function test_reactivation_does_not_downgrade_registry() {
		Activator::activate( false );
		$registry            = Store::bundled( CRAWLWARD_DIR . 'data/registry.snapshot.json' );
		$registry['version'] = '2099.01.01-test';
		Store::install( $registry, 'downloaded' );
		Activator::activate( false );
		$this->assertSame( '2099.01.01-test', get_option( Options::MATCHER )['registry_version'] );
	}

	public function test_reactivation_keeps_rows_and_options() {
		global $wpdb;
		Activator::activate( false );
		$wpdb->insert(
			$this->table( 'events' ),
			array(
				'ts'           => '2026-12-11 00:00:00',
				'bot_id'       => 'gptbot',
				'operator_id'  => 'openai',
				'category'     => 'training',
				'verification' => 1,
				'action'       => 1,
				'path'         => '/',
			)
		);
		update_option( Options::SETTINGS, array( 'retention_days' => 7 ) );
		Activator::activate( false );
		$this->assertSame( '1', $wpdb->get_var( 'SELECT COUNT(*) FROM ' . $this->table( 'events' ) ) );
		$this->assertSame( 7, Options::settings()['retention_days'] );
	}

	public function test_upgrade_runs_when_db_version_older() {
		global $wpdb;
		Activator::activate( false );
		$wpdb->query( 'DROP TABLE ' . $this->table( 'daily_page' ) );
		update_option( Options::DB_VERSION, 0 );
		Migrator::maybe_upgrade();
		$this->assertTrue( $this->table_exists( 'daily_page' ) );
		$this->assertSame( CRAWLWARD_DB_VERSION, (int) get_option( Options::DB_VERSION ) );
	}

	public function test_deactivation_clears_cron() {
		Activator::activate( false );
		foreach ( Cron::HOOKS as $hook ) {
			wp_schedule_event( time() + 3600, 'daily', $hook );
		}
		Deactivator::deactivate();
		foreach ( Cron::HOOKS as $hook ) {
			$this->assertFalse( wp_next_scheduled( $hook ), $hook );
		}
	}

	public function test_uninstall_removes_everything() {
		Activator::activate( false );
		set_transient( 'crawlward_probe', 1, 3600 );
		add_option( 'crawlward_registry_sync_lock', time(), '', false );
		Uninstaller::run();
		foreach ( Schema::TABLES as $short ) {
			$this->assertFalse( $this->table_exists( $short ), $short );
		}
		$this->assertSame( array(), $this->crawlward_options() );
	}

	public function test_uninstall_keeps_other_cache_entries() {
		Activator::activate( false );
		wp_cache_set( 'probe', 'kept', 'another_plugin' );
		Uninstaller::run();
		$this->assertSame( 'kept', wp_cache_get( 'probe', 'another_plugin' ) );
	}

	public function test_uninstall_clears_cached_transients_and_options() {
		Activator::activate( false );
		set_transient( Content::CACHE, 'cached llms', 3600 );
		Uninstaller::run();
		$this->assertFalse( get_transient( Content::CACHE ) );
		$this->assertFalse( get_option( Options::DB_VERSION ) );
	}

	public function test_uninstall_deletes_site_transients() {
		Activator::activate( false );
		set_site_transient( 'crawlward_probe', 1, 3600 );
		Uninstaller::run();
		$this->assertFalse( get_site_transient( 'crawlward_probe' ) );
		global $wpdb;
		$this->assertSame( array(), $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE '%site_transient%crawlward%'" ) );
	}

	public function test_upgrade_waits_while_another_runs() {
		global $wpdb;
		Activator::activate( false );
		$wpdb->query( 'DROP TABLE ' . $this->table( 'daily_page' ) );
		update_option( Options::DB_VERSION, 0 );
		add_option( Migrator::LOCK, time(), '', false );
		Migrator::maybe_upgrade();
		$this->assertFalse( $this->table_exists( 'daily_page' ) );
		$this->assertSame( 0, (int) get_option( Options::DB_VERSION ) );
	}

	public function test_upgrade_takes_over_a_stale_lock_and_releases_it() {
		global $wpdb;
		Activator::activate( false );
		$wpdb->query( 'DROP TABLE ' . $this->table( 'daily_page' ) );
		update_option( Options::DB_VERSION, 0 );
		add_option( Migrator::LOCK, time() - Migrator::LOCK_TTL - 1, '', false );
		Migrator::maybe_upgrade();
		$this->assertTrue( $this->table_exists( 'daily_page' ) );
		$this->assertFalse( get_option( Migrator::LOCK ) );
	}

	public function test_upgrade_releases_the_lock_after_a_failure() {
		global $wpdb;
		Activator::activate( false );
		$wpdb->query( 'DROP TABLE ' . $this->table( 'daily_page' ) );
		update_option( Options::DB_VERSION, 0 );
		add_filter( 'query', array( $this, 'refuse_create' ) );
		try {
			Migrator::maybe_upgrade();
		} catch ( \RuntimeException $e ) {
			$this->assertStringContainsString( 'missing', $e->getMessage() );
		}
		remove_filter( 'query', array( $this, 'refuse_create' ) );
		$this->assertFalse( get_option( Migrator::LOCK ) );
	}

	public function refuse_create( $query ) {
		return 0 === stripos( ltrim( $query ), 'CREATE TABLE' ) || 0 === stripos( ltrim( $query ), 'ALTER TABLE' ) ? 'SELECT 1' : $query;
	}

	public function test_uninstall_removes_rollup_last_day() {
		Activator::activate( false );
		update_option( Options::ROLLUP_LAST_DAY, '2026-12-11', false );
		Uninstaller::run();
		$this->assertFalse( get_option( Options::ROLLUP_LAST_DAY ) );
	}

	public function test_uninstall_removes_spoof_gate() {
		Activator::activate( false );
		update_option( Options::SPOOF_GATE, array( 'google' => time() ), true );
		$this->assertNotFalse( get_option( Options::SPOOF_GATE ) );
		Uninstaller::run();
		$this->assertFalse( get_option( Options::SPOOF_GATE ) );
	}

	public function test_uninstall_removes_llms_check_and_cache() {
		Activator::activate( false );
		update_option( Check::OPTION, array( 'result' => 'ours' ), false );
		set_transient( Content::CACHE, "# Site\n", DAY_IN_SECONDS );
		Uninstaller::run();
		$this->assertFalse( get_option( Check::OPTION ) );
		$this->assertFalse( get_transient( Content::CACHE ) );
	}

	public function test_deactivation_clears_llms_check_event() {
		Activator::activate( false );
		wp_schedule_single_event( time() + 5, Check::HOOK );
		Deactivator::deactivate();
		$this->assertFalse( wp_next_scheduled( Check::HOOK ) );
	}

	public function test_uninstall_removes_referral_data() {
		Activator::activate( false );
		update_option( Options::REFERRALS_SINCE, '2026-12-01', false );
		update_option( Options::REFERRAL_CHECK, array( 'result' => 'ok' ), false );
		update_option( Options::REFERRAL_OPERATORS_SINCE, array( 'xai' => '2026-12-01' ), false );
		Uninstaller::run();
		$this->assertFalse( get_option( Options::REFERRALS_SINCE ) );
		$this->assertFalse( get_option( Options::REFERRAL_CHECK ) );
		$this->assertFalse( get_option( Options::REFERRAL_OPERATORS_SINCE ) );
	}

	public function test_uninstall_is_idempotent() {
		Activator::activate( false );
		Uninstaller::run();
		Uninstaller::run();
		$this->assertSame( array(), $this->crawlward_options() );
	}

	public function test_uninstall_tasks_run_first() {
		Activator::activate( false );
		$seen = array();
		Uninstaller::run(
			array(
				function () use ( &$seen ) {
					$seen[ get_current_blog_id() ] = $this->table_exists( 'events' );
				},
			)
		);
		$this->assertTrue( $seen[ get_main_site_id() ] );
		$this->assertFalse( $this->table_exists( 'events' ) );
	}

	public function test_failing_uninstall_task_does_not_stop_cleanup() {
		Activator::activate( false );
		Uninstaller::run(
			array(
				function () {
					throw new \RuntimeException( 'revert failed' );
				},
			)
		);
		$this->assertFalse( $this->table_exists( 'events' ) );
		$this->assertSame( array(), $this->crawlward_options() );
	}

	public function test_network_activation_refused() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Single site in v0.1; the refusal only applies on multisite.' );
		}
		$this->expectException( \WPDieException::class );
		Activator::activate( true );
	}

	public function test_uninstall_removes_admin_api_data() {
		$names = array( Options::ROLLUP_STATUS, Options::DISMISSED, Options::ONBOARDING );
		foreach ( $names as $name ) {
			update_option( $name, array( 'x' => 1 ), false );
		}
		Uninstaller::run();
		foreach ( $names as $name ) {
			$this->assertFalse( get_option( $name ), $name );
		}
	}

	public function test_uninstall_removes_usage_ping_data() {
		update_option( \Crawlward\Ping\State::OPTION, array( 'install_id' => wp_generate_uuid4() ), false );
		Uninstaller::run();
		$this->assertFalse( get_option( \Crawlward\Ping\State::OPTION ) );
	}

	public function test_usage_ping_is_a_cron_hook() {
		$this->assertContains( 'crawlward_usage_ping', Cron::HOOKS );
	}
}
