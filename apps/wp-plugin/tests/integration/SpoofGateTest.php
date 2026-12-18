<?php
/**
 * Spoof gate data (D1).
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

use Crawlward\Data\Rollup;
use Crawlward\Options;
use Crawlward\Plugin;
use Crawlward\Policy\SpoofGate;
use WP_UnitTestCase;

class SpoofGateTest extends WP_UnitTestCase {

	use Tables;

	public function set_up() {
		parent::set_up();
		$this->tables_set_up();
	}

	public function tear_down() {
		$this->tables_tear_down();
		parent::tear_down();
	}

	private static function autoloaded( $name ) {
		wp_cache_delete( 'alloptions', 'options' );
		return array_key_exists( $name, wp_load_alloptions() );
	}

	public function test_refresh_writes_option() {
		$now = strtotime( '2026-12-12 18:00:00 UTC' );
		$this->insert_event(
			array(
				'operator_id' => 'google',
				'ts'          => gmdate( 'Y-m-d H:i:s', $now - 600 ),
			)
		);
		SpoofGate::refresh( $now );
		$this->assertSame( array( 'google' => $now - 600 ), get_option( Options::SPOOF_GATE ) );
		$this->assertTrue( self::autoloaded( Options::SPOOF_GATE ) );
	}

	public function test_refresh_empties_gate_when_no_verified_visits() {
		update_option( Options::SPOOF_GATE, array( 'google' => 1 ), true );
		SpoofGate::refresh( time() );
		$this->assertSame( array(), get_option( Options::SPOOF_GATE ) );
	}

	public function test_refresh_runs_on_rollup_hook() {
		$this->insert_event( array( 'operator_id' => 'google' ) );
		do_action( 'crawlward_rollup' );
		$this->assertArrayHasKey( 'google', get_option( Options::SPOOF_GATE ) );
	}

	public function test_refresh_survives_held_rollup_lock() {
		global $wpdb;
		$this->insert_event( array( 'operator_id' => 'google' ) );
		$other = self::second_connection();
		$name  = $other->real_escape_string( Rollup::lock_name( DB_NAME, $wpdb->prefix ) );
		$other->query( "SELECT GET_LOCK('{$name}', 0)" );
		try {
			do_action( 'crawlward_rollup' );
		} finally {
			$other->query( "SELECT RELEASE_LOCK('{$name}')" );
			$other->close();
		}
		$this->assertArrayHasKey( 'google', get_option( Options::SPOOF_GATE ) );
	}

	public function test_ensure_option_adds_autoloaded_empty() {
		delete_option( Options::SPOOF_GATE );
		SpoofGate::ensure_option();
		$this->assertSame( array(), get_option( Options::SPOOF_GATE ) );
		$this->assertTrue( self::autoloaded( Options::SPOOF_GATE ) );
	}

	public function test_ensure_option_runs_on_admin_init() {
		delete_option( Options::SPOOF_GATE );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		Plugin::admin_init();
		$this->assertSame( array(), get_option( Options::SPOOF_GATE ) );
	}
}
