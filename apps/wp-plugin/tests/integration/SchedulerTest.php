<?php
/**
 * Cron scheduling of the rollup and retention jobs.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

use Crawlward\Data\Retention;
use Crawlward\Data\Rollup;
use Crawlward\Lifecycle\Activator;
use Crawlward\Lifecycle\Deactivator;
use Crawlward\Plugin;
use Crawlward\Registry\Sync;
use WP_UnitTestCase;

class SchedulerTest extends WP_UnitTestCase {

	use Tables;

	const HOOKS = array( 'crawlward_rollup', 'crawlward_retention', 'crawlward_registry_sync', 'crawlward_selftest', 'crawlward_selftest_once' );

	public function set_up() {
		parent::set_up();
		$this->tables_set_up();
		$this->clear();
	}

	public function tear_down() {
		$this->clear();
		$this->tables_tear_down();
		parent::tear_down();
	}

	private function clear() {
		foreach ( self::HOOKS as $hook ) {
			wp_clear_scheduled_hook( $hook );
		}
	}

	private static function count_scheduled( $hook ) {
		$n = 0;
		foreach ( _get_cron_array() as $events ) {
			$n += isset( $events[ $hook ] ) ? count( $events[ $hook ] ) : 0;
		}
		return $n;
	}

	public function test_activation_schedules_all() {
		$start = time();
		Activator::activate( false );
		$this->assertSame( 'hourly', wp_get_schedule( 'crawlward_rollup' ) );
		$this->assertSame( 'daily', wp_get_schedule( 'crawlward_retention' ) );
		$this->assertSame( 'daily', wp_get_schedule( 'crawlward_registry_sync' ) );
		$this->assertLessThanOrEqual( time(), wp_next_scheduled( 'crawlward_rollup' ) );
		$next = wp_next_scheduled( 'crawlward_registry_sync' );
		$this->assertGreaterThanOrEqual( $start, $next );
		$this->assertLessThanOrEqual( time() + DAY_IN_SECONDS, $next );
		$this->assertSame( 'weekly', wp_get_schedule( 'crawlward_selftest' ) );
		$this->assertLessThanOrEqual( time() + WEEK_IN_SECONDS, wp_next_scheduled( 'crawlward_selftest' ) );
		$this->assertSame( 1, self::count_scheduled( 'crawlward_selftest_once' ) );
		Plugin::admin_init();
		$this->assertSame( $next, wp_next_scheduled( 'crawlward_registry_sync' ) );
		$this->assertSame( 1, self::count_scheduled( 'crawlward_registry_sync' ) );
	}

	public function test_sync_first_run_is_spread() {
		$seen = array();
		for ( $i = 0; $i < 5; $i++ ) {
			wp_clear_scheduled_hook( 'crawlward_registry_sync' );
			Activator::activate( false );
			$seen[ wp_next_scheduled( 'crawlward_registry_sync' ) ] = true;
		}
		$this->assertGreaterThan( 1, count( $seen ) );
	}

	public function test_admin_init_reschedules_missing() {
		Activator::activate( false );
		wp_clear_scheduled_hook( 'crawlward_rollup' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		Plugin::admin_init();
		$this->assertSame( 'hourly', wp_get_schedule( 'crawlward_rollup' ) );
		$this->assertSame( 1, self::count_scheduled( 'crawlward_rollup' ) );
		$this->assertSame( 1, self::count_scheduled( 'crawlward_retention' ) );
	}

	public function test_lost_cron_entry_restored_without_admin() {
		Activator::activate( false );
		wp_clear_scheduled_hook( 'crawlward_registry_sync' );
		Plugin::cron_init();
		$this->assertFalse( wp_next_scheduled( 'crawlward_registry_sync' ), 'not on ordinary requests' );
		add_filter( 'wp_doing_cron', '__return_true' );
		Plugin::cron_init();
		remove_filter( 'wp_doing_cron', '__return_true' );
		$this->assertSame( 'daily', wp_get_schedule( 'crawlward_registry_sync' ) );
		$this->assertSame( 10, has_action( 'init', array( Plugin::class, 'cron_init' ) ) );
	}

	public function test_deactivation_clears() {
		Activator::activate( false );
		Deactivator::deactivate();
		foreach ( self::HOOKS as $hook ) {
			$this->assertFalse( wp_next_scheduled( $hook ), $hook );
		}
	}

	public function test_hooks_registered() {
		$this->assertNotFalse( has_action( 'crawlward_rollup', array( Rollup::class, 'hook' ) ) );
		$this->assertNotFalse( has_action( 'crawlward_retention', array( Retention::class, 'hook' ) ) );
		$this->assertNotFalse( has_action( 'crawlward_registry_sync', array( Sync::class, 'hook' ) ) );
	}
}
