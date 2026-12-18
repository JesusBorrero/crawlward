<?php
/**
 * Public endpoint the beacon calls.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

use Crawlward\Logging\Logger;
use Crawlward\Options;
use Crawlward\Plugin;
use Crawlward\Policy\Enforcer;
use Crawlward\Referrals\Endpoint;
use Crawlward\Registry\Store;
use Crawlward\Request;
use WP_REST_Request;
use WP_UnitTestCase;

class ReferralEndpointTest extends WP_UnitTestCase {

	use Tables;

	const GPTBOT = 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; GPTBot/1.2; +https://openai.com/gptbot)';

	private $server;

	public function set_up() {
		parent::set_up();
		$this->tables_set_up();
		Store::install( Store::bundled( CRAWLWARD_DIR . 'data/registry.snapshot.json' ) );
		add_option( Options::SETTINGS, Options::settings() );
		Request::reset();
		Logger::reset();
		Enforcer::reset();
		$this->server              = $_SERVER;
		$_SERVER['REMOTE_ADDR']    = '203.0.113.77';
		Endpoint::$now             = strtotime( '2026-12-12 10:00:00 UTC' );
		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride -- fresh routes.
		remove_all_actions( 'shutdown' );
	}

	public function tear_down() {
		global $wpdb;
		$wpdb->hide_errors();
		$_SERVER                   = $this->server;
		Endpoint::$now             = null;
		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		remove_all_actions( 'shutdown' );
		Request::reset();
		Logger::reset();
		Enforcer::reset();
		$this->tables_tear_down();
		parent::tear_down();
	}

	private function post( array $params, array $headers = array() ) {
		$request = new WP_REST_Request( 'POST', '/crawlward/v1/referral' );
		$request->set_header( 'host', 'example.org' );
		foreach ( $headers as $name => $value ) {
			$request->set_header( $name, $value );
		}
		$request->set_body_params( $params );
		return rest_do_request( $request );
	}

	private function visit( $path = '/a', array $headers = array() ) {
		return $this->post(
			array(
				'path'   => $path,
				'source' => 'chatgpt.com',
			),
			$headers
		);
	}

	private function rows() {
		global $wpdb;
		return $wpdb->get_results( 'SELECT operator_id, path, visits FROM ' . $this->table( 'daily_referral' ), ARRAY_A );
	}

	private function total() {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT SUM(visits) FROM ' . $this->table( 'daily_referral' ) );
	}

	private function assert_error( $status, $code, $response ) {
		$this->assertSame( $status, $response->get_status() );
		$this->assertSame( $code, $response->get_data()['code'] );
	}

	public function test_valid_visit() {
		$response = $this->post(
			array(
				'path'   => '/a/?p=5&utm_source=x&s=me@example.com',
				'source' => 'WWW.chatgpt.com',
			)
		);
		$this->assertSame( 204, $response->get_status() );
		$this->assertNull( $response->get_data() );
		$this->assertSame(
			array(
				array(
					'operator_id' => 'openai',
					'path'        => '/a/?p=5',
					'visits'      => '1',
				),
			),
			$this->rows()
		);
	}

	/** @dataProvider bad_input */
	public function test_bad_input( $code, array $params ) {
		$this->assert_error( 400, $code, $this->post( $params ) );
		$this->assertSame( array(), $this->rows() );
	}

	public static function bad_input() {
		$path   = function ( $value ) {
			return array(
				'crawlward_bad_path',
				array(
					'source' => 'chatgpt.com',
					'path'   => $value,
				),
			);
		};
		$source = function ( $value ) {
			return array(
				'crawlward_unknown_source',
				array(
					'source' => $value,
					'path'   => '/a',
				),
			);
		};
		return array(
			'nothing'        => array( 'crawlward_unknown_source', array() ),
			'unknown source' => $source( 'example.com' ),
			'array source'   => $source( array( 'chatgpt.com' ) ),
			'no path'        => array( 'crawlward_bad_path', array( 'source' => 'chatgpt.com' ) ),
			'array path'     => $path( array( '/a' ) ),
			'empty path'     => $path( '' ),
			'relative path'  => $path( 'a' ),
			'other host'     => $path( '//evil.test' ),
			'control char'   => $path( "/a\x01" ),
			'newline at end' => $path( "/a\n" ),
			'too long'       => $path( '/' . str_repeat( 'a', 2048 ) ),
		);
	}

	public function test_longest_path_is_accepted() {
		$this->assertSame( 204, $this->visit( '/' . str_repeat( 'a', 2047 ) )->get_status() );
		$this->assertSame( 512, strlen( $this->rows()[0]['path'] ) );
	}

	public function test_json_garbage() {
		foreach ( array( '[1]', '"x"', '{' ) as $body ) {
			$request = new WP_REST_Request( 'POST', '/crawlward/v1/referral' );
			$request->set_header( 'content-type', 'application/json' );
			$request->set_body( $body );
			$this->assertSame( 400, rest_do_request( $request )->get_status(), $body );
		}
		$this->assertSame( array(), $this->rows() );
	}

	public function test_origin() {
		foreach ( array( 'https://evil.test', 'https://example.org.evil.test' ) as $origin ) {
			$this->assert_error( 403, 'crawlward_bad_origin', $this->visit( '/a', array( 'origin' => $origin ) ) );
		}
		$this->assertSame( array(), $this->rows() );
		$home = home_url();
		foreach ( array( 'null', 'http://example.org', 'https://EXAMPLE.org:8443', $home ) as $origin ) {
			$this->assertSame( 204, $this->visit( '/a', array( 'origin' => $origin ) )->get_status(), $origin );
		}
		// A site answering on another host than its home URL, seen directly and through a proxy that rewrites Host.
		$this->assertSame(
			204,
			$this->visit(
				'/a',
				array(
					'host'   => 'fr.example.net:8080',
					'origin' => 'https://fr.example.net',
				)
			)->get_status()
		);
		$this->assertSame(
			204,
			$this->visit(
				'/a',
				array(
					'host'   => 'backend.internal',
					'origin' => $home,
				)
			)->get_status()
		);
	}

	public function test_rate_limit() {
		for ( $i = 0; $i < 12; $i++ ) {
			$this->post( array( 'source' => 'nope' ) ); // Rejected requests do not use up the limit.
		}
		for ( $i = 0; $i < 10; $i++ ) {
			$this->assertSame( 204, $this->visit()->get_status(), "visit {$i}" );
		}
		$this->assert_error( 429, 'crawlward_rate_limited', $this->visit() );
		$this->assertSame( 10, $this->total() );
		Endpoint::$now += 60;
		$this->assertSame( 204, $this->visit()->get_status() );
		$this->assertSame( 11, $this->total() );
	}

	public function test_shared_limit_behind_proxy() {
		$_SERVER['REMOTE_ADDR'] = '10.0.0.1';
		for ( $i = 0; $i < 60; $i++ ) {
			$this->assertSame( 204, $this->visit()->get_status(), "visit {$i}" );
		}
		$this->assertSame( 429, $this->visit()->get_status() );
		unset( $_SERVER['REMOTE_ADDR'] ); // No address at all: the same shared limit.
		$this->assertSame( 429, $this->visit()->get_status() );
	}

	public function test_switched_off_counts_nothing() {
		update_option( Options::SETTINGS, array_merge( Options::settings(), array( 'referral_tracking' => false ) ) );
		$this->assertSame( 204, $this->visit()->get_status() );
		$this->assertSame( array(), $this->rows() );
	}

	public function test_bot_not_counted_not_logged() {
		foreach ( array( '/wp-json/crawlward/v1/referral', '/?rest_route=/crawlward/v1/referral' ) as $uri ) {
			foreach ( array( true, false ) as $tracking ) {
				update_option( Options::SETTINGS, array_merge( Options::settings(), array( 'referral_tracking' => $tracking ) ) );
				Request::reset();
				Logger::reset();
				Enforcer::reset();
				$_SERVER['REQUEST_URI'] = $uri;
				Plugin::detect(
					array(
						'HTTP_USER_AGENT' => self::GPTBOT,
						'REMOTE_ADDR'     => '203.0.113.77',
						'REQUEST_URI'     => $uri,
					),
					'fpm-fcgi'
				);
				$this->assertNotNull( Request::classification() );
				$this->assertSame( 204, $this->visit()->get_status() );
				Logger::on_shutdown( 204 );
			}
		}
		$this->assertSame( array(), $this->rows() );
		$this->assertSame( array(), $this->events() );
	}

	public function test_failed_write_is_silent() {
		global $wpdb;
		$wpdb->query( 'DROP TABLE ' . $this->table( 'daily_referral' ) );
		$wpdb->show_errors();
		ob_start();
		$response = $this->visit();
		$this->assertSame( '', ob_get_clean() );
		$this->assertSame( 204, $response->get_status() );
	}

	public function test_no_ip_stored() {
		global $wpdb;
		$this->visit();
		$like = '%' . $wpdb->esc_like( '203.0.113' ) . '%';
		$this->assertSame( '0', $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s OR option_value LIKE %s", $like, $like ) ) );
		$this->assertNotSame( '0', $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '%crawlward\\_rl\\_%'" ) );
	}

	public function test_query_cap() {
		global $wpdb;
		rest_get_server();
		wp_cache_flush();
		wp_load_alloptions();
		$before = $wpdb->num_queries;
		$this->assertSame( 204, $this->visit()->get_status() );
		$this->assertLessThanOrEqual( 12, $wpdb->num_queries - $before );
	}

	public function test_works_for_logged_out_visitors() {
		wp_set_current_user( 0 );
		$this->assertSame( 204, $this->visit()->get_status() );
	}

	public function test_without_registry_data() {
		delete_option( Options::MATCHER );
		$this->assert_error( 400, 'crawlward_unknown_source', $this->visit() );
	}
}
