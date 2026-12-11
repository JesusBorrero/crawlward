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

use Crawlward\Cron;
use Crawlward\Db\Migrator;
use Crawlward\Db\Schema;
use Crawlward\Lifecycle\Activator;
use Crawlward\Lifecycle\Deactivator;
use Crawlward\Lifecycle\Uninstaller;
use Crawlward\Options;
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
				$columns[ $m[1] ] = array( strtolower( $m[2] ), 'NULL' === $m[3] );
			}
		}
		return array( $columns, $keys );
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
		$this->assertSame( 1, (int) get_option( Options::DB_VERSION ) );
		foreach ( Options::defaults() as $name => $default ) {
			$this->assertSame( $default['value'], get_option( $name ), $name );
		}
		$this->assertSame( 'balanced', get_option( Options::POLICY )['preset'] );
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
		$this->assertSame( 1, (int) get_option( Options::DB_VERSION ) );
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
		Uninstaller::run();
		foreach ( Schema::TABLES as $short ) {
			$this->assertFalse( $this->table_exists( $short ), $short );
		}
		$this->assertSame( array(), $this->crawlward_options() );
	}

	public function test_uninstall_is_idempotent() {
		Activator::activate( false );
		Uninstaller::run();
		Uninstaller::run();
		$this->assertSame( array(), $this->crawlward_options() );
	}

	public function test_uninstall_tasks_run_first() {
		Activator::activate( false );
		$seen = null;
		Uninstaller::run(
			array(
				function () use ( &$seen ) {
					$seen = $this->table_exists( 'events' );
				},
			)
		);
		$this->assertTrue( $seen );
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
}
