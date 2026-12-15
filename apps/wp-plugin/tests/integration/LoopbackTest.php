<?php
/**
 * Requests from the site to itself.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

use Crawlward\Net\Loopback;
use WP_UnitTestCase;

class LoopbackTest extends WP_UnitTestCase {

	public function test_arguments_and_headers() {
		$seen = null;
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) use ( &$seen ) {
				$seen = array( $url, $args );
				return array( 'response' => array( 'code' => 204 ) );
			},
			10,
			3
		);
		$response = Loopback::get( home_url( '/x' ), array( 'X-Test' => 'a' ), 'Agent/1' );
		$this->assertSame( 204, wp_remote_retrieve_response_code( $response ) );
		$this->assertSame( home_url( '/x' ), $seen[0] );
		$this->assertSame( 5, $seen[1]['timeout'] );
		$this->assertSame( 0, $seen[1]['redirection'] );
		$this->assertFalse( $seen[1]['sslverify'] );
		$this->assertSame( array( 'X-Test' => 'a' ), $seen[1]['headers'] );
		$this->assertSame( 'Agent/1', $seen[1]['user-agent'] );
		Loopback::get( home_url( '/x' ) );
		$this->assertStringStartsWith( 'WordPress/', $seen[1]['user-agent'] );
		Loopback::post( home_url( '/y' ), array( 'a' => 'b' ) );
		$this->assertSame( home_url( '/y' ), $seen[0] );
		$this->assertSame( 'POST', $seen[1]['method'] );
		$this->assertSame( array( 'a' => 'b' ), $seen[1]['body'] );
		$this->assertSame( 5, $seen[1]['timeout'] );
		$this->assertSame( 0, $seen[1]['redirection'] );
		$this->assertFalse( $seen[1]['sslverify'] );
	}
}
