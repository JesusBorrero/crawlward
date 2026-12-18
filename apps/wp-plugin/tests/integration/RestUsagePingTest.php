<?php
/**
 * The usage ping in the admin API: what would be sent, and what happened last.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

use Crawlward\Options;
use Crawlward\Ping\State;
use Crawlward\Ping\Weekly;

class RestUsagePingTest extends RestCase {

	public function set_up() {
		parent::set_up();
		wp_clear_scheduled_hook( Weekly::HOOK );
		delete_option( State::OPTION );
	}

	public function tear_down() {
		wp_clear_scheduled_hook( Weekly::HOOK );
		delete_option( State::OPTION );
		parent::tear_down();
	}

	public function test_off_shows_an_example_that_is_not_kept() {
		$first = $this->ok( 'usage-ping', $this->get( '/usage-ping' ) );
		$this->assertFalse( $first['on'] );
		$this->assertTrue( $first['example'] );
		$this->assertNull( $first['last'] );
		$this->assertNull( $first['next'] );
		$this->assertFalse( get_option( State::OPTION ) );
		$second = $this->ok( 'usage-ping', $this->get( '/usage-ping' ) );
		$this->assertNotSame( $first['payload']['install_id'], $second['payload']['install_id'] );
	}

	public function test_on_shows_the_real_report() {
		$this->assertTrue( Options::update_settings( array( 'usage_ping' => true ) ) );
		$data = $this->ok( 'usage-ping', $this->get( '/usage-ping' ) );
		$this->assertTrue( $data['on'] );
		$this->assertFalse( $data['example'] );
		$this->assertSame( State::get()['install_id'], $data['payload']['install_id'] );
		$this->assertSame( wp_next_scheduled( Weekly::HOOK ), $data['next'] );
		$this->assertNull( $data['last'] );
	}

	public function test_unstorable_id_is_reported_not_example() {
		$this->assertTrue( Options::update_settings( array( 'usage_ping' => true ) ) );
		delete_option( State::OPTION );
		$refuse = function ( $value, $old ) {
			return $old;
		};
		add_filter( 'pre_update_option_' . State::OPTION, $refuse, 10, 2 );
		$data = $this->ok( 'usage-ping', $this->get( '/usage-ping' ) );
		remove_filter( 'pre_update_option_' . State::OPTION, $refuse, 10 );
		$this->assertTrue( $data['on'] );
		$this->assertSame( 'id_not_stored', $data['error'] );
		$this->assertNull( $this->ok( 'usage-ping', $this->get( '/usage-ping' ) )['error'] );
	}

	public function test_last_failure() {
		$this->assertTrue( Options::update_settings( array( 'usage_ping' => true ) ) );
		Weekly::run( State::get()['due'] ); // RestCase answers every HTTP request with an error.
		$data = $this->ok( 'usage-ping', $this->get( '/usage-ping' ) );
		$this->assertFalse( $data['last']['ok'] );
		$this->assertSame( 'tests', $data['last']['error'] );
	}

	public function test_unreadable_numbers() {
		$repair = $this->break_table( 'daily_bot' );
		try {
			$data = $this->ok( 'usage-ping', $this->get( '/usage-ping' ) );
		} finally {
			$repair();
		}
		$this->assertNull( $data['payload'] );
	}
}
