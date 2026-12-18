<?php
/**
 * The weekly email in the admin API.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

use Crawlward\Email\Weekly;

class RestEmailTest extends RestCase {

	public function set_up() {
		parent::set_up();
		reset_phpmailer_instance();
		add_filter(
			'wp_mail_from',
			function () {
				return 'wordpress@mybakery.example';
			}
		);
	}

	public function tear_down() {
		reset_phpmailer_instance();
		wp_clear_scheduled_hook( Weekly::HOOK );
		parent::tear_down();
	}

	public function test_before_any_email() {
		$this->assertSame(
			array(
				'to'   => get_option( 'admin_email' ),
				'last' => null,
				'next' => null,
			),
			$this->ok( 'email', $this->get( '/email' ) )
		);
	}

	public function test_next_one_while_on() {
		$this->post( '/settings', array( 'email_enabled' => true ) );
		$next = $this->ok( 'email', $this->get( '/email' ) )['next'];
		$this->assertSame( wp_next_scheduled( Weekly::HOOK ), $next );
		$this->assertGreaterThan( time(), $next );
		$this->post( '/settings', array( 'email_enabled' => false ) );
		$this->assertNull( $this->ok( 'email', $this->get( '/email' ) )['next'] );
	}

	public function test_sends_a_test() {
		$data = $this->ok( 'email-test', $this->post( '/email/test' ) );
		$this->assertTrue( $data['ok'] );
		$this->assertSame(
			array(
				'time'  => $this->now,
				'ok'    => true,
				'error' => null,
			),
			$data['last']
		);
		$this->assertSame( get_option( 'admin_email' ), tests_retrieve_phpmailer_instance()->get_recipient( 'to' )->address );
		$this->assertSame( $data['last'], $this->ok( 'email', $this->get( '/email' ) )['last'] );
	}

	public function test_sent_but_the_answer_fails_does_not_say_try_again() {
		add_action(
			'phpmailer_init',
			function () {
				add_filter(
					'pre_get_scheduled_event',
					function () {
						throw new \RuntimeException( 'tests' );
					}
				);
			}
		);
		$answer = $this->post( '/email/test' );
		remove_all_filters( 'pre_get_scheduled_event' );
		remove_all_actions( 'phpmailer_init' );
		$this->assert_error( 500, 'crawlward_saved', $answer ); // Not "try again": that would send a second email.
	}

	public function test_a_refused_test_without_a_reason_is_an_answer() {
		add_filter( 'pre_wp_mail', '__return_false' );
		$data = $this->ok( 'email-test', $this->post( '/email/test' ) );
		$this->assertFalse( $data['ok'] );
		$this->assertSame( '', $data['last']['error'] );
	}

	public function test_unreadable_data_is_still_an_email() {
		$repair = $this->break_table( 'daily_bot' );
		$data   = $this->ok( 'email-test', $this->post( '/email/test' ) );
		$repair();
		$this->assertTrue( $data['ok'] );
	}
}
