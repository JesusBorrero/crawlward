<?php
/**
 * What the weekly email remembers.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

use Crawlward\Data\Days;
use Crawlward\Email\State;
use Crawlward\Lifecycle\Activator;
use Crawlward\Lifecycle\Uninstaller;
use Crawlward\Options;
use WP_UnitTestCase;

class EmailStateTest extends WP_UnitTestCase {

	use Tables;

	const NOTHING = array(
		'active_since' => null,
		'week'         => null,
		'silence'      => null,
		'suggested'    => array(),
		'last'         => null,
	);

	public function set_up() {
		parent::set_up();
		$this->tables_set_up();
	}

	public function tear_down() {
		update_option( 'timezone_string', '' ); // Creating tables ends the test's transaction.
		$this->tables_tear_down();
		parent::tear_down();
	}

	public function test_activation_stores_the_local_day() {
		update_option( 'timezone_string', 'Pacific/Kiritimati' );
		Activator::activate( false );
		$today = Days::today( time(), wp_timezone() );
		$this->assertSame( $today, State::get()['active_since'] );

		State::update(
			array(
				'active_since' => '2026-01-01',
				'week'         => '2026-01-05',
			)
		);
		Activator::activate( false );
		$this->assertSame( $today, State::get()['active_since'], 'nothing was counted while it was off' );
		$this->assertSame( '2026-01-05', State::get()['week'] );
	}

	public function test_damaged_state_is_empty() {
		$this->assertSame( self::NOTHING, State::get() );
		foreach ( array(
			'text',
			array(
				'active_since' => '2026-13-99x',
				'week'         => '2026-13-99',
				'silence'      => 'cron',
				'suggested'    => array( 'openai' => array() ),
				'last'         => array( 'time' => 'yesterday' ),
			),
		) as $damaged ) {
			update_option( Options::EMAIL, $damaged );
			$this->assertSame( self::NOTHING, State::get() );
		}
	}

	public function test_kept_as_written() {
		$state = array(
			'active_since' => '2026-12-01',
			'week'         => '2026-12-07',
			'silence'      => array( 'cache_cached' ),
			'suggested'    => array( 'openai' ),
			'last'         => array(
				'time'  => 5,
				'ok'    => false,
				'error' => 'No route to host',
			),
		);
		$this->assertTrue( State::update( $state ) );
		$this->assertTrue( State::update( $state ), 'the same again is a success too' );
		$this->assertSame( $state, State::get() );

		State::reset_messages();
		$this->assertSame(
			array_merge(
				$state,
				array(
					'silence'   => null,
					'suggested' => array(),
				)
			),
			State::get()
		);
	}

	public function test_not_autoloaded_and_removed() {
		Activator::activate( false );
		$this->assertArrayNotHasKey( Options::EMAIL, wp_load_alloptions( true ) );
		Uninstaller::run();
		$this->assertFalse( get_option( Options::EMAIL ) );
	}

	public function test_active_since_without_an_activation() {
		global $wpdb;
		$now = strtotime( '2026-12-12 18:00:00 UTC' );
		$this->assertSame( '2026-12-12', State::active_since( $now ) );
		delete_option( Options::EMAIL );
		$wpdb->insert(
			$this->table( 'daily_bot' ),
			array(
				'day'         => '2026-12-03',
				'bot_id'      => 'gptbot',
				'operator_id' => 'openai',
				'category'    => 'training',
			)
		);
		$this->assertSame( '2026-12-03', State::active_since( $now ) );
		$this->assertSame( '2026-12-03', State::get()['active_since'] );
	}

	public function test_unreadable_data_says_nothing_about_the_first_day() {
		$now    = strtotime( '2026-12-12 18:00:00 UTC' );
		$repair = $this->break_table( 'daily_bot' );
		$day    = State::active_since( $now );
		$repair();
		$this->assertSame( '', $day, 'before every week, so that the email reports the problem' );
		$this->assertNull( State::get()['active_since'] );
	}

	public function test_a_change_keeps_what_another_request_stored() {
		global $wpdb;
		State::update( array( 'week' => '2026-11-30' ) );
		State::get();
		// The weekly run, while a slow test email is on its way in this request.
		$other = array_merge( self::NOTHING, array( 'week' => '2026-12-07', 'suggested' => array( 'openai' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$wpdb->update( $wpdb->options, array( 'option_value' => maybe_serialize( $other ) ), array( 'option_name' => Options::EMAIL ) );
		State::update( array( 'active_since' => '2026-12-01' ) );
		$this->assertSame( array( '2026-12-07', array( 'openai' ) ), array( State::get()['week'], State::get()['suggested'] ) );
	}
}
