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
use WP_UnitTestCase;

class SchedulerTest extends WP_UnitTestCase {

	use Tables;

	const HOOKS = array( 'crawlward_rollup', 'crawlward_retention' );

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

	public function test_activation_schedules_both() {
		Activator::activate( false );
		$this->assertSame( 'hourly', wp_get_schedule( 'crawlward_rollup' ) );
		$this->assertSame( 'daily', wp_get_schedule( 'crawlward_retention' ) );
	}

	public function test_admin_init_reschedules_missing() {
		Activator::activate( false );
		wp_clear_scheduled_hook( 'crawlward_rollup' );
		Plugin::admin_init();
		$this->assertSame( 'hourly', wp_get_schedule( 'crawlward_rollup' ) );
		$this->assertSame( 1, self::count_scheduled( 'crawlward_rollup' ) );
		$this->assertSame( 1, self::count_scheduled( 'crawlward_retention' ) );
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
	}
}
