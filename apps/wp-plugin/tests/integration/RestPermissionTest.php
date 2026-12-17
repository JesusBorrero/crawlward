<?php
/**
 * Nobody but administrators gets near the admin API.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

use WP_REST_Request;

class RestPermissionTest extends RestCase {

	const SAMPLES = array(
		'id'       => 'gptbot',
		'operator' => 'openai',
		'check'    => 'llms',
		'file'     => 'bots',
	);

	/** Every method and path of ours except the public visitor counter, so a new route cannot be forgotten. */
	private static function routes() {
		$out = array();
		foreach ( rest_get_server()->get_routes( 'crawlward/v1' ) as $route => $handlers ) {
			if ( in_array( $route, array( '/crawlward/v1', '/crawlward/v1/referral' ), true ) ) {
				continue;
			}
			$path = preg_replace_callback(
				'/\(\?P<(\w+)>[^()]*\)/',
				function ( $m ) {
					return self::SAMPLES[ $m[1] ];
				},
				$route
			);
			foreach ( $handlers as $handler ) {
				foreach ( array_keys( $handler['methods'] ) as $method ) {
					$out[] = array( $method, $path );
				}
			}
		}
		return $out;
	}

	public function test_every_route_is_closed() {
		$routes = self::routes();
		$this->assertContains( array( 'GET', '/crawlward/v1/settings' ), $routes );
		$this->assertContains( array( 'POST', '/crawlward/v1/settings' ), $routes );
		$this->assertContains( array( 'GET', '/crawlward/v1/email' ), $routes );
		$this->assertContains( array( 'POST', '/crawlward/v1/email/test' ), $routes );
		$this->assertContains( array( 'GET', '/crawlward/v1/usage-ping' ), $routes );
		foreach ( array(
			401 => 0,
			403 => self::$editor,
		) as $status => $user ) {
			wp_set_current_user( $user );
			foreach ( $routes as list( $method, $path ) ) {
				$response = rest_do_request( new WP_REST_Request( $method, $path ) );
				$this->assertSame( $status, $response->get_status(), "$method $path" );
				$this->assertSame( array( 'code', 'message', 'data' ), array_keys( $response->get_data() ) );
			}
		}
	}

	public function test_cookie_login_needs_a_nonce() {
		$GLOBALS['wp_rest_auth_cookie'] = true;
		rest_cookie_check_errors( null );
		$this->assertSame( 401, $this->get( '/settings' )->get_status() );

		wp_set_current_user( self::$admin );
		$GLOBALS['wp_rest_auth_cookie'] = true;
		$_SERVER['HTTP_X_WP_NONCE']     = 'wrong';
		$error                          = rest_cookie_check_errors( null );
		unset( $_SERVER['HTTP_X_WP_NONCE'] );
		$GLOBALS['wp_rest_auth_cookie'] = null;
		$this->assertSame( 'rest_cookie_invalid_nonce', $error->get_error_code() );
		$this->assertSame( 403, $error->get_error_data()['status'] );
	}
}
