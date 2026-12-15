<?php
/**
 * The visitor counting switch and the day reports start from.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

use Crawlward\Cache\SelfTest;
use Crawlward\Data\Days;
use Crawlward\Options;
use Crawlward\Referrals\Tracking;
use WP_UnitTestCase;

class ReferralTrackingTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		add_option( Options::SETTINGS, Options::settings() );
		wp_clear_scheduled_hook( SelfTest::ONCE_HOOK );
	}

	public function tear_down() {
		wp_clear_scheduled_hook( SelfTest::ONCE_HOOK );
		parent::tear_down();
	}

	private static function save( array $changes ) {
		update_option( Options::SETTINGS, array_merge( Options::settings(), $changes ) );
	}

	public function test_default_on() {
		$this->assertTrue( Tracking::enabled() );
		update_option( Options::SETTINGS, array( 'retention_days' => 30 ) ); // Saved before this setting existed.
		$this->assertTrue( Tracking::enabled() );
		$this->assertNull( Tracking::since() );
	}

	public function test_off_to_on_restarts_and_schedules() {
		self::save( array( 'referral_tracking' => false ) );
		$this->assertFalse( Tracking::enabled() );
		$this->assertNull( Tracking::since() );
		$this->assertFalse( wp_next_scheduled( SelfTest::ONCE_HOOK ) );
		self::save( array( 'referral_tracking' => true ) );
		$this->assertTrue( Tracking::enabled() );
		$this->assertSame( Days::today( time(), wp_timezone() ), Tracking::since() );
		$this->assertNotFalse( wp_next_scheduled( SelfTest::ONCE_HOOK ) );
	}

	public function test_other_changes_do_not_restart() {
		self::save( array( 'retention_days' => 14 ) );
		$this->assertNull( Tracking::since() );
	}

	public function test_garbage_since_is_null() {
		foreach ( array( '', 'yesterday', array(), 5, "2026-12-01\n", '2026-12-01' ) as $value ) {
			update_option( Options::REFERRALS_SINCE, $value );
			$this->assertSame( '2026-12-01' === $value ? $value : null, Tracking::since() );
		}
	}

	public function test_restart() {
		Tracking::restart( '2026-12-05' );
		$this->assertSame( '2026-12-05', Tracking::since() );
	}
}
