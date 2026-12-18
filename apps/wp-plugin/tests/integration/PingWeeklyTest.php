<?php
/**
 * The weekly usage ping: consent, timing, what is sent.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

use Crawlward\Lifecycle\Activator;
use Crawlward\Options;
use Crawlward\Ping\Payload;
use Crawlward\Ping\Sender;
use Crawlward\Ping\State;
use Crawlward\Ping\Weekly;
use Crawlward\Plugin;
use WP_Error;

class PingWeeklyTest extends RestCase {

	const URL = 'https://ping.test/v1/ping';

	/** @var array[] Requests made: url and args. */
	private $requests = array();

	/** @var callable|null The filter that moves the site. */
	private $moved = null;

	/** @var array|WP_Error Answer to every request. */
	private $answer;

	public function set_up() {
		parent::set_up();
		remove_filter( 'pre_http_request', array( RestCase::class, 'no_http' ) );
		$this->answer = array(
			'headers'  => array(),
			'body'     => '',
			'response' => array(
				'code'    => 204,
				'message' => 'No Content',
			),
			'cookies'  => array(),
		);
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) {
				$this->requests[] = array(
					'url'  => $url,
					'args' => $args,
				);
				return $this->answer;
			},
			10,
			3
		);
		Sender::$url_override = self::URL;
		wp_clear_scheduled_hook( Weekly::HOOK );
		delete_option( State::OPTION );
	}

	public function tear_down() {
		remove_all_filters( 'pre_http_request' );
		Sender::$url_override = null;
		wp_clear_scheduled_hook( Weekly::HOOK );
		delete_option( State::OPTION );
		remove_all_filters( 'home_url' );
		if ( null !== $this->moved ) {
			remove_filter( 'option_home', $this->moved, 20 );
		}
		unset( $_SERVER['HTTPS'] );
		parent::tear_down();
	}

	private function switch_on() {
		$this->assertTrue( Options::update_settings( array( 'usage_ping' => true ) ) );
	}

	/** The site's stored address is now another, as on a copy (wp-env fixes WP_HOME, so the option itself cannot change). */
	private function move_to( $url ) {
		$this->moved = function ( $home ) use ( $url ) {
			return is_callable( $url ) ? $url( $home ) : $url;
		};
		add_filter( 'option_home', $this->moved, 20 );
	}

	private function switch_off() {
		$this->assertTrue( Options::update_settings( array( 'usage_ping' => false ) ) );
	}

	/** Runs the job when it is due. */
	private function run_due() {
		return Weekly::run( State::get()['due'] );
	}

	private function body( $index = 0 ) {
		return json_decode( $this->requests[ $index ]['args']['body'], true );
	}

	public function test_off_never_sends() {
		$this->assertSame( 'off', Weekly::run( time() ) );
		Weekly::ensure( time() );
		Activator::activate( false );
		Plugin::admin_init();
		$this->assertSame( array(), $this->requests );
		$this->assertFalse( wp_next_scheduled( Weekly::HOOK ) );
		$this->assertFalse( get_option( State::OPTION ) );
	}

	public function test_switching_on_sends_nothing_yet() {
		$before = time();
		$this->switch_on();
		$this->assertSame( array(), $this->requests );
		$state = State::get();
		$this->assertMatchesRegularExpression( '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $state['install_id'] );
		$this->assertGreaterThanOrEqual( $before + Weekly::FIRST_DELAY, $state['due'] );
		$this->assertLessThanOrEqual( time() + Weekly::FIRST_DELAY, $state['due'] );
		$this->assertSame( $state['due'], wp_next_scheduled( Weekly::HOOK ) );
	}

	public function test_waits_until_due() {
		$this->switch_on();
		$due = State::get()['due'];
		$this->assertSame( 'waiting', Weekly::run( $due - 60 ) );
		$this->assertSame( array(), $this->requests );
		$this->assertSame( $due, wp_next_scheduled( Weekly::HOOK ) );
	}

	public function test_first_run_sends_the_payload() {
		update_option( 'admin_email', 'anna@mybakery.example' );
		$this->switch_on();
		$due = State::get()['due'];
		$this->assertSame( 'sent', Weekly::run( $due ) );

		$this->assertCount( 1, $this->requests );
		$request = $this->requests[0];
		$this->assertSame( self::URL, $request['url'] );
		$this->assertSame( 'POST', $request['args']['method'] );
		$this->assertSame( 'application/json', $request['args']['headers']['Content-Type'] );
		$this->assertSame( 'Crawlward/' . CRAWLWARD_VERSION, $request['args']['user-agent'] );
		$this->assertSame( 0, $request['args']['redirection'] );
		$this->assertSame( array(), $request['args']['cookies'] );

		$body = $this->body();
		$this->assert_contract( 'ping', $body );
		$this->assertSame( Payload::KEYS, array_keys( $body ) );
		$this->assertSame( State::get()['install_id'], $body['install_id'] );
		$raw = $request['args']['body'];
		foreach ( array( home_url(), WP_TESTS_DOMAIN, 'anna@mybakery.example', get_bloginfo( 'name' ) ) as $secret ) {
			$this->assertStringNotContainsString( $secret, $raw );
		}

		$state = State::get();
		$this->assertSame(
			array(
				'time'  => $due,
				'ok'    => true,
				'error' => null,
			),
			$state['last']
		);
		$this->assertSame( $due + Weekly::INTERVAL, $state['due'] );
		$this->assertSame( $state['due'], wp_next_scheduled( Weekly::HOOK ) );
	}

	public function test_double_run_sends_once() {
		$this->switch_on();
		$due = State::get()['due'];
		Weekly::run( $due );
		$this->assertSame( 'waiting', Weekly::run( $due ) );
		$this->assertCount( 1, $this->requests );
	}

	public function test_simultaneous_runs_send_once() {
		$this->switch_on();
		$due = State::get()['due'];
		add_option( Weekly::LOCK, $due, '', false ); // Another run holds the claim.
		$this->assertSame( 'busy', Weekly::run( $due ) );
		$this->assertCount( 0, $this->requests );
		delete_option( Weekly::LOCK );
		$this->assertSame( 'sent', Weekly::run( $due ) );
		$this->assertFalse( get_option( Weekly::LOCK ) );
	}

	public function test_failed_retry_write_retries_next_day() {
		$this->switch_on();
		$due          = State::get()['due'];
		$this->answer = new WP_Error( 'http_request_failed', 'down' );
		$refused      = 0;
		$refuse       = function ( $value, $old ) use ( &$refused ) {
			if ( 0 === $refused && is_array( $value ) && isset( $value['last'] ) ) {
				++$refused;
				return $old; // The write of the failure and the retry day is lost.
			}
			return $value;
		};
		add_filter( 'pre_update_option_' . State::OPTION, $refuse, 10, 2 );
		$this->assertSame( 'failed', Weekly::run( $due ) );
		remove_filter( 'pre_update_option_' . State::OPTION, $refuse, 10 );
		$this->assertSame( 1, $refused );
		$this->assertSame( $due + Weekly::RETRY, State::get()['due'], 'not a week later' );
	}

	public function test_unstored_first_due_is_not_ignored() {
		$this->switch_on();
		State::update( array( 'due' => null ) );
		$refuse = function ( $value, $old ) {
			return $old;
		};
		add_filter( 'pre_update_option_' . State::OPTION, $refuse, 10, 2 );
		$now = time();
		$this->assertSame( 'failed', Weekly::run( $now ) );
		remove_filter( 'pre_update_option_' . State::OPTION, $refuse, 10 );
		$this->assertSame( $now + Weekly::RETRY, wp_next_scheduled( Weekly::HOOK ) );
		$this->assertCount( 0, $this->requests );
	}

	public function test_http_ping_url_refused() {
		$this->switch_on();
		Sender::$url_override = 'http://ping.test/v1/ping';
		$this->assertSame( 'failed', $this->run_due() );
		$this->assertCount( 0, $this->requests );
		$this->assertStringStartsWith( 'Ping URL must be https', State::get()['last']['error'] );
	}

	public function test_ping_strict_args() {
		$this->switch_on();
		$this->run_due();
		$this->assertTrue( $this->requests[0]['args']['sslverify'] );
		$this->assertSame( 0, $this->requests[0]['args']['redirection'] );
	}

	public function test_ping_redirect_is_a_failure() {
		$this->switch_on();
		$this->answer['response'] = array(
			'code'    => 302,
			'message' => 'Found',
		);
		$this->assertSame( 'failed', $this->run_due() );
		$this->assertSame( 'Redirect refused: HTTP 302', State::get()['last']['error'] );
	}

	public function test_next_one_a_week_later() {
		$this->switch_on();
		$this->run_due();
		$this->assertSame( 'sent', $this->run_due() );
		$this->assertCount( 2, $this->requests );
		$this->assertSame( $this->body( 0 )['install_id'], $this->body( 1 )['install_id'] );
	}

	public function test_failure_retries_after_a_day() {
		$this->switch_on();
		$due          = State::get()['due'];
		$this->answer = array(
			'headers'  => array(),
			'body'     => '',
			'response' => array(
				'code'    => 500,
				'message' => 'Internal Server Error',
			),
			'cookies'  => array(),
		);
		$this->assertSame( 'failed', Weekly::run( $due ) );
		$state = State::get();
		$this->assertSame(
			array(
				'time'  => $due,
				'ok'    => false,
				'error' => 'HTTP 500',
			),
			$state['last']
		);
		$this->assertSame( $due + Weekly::RETRY, $state['due'] );
		$this->assertSame( $state['due'], wp_next_scheduled( Weekly::HOOK ) );

		$this->answer = new WP_Error( 'http_request_failed', 'cURL error 28: timed out' );
		$this->assertSame( 'failed', $this->run_due() );
		$this->assertSame( 'cURL error 28: timed out', State::get()['last']['error'] );
	}

	public function test_unreadable_numbers_send_nothing() {
		$this->switch_on();
		$due    = State::get()['due'];
		$repair = $this->break_table( 'daily_bot' );
		try {
			$this->assertSame( 'failed', Weekly::run( $due ) );
		} finally {
			$repair();
		}
		$this->assertSame( array(), $this->requests );
		$state = State::get();
		$this->assertFalse( $state['last']['ok'] );
		$this->assertSame( $due + Weekly::RETRY, $state['due'] );
	}

	public function test_switching_off_forgets() {
		$this->switch_on();
		$this->run_due();
		$first = State::get()['install_id'];
		$this->switch_off();
		$this->assertFalse( get_option( State::OPTION ) );
		$this->assertFalse( wp_next_scheduled( Weekly::HOOK ) );
		$this->switch_on();
		$this->assertNotSame( $first, State::get()['install_id'] );
		$this->assertNull( State::get()['last'] );
	}

	public function test_copied_site_gets_new_id() {
		$this->switch_on();
		$this->run_due();
		$first = State::get();
		$this->move_to( 'https://copy.example' );
		$this->assertSame( 'sent', $this->run_due() );
		$this->assertNotSame( $first['install_id'], $this->body( 1 )['install_id'] );
		$this->assertSame( State::get()['install_id'], $this->body( 1 )['install_id'] );
	}

	public function test_admin_visit_renews_a_copied_id() {
		$this->switch_on();
		$first = State::get();
		$this->move_to( 'https://copy.example' );
		Weekly::ensure( time() );
		$now = State::get();
		$this->assertNotSame( $first['install_id'], $now['install_id'] );
		$this->assertSame( $first['due'], $now['due'] );
	}

	public function test_same_site_keeps_its_id_over_https_and_url_filters() {
		$this->switch_on();
		$first            = State::get()['install_id'];
		$_SERVER['HTTPS'] = 'on'; // Admin over HTTPS, home stored as http://.
		Weekly::ensure( time() );
		$this->assertSame( $first, State::get()['install_id'] );
		add_filter(
			'home_url',
			function ( $url ) {
				return $url . '/en'; // A language plugin, per request.
			}
		);
		Weekly::ensure( time() );
		$this->assertSame( $first, State::get()['install_id'] );
		$this->move_to(
			function ( $home ) {
				return strtoupper( (string) $home ) . '/'; // Same address, written differently.
			}
		);
		Weekly::ensure( time() );
		$this->assertSame( $first, State::get()['install_id'] );
	}

	public function test_damaged_state_is_replaced() {
		$this->switch_on();
		update_option( State::OPTION, 'x', false );
		$this->assertSame( 'waiting', Weekly::run( time() ) ); // No due date: the first report is planned again.
		$this->assertSame( 'sent', $this->run_due() );
		$this->assert_contract( 'ping', $this->body() );

		update_option(
			State::OPTION,
			array(
				'install_id' => 'abc',
				'site'       => 7,
				'due'        => 'soon',
				'last'       => array( 'time' => 'x' ),
			),
			false
		);
		$this->assertSame( array(), array_filter( State::get() ) );
		$this->assertSame( 'waiting', Weekly::run( time() ) );
		$this->assertSame( 'sent', $this->run_due() );
		$this->assertNotSame( 'abc', $this->body( 1 )['install_id'] );
		$this->assert_contract( 'ping', $this->body( 1 ) );
	}

	public function test_off_with_leftover_state_forgets_it() {
		update_option( State::OPTION, array( 'install_id' => wp_generate_uuid4() ), false );
		Weekly::ensure( time() );
		$this->assertFalse( get_option( State::OPTION ) );
	}

	public function test_each_site_of_a_network_reports_alone() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Runs in the multisite pass of test:php:wp.' );
		}
		$site = self::factory()->blog->create();
		$this->switch_on();
		switch_to_blog( $site );
		$this->switch_on();
		$other = State::get()['install_id'];
		restore_current_blog();
		$this->assertNotSame( $other, State::get()['install_id'] );

		$this->switch_off();
		switch_to_blog( $site );
		$this->assertSame( $other, State::get()['install_id'] );
		$this->assertNotFalse( wp_next_scheduled( Weekly::HOOK ) );
		$this->switch_off();
		restore_current_blog();
		wp_delete_site( $site );
	}
}
