<?php
/**
 * Automatic check that visitor counting works.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

use Crawlward\Cache\SelfTest;
use Crawlward\Options;
use Crawlward\Referrals\Check;
use Crawlward\Referrals\Counter;
use Crawlward\Referrals\Tracking;
use Crawlward\Registry\Store;
use WP_Error;
use WP_REST_Request;
use WP_UnitTestCase;

class ReferralCheckRunTest extends WP_UnitTestCase {

	use Tables;

	const PAGE    = '<html><script id="crawlward-beacon">x</script></html>';
	const UNKNOWN = '{"code":"crawlward_unknown_source","message":"","data":{"status":400}}';

	/** Requests made: method and URL. */
	private $requests = array();

	private $now;

	public function set_up() {
		parent::set_up();
		$this->tables_set_up();
		Store::install( Store::bundled( CRAWLWARD_DIR . 'data/registry.snapshot.json' ) );
		add_option( Options::SETTINGS, Options::settings() );
		update_option( 'timezone_string', 'UTC' );
		$this->now = strtotime( '2026-12-12 10:00:00 UTC' );
		wp_clear_scheduled_hook( SelfTest::ONCE_HOOK );
	}

	public function tear_down() {
		update_option( 'timezone_string', '' );
		wp_clear_scheduled_hook( SelfTest::ONCE_HOOK );
		$this->tables_tear_down();
		parent::tear_down();
	}

	private static function http( $code, $body ) {
		return array(
			'headers'  => array(),
			'body'     => $body,
			'response' => array(
				'code'    => $code,
				'message' => '',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/** Fakes the site's answers; an answer may be a callable taking the request arguments. */
	private function site( $page, $endpoint ) {
		remove_all_filters( 'pre_http_request' );
		$this->requests = array();
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) use ( $page, $endpoint ) {
				$this->requests[] = $args['method'] . ' ' . $url;
				$answer           = 'POST' === $args['method'] ? $endpoint : $page;
				return is_callable( $answer ) ? $answer( $args ) : $answer;
			},
			10,
			3
		);
	}

	private function healthy() {
		$this->site( self::http( 200, self::PAGE ), self::http( 400, self::UNKNOWN ) );
	}

	private function without_script() {
		$this->site( self::http( 200, '<html></html>' ), self::http( 400, self::UNKNOWN ) );
	}

	private function days( $n ) {
		return $this->now + $n * DAY_IN_SECONDS;
	}

	public function test_unknown_before_first_run() {
		$this->assertSame( 'unknown', Check::result()['result'] );
		$this->assertSame( 'unconfirmed', Check::status( $this->now ) );
	}

	public function test_ok() {
		$this->healthy();
		$run = Check::run( $this->now );
		$this->assertSame(
			array(
				'result' => 'ok',
				'time'   => $this->now,
				'broken' => null,
			),
			$run
		);
		$this->assertSame( $run, Check::result() );
		$this->assertSame( array( 'GET ' . home_url( '/' ), 'POST ' . rest_url( 'crawlward/v1/referral' ) ), $this->requests );
		$this->assertSame( 'working', Check::status( $this->now ) );
		$this->assertNull( Tracking::since() );
	}

	public function test_no_script() {
		$this->without_script();
		$this->assertSame( 'no_script', Check::run( $this->now )['result'] );
		$this->assertSame( 'broken', Check::status( $this->now ) );
	}

	public function test_home_errors() {
		foreach ( array( new WP_Error( 'x' ), self::http( 301, '' ), self::http( 503, self::PAGE ) ) as $page ) {
			$this->site( $page, self::http( 400, self::UNKNOWN ) );
			$this->assertSame( 'error', Check::run( $this->now )['result'] );
			$this->assertCount( 1, $this->requests );
		}
		$this->assertSame( 'unconfirmed', Check::status( $this->now ) );
	}

	public function test_endpoint_blocked() {
		foreach (
			array(
				self::http( 401, '{"code":"rest_login_required"}' ),
				self::http( 404, '{"code":"rest_no_route"}' ),
				self::http( 400, '{"code":"rest_disabled"}' ),
				self::http( 400, 'nope' ),
				self::http( 200, '<html></html>' ),
			) as $answer
		) {
			$this->site( self::http( 200, self::PAGE ), $answer );
			$this->assertSame( 'endpoint_blocked', Check::run( $this->now )['result'] );
		}
	}

	public function test_endpoint_unreachable() {
		$this->site( self::http( 200, self::PAGE ), new WP_Error( 'timeout' ) );
		$this->assertSame( 'error', Check::run( $this->now )['result'] );
	}

	public function test_skipped_when_off() {
		$this->healthy();
		update_option( Options::SETTINGS, array_merge( Options::settings(), array( 'referral_tracking' => false ) ) );
		Check::run( $this->now );
		Check::daily();
		$this->assertSame( array(), $this->requests );
		$this->assertFalse( get_option( Options::REFERRAL_CHECK ) );
		$this->assertSame( 'off', Check::status( $this->now ) );
	}

	public function test_real_endpoint_answers_unknown_source() {
		global $wpdb;
		$this->site(
			self::http( 200, self::PAGE ),
			function ( $args ) {
				$request = new WP_REST_Request( 'POST', '/crawlward/v1/referral' );
				$request->set_body_params( $args['body'] );
				$response = rest_do_request( $request );
				return self::http( $response->get_status(), wp_json_encode( $response->get_data() ) );
			}
		);
		$this->assertSame( 'ok', Check::run( $this->now )['result'] );
		$this->assertSame( '0', $wpdb->get_var( 'SELECT COUNT(*) FROM ' . $this->table( 'daily_referral' ) ) );
	}

	public function test_visit_window() {
		$this->without_script();
		Check::run( $this->now );
		Counter::add( 'openai', '/a', $this->days( -7 ) );
		$this->assertSame( 'broken', Check::status( $this->now ) );
		Counter::add( 'openai', '/a', $this->days( -6 ) );
		$this->assertSame( 'working', Check::status( $this->now ) );
	}

	public function test_repair_restarts_reports() {
		$this->without_script();
		$this->assertSame( $this->now, Check::run( $this->now )['broken'] );
		$this->assertSame( $this->now, Check::run( $this->days( 1 ) )['broken'] );
		$this->site( new WP_Error( 'x' ), null );
		$this->assertSame( $this->now, Check::run( $this->days( 2 ) )['broken'] ); // Could not tell: still broken.
		$this->assertNull( Tracking::since() );
		$this->healthy();
		$this->assertNull( Check::run( $this->days( 3 ) )['broken'] );
		$this->assertSame( '2026-12-15', Tracking::since() );
		Check::run( $this->days( 10 ) );
		$this->assertSame( '2026-12-15', Tracking::since() );
	}

	public function test_repair_uses_first_visit() {
		$this->without_script();
		Check::run( $this->now );
		Counter::add( 'openai', '/a', $this->days( 2 ) );
		Counter::add( 'openai', '/a', $this->days( 3 ) );
		$this->healthy();
		Check::run( $this->days( 4 ) );
		$this->assertSame( '2026-12-14', Tracking::since() );
	}

	public function test_repair_never_moves_the_start_back() {
		$this->without_script();
		Check::run( $this->now );
		Counter::add( 'openai', '/a', $this->days( 2 ) );
		Tracking::restart( '2026-12-20' ); // Switched off after that visit, and on again on this day.
		$this->healthy();
		Check::run( $this->days( 8 ) );
		$this->assertSame( '2026-12-20', Tracking::since() );
	}

	public function test_visits_prove_the_repair_even_when_the_check_still_fails() {
		$this->without_script(); // E.g. only the home page is an old cached copy.
		Check::run( $this->now );
		Counter::add( 'openai', '/a', $this->days( 2 ) );
		$this->assertNull( Check::run( $this->days( 3 ) )['broken'] );
		$this->assertSame( '2026-12-14', Tracking::since() );
	}

	public function test_false_alarm_keeps_history() {
		Counter::add( 'openai', '/a', $this->days( -1 ) );
		$this->without_script();
		$this->assertNull( Check::run( $this->now )['broken'] );
		$this->healthy();
		Check::run( $this->days( 1 ) );
		$this->assertNull( Tracking::since() );
	}

	public function test_daily_only_while_not_ok() {
		$this->without_script();
		Check::daily();
		$this->assertCount( 1, $this->requests );
		$this->healthy();
		Check::daily();
		$this->assertCount( 2, $this->requests );
		Check::daily();
		$this->assertCount( 2, $this->requests );
	}

	public function test_hooks() {
		$this->assertSame( 20, has_action( SelfTest::HOOK, array( Check::class, 'hook' ) ) );
		$this->assertSame( 20, has_action( SelfTest::ONCE_HOOK, array( Check::class, 'hook' ) ) );
		$this->assertSame( 20, has_action( 'crawlward_retention', array( Check::class, 'daily' ) ) );
	}

	public function test_theme_switch_schedules() {
		$this->assertFalse( wp_next_scheduled( SelfTest::ONCE_HOOK ) );
		do_action( 'switch_theme', 'x', wp_get_theme(), wp_get_theme() );
		$this->assertNotFalse( wp_next_scheduled( SelfTest::ONCE_HOOK ) );
	}

	public function test_garbage_option() {
		update_option( Options::REFERRAL_CHECK, 'x' );
		$this->assertSame( 'unknown', Check::result()['result'] );
	}
}
