<?php
/**
 * llms.txt live self-check.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

use Crawlward\Llms\Check;
use Crawlward\Llms\Content;
use Crawlward\Llms\Status;
use Crawlward\Options;
use WP_Error;
use WP_UnitTestCase;

class LlmsCheckTest extends WP_UnitTestCase {

	/** @var array|null Last request (url, args). */
	private $request = null;

	public function set_up() {
		parent::set_up();
		add_option( Options::SETTINGS, Options::settings() ); // As activation does; update_option on a missing option fires add hooks only.
	}

	public function tear_down() {
		wp_clear_scheduled_hook( Check::HOOK );
		parent::tear_down();
	}

	/** Fakes the loopback response. */
	private function respond( $response ) {
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) use ( $response ) {
				$this->request = array(
					'url'  => $url,
					'args' => $args,
				);
				return $response;
			},
			10,
			3
		);
	}

	private static function http( $code, array $headers = array() ) {
		return array(
			'headers'  => $headers,
			'body'     => '',
			'response' => array(
				'code'    => $code,
				'message' => '',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	public function test_ours() {
		$this->respond( self::http( 200, array( 'x-crawlward' => 'llms' ) ) );
		$result = Check::run( 1700000000 );
		$this->assertSame(
			array(
				'result' => 'ours',
				'http'   => 200,
				'time'   => 1700000000,
			),
			$result
		);
		$this->assertSame( $result, get_option( Check::OPTION ) );
		global $wpdb;
		$this->assertContains( $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", Check::OPTION ) ), array( 'no', 'off' ) );
	}

	public function test_other_missing_error() {
		$this->respond( self::http( 200 ) );
		$this->assertSame( 'other', Check::run()['result'] );
		remove_all_filters( 'pre_http_request' );
		$this->respond( self::http( 404, array( 'x-crawlward' => 'llms' ) ) );
		$this->assertSame( 'missing', Check::run()['result'] );
		remove_all_filters( 'pre_http_request' );
		$this->respond( new WP_Error( 'http_request_failed', 'refused' ) );
		$error = Check::run();
		$this->assertSame( 'error', $error['result'] );
		$this->assertSame( 0, $error['http'] );
	}

	public function test_request_args() {
		$this->respond( self::http( 200 ) );
		Check::run();
		$this->assertSame( home_url( '/llms.txt' ), $this->request['url'] );
		$this->assertSame( 5, $this->request['args']['timeout'] );
		$this->assertSame( 0, $this->request['args']['redirection'] );
		$this->assertFalse( $this->request['args']['sslverify'] );
	}

	public function test_flip_on_schedules_once() {
		$n   = 7;
		$set = function ( $on ) use ( &$n ) {
			set_transient( Content::CACHE, 'x', DAY_IN_SECONDS );
			// retention_days changes each time so every call is a real update (an unchanged value fires no hook).
			update_option(
				Options::SETTINGS,
				array_merge(
					Options::settings(),
					array(
						'llms_txt'       => $on,
						'retention_days' => ++$n,
					)
				)
			);
			$this->assertFalse( get_transient( Content::CACHE ) );
		};
		$set( false );
		$this->assertFalse( wp_next_scheduled( Check::HOOK ) );
		$set( 'true' );
		$first = wp_next_scheduled( Check::HOOK );
		$this->assertNotFalse( $first );
		$set( true );
		$this->assertSame( $first, wp_next_scheduled( Check::HOOK ) );
		wp_clear_scheduled_hook( Check::HOOK );
		$set( true );
		$this->assertFalse( wp_next_scheduled( Check::HOOK ), 'on → on does not schedule' );
		$set( false );
		$this->assertFalse( wp_next_scheduled( Check::HOOK ), 'on → off does not schedule' );
	}

	public function test_status_includes_check() {
		$this->assertNull( Status::get()['check'] );
		$this->respond( self::http( 200 ) );
		$result = Check::run();
		$this->assertSame( $result, Status::get()['check'] );
	}

	public function test_hooks_wired() {
		$this->assertSame( 10, has_action( Check::HOOK, array( Check::class, 'hook' ) ) );
		$this->assertSame( 10, has_action( 'update_option_' . Options::SETTINGS, array( Check::class, 'on_settings_update' ) ) );
	}
}
