<?php
/**
 * Strict outside connections.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Unit;

use Crawlward\Net\Outbound;
use PHPUnit\Framework\TestCase;

class OutboundTest extends TestCase {

	public function test_https_url() {
		$this->assertTrue( Outbound::https_url( 'https://a/b' ) );
		$this->assertTrue( Outbound::https_url( 'HTTPS://Registry.Example/registry.json' ) );
		foreach ( array( 'http://a/b', 'https:/x', 'ftp://a', '', '//a/b', 'https://', 'https:// a/b', 'javascript:alert(1)' ) as $url ) {
			$this->assertFalse( Outbound::https_url( $url ), $url );
		}
		$this->assertFalse( Outbound::https_url( null ) );
	}

	public function test_sibling() {
		$this->assertSame( 'https://h/r.json.sig', Outbound::sibling( 'https://h/r.json', '.sig' ) );
		$this->assertSame( 'https://h/r.json.sig?q=x', Outbound::sibling( 'https://h/r.json?q=x', '.sig' ) );
		$this->assertSame( 'https://h/r.json.sha256?q=x#f', Outbound::sibling( 'https://h/r.json?q=x#f', '.sha256' ) );
		$this->assertSame( 'https://h/r.json.sig#f', Outbound::sibling( 'https://h/r.json#f', '.sig' ) );
	}

	public function test_redirect_error() {
		$this->assertSame( 'Redirect refused: HTTP 301', Outbound::redirect_error( 301 ) );
		$this->assertSame( 'Redirect refused: HTTP 399', Outbound::redirect_error( 399 ) );
		$this->assertNull( Outbound::redirect_error( 200 ) );
		$this->assertNull( Outbound::redirect_error( 404 ) );
	}

	public function test_args() {
		$this->assertSame( 0, Outbound::ARGS['redirection'] );
		$this->assertTrue( Outbound::ARGS['sslverify'] );
		$this->assertSame( array(), Outbound::ARGS['cookies'] );
	}
}
