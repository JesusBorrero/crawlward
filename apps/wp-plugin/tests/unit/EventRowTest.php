<?php
/**
 * Event row building: path rules, IP truncation, field mapping.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Unit;

use Crawlward\Detection\Classification;
use Crawlward\Logging\EventRow;
use PHPUnit\Framework\TestCase;

class EventRowTest extends TestCase {

	public function test_query_and_fragment_stripped() {
		$this->assertSame( '/a/b', EventRow::path( '/a/b?x=1#f' ) );
		$this->assertSame( '/a', EventRow::path( '/a#f' ) );
		$this->assertSame( '/', EventRow::path( '' ) );
		$this->assertSame( '/', EventRow::path( null ) );
	}

	public function test_content_params_kept_in_fixed_order() {
		$this->assertSame( '/?p=5&cat=2', EventRow::path( '/?utm_source=x&cat=2&s=term&p=5' ) );
		$this->assertSame( EventRow::path( '/?cat=2&p=5' ), EventRow::path( '/?p=5&cat=2' ) );
		$this->assertSame( '/', EventRow::path( '/?s=term' ) );
		$this->assertSame( '/', EventRow::path( '/?p=' ) );
		$this->assertSame( '/', EventRow::path( '/?p=' . str_repeat( '1', 65 ) ) );
		$this->assertSame( '/?p=' . str_repeat( '1', 64 ), EventRow::path( '/?p=' . str_repeat( '1', 64 ) ) );
		$this->assertSame( '/?name=caf%C3%A9', EventRow::path( '/?name=caf%C3%A9' ) );
		$this->assertSame( '/', EventRow::path( '/?p[]=1' ) );
	}

	public function test_absolute_uri_reduced_to_path() {
		$this->assertSame( '/a', EventRow::path( 'http://example.com/a?b=1' ) );
		$this->assertSame( '/', EventRow::path( 'https://example.com' ) );
		$this->assertSame( '//evil/x', EventRow::path( '//evil/x' ) );
	}

	public function test_non_ascii_bytes_percent_encoded() {
		$this->assertSame( '/caf%C3%A9', EventRow::path( '/café' ) );
		$this->assertSame( '/a%FF%FEb', EventRow::path( "/a\xff\xfeb" ) );
		$this->assertSame( '/caf%C3%A9', EventRow::path( '/caf%C3%A9' ) );
	}

	public function test_escapes_have_one_spelling() {
		// WordPress links to /%d0%bf/, browsers turn a typed /п/ into /%D0%BF/: the same page.
		foreach ( array( '/%d0%bf/', '/%D0%BF/', '/%d0%Bf/', '/п/' ) as $uri ) {
			$this->assertSame( '/%D0%BF/', EventRow::path( $uri ), $uri );
		}
		$this->assertSame( '/a%zz%2', EventRow::path( '/a%zz%2' ) );
		$this->assertSame( '/Abc%2Fd', EventRow::path( '/Abc%2fd' ) );
	}

	public function test_path_capped_at_512_bytes_without_splitting_an_escape() {
		foreach ( array( 0, 1, 2 ) as $shift ) {
			$path = EventRow::path( '/' . str_repeat( 'x', $shift ) . str_repeat( 'é', 600 ) );
			$this->assertLessThanOrEqual( 512, strlen( $path ) );
			$this->assertGreaterThanOrEqual( 510, strlen( $path ) );
			$this->assertSame( 0, preg_match( '/[^\x20-\x7e]/', $path ), 'ASCII only' );
			$this->assertSame( 0, preg_match( '/%.?$/', $path ), 'no cut escape' );
		}
		$this->assertSame( 512, strlen( EventRow::path( '/' . str_repeat( 'a', 600 ) ) ) );
	}

	public function test_truncate_ip_unmaps_ipv4_mapped_addresses() {
		$this->assertSame( EventRow::truncate_ip( '192.0.2.77' ), EventRow::truncate_ip( '::ffff:192.0.2.77' ) );
		$this->assertSame( inet_pton( '192.0.2.0' ), EventRow::truncate_ip( '::FFFF:192.0.2.77' ) );
	}

	public function test_truncate_ip() {
		$this->assertSame( inet_pton( '203.0.113.0' ), EventRow::truncate_ip( '203.0.113.77' ) );
		$this->assertSame( inet_pton( '2001:db8:abcd::' ), EventRow::truncate_ip( '2001:db8:abcd:1234::1' ) );
		$this->assertNull( EventRow::truncate_ip( null ) );
		$this->assertNull( EventRow::truncate_ip( 'garbage' ) );
	}

	public function test_build_row() {
		$c   = new Classification( 'gptbot', 'openai', 'training', 1, '203.0.113.77', 'remote_addr', true );
		$row = EventRow::build( $c, 1, array( 'REQUEST_URI' => '/p?x=1' ), 403, 1765540800 );
		$this->assertSame(
			array(
				'ts'           => '2025-12-12 12:00:00',
				'bot_id'       => 'gptbot',
				'operator_id'  => 'openai',
				'category'     => 'training',
				'verification' => 1,
				'action'       => 1,
				'path'         => '/p',
				'status'       => 403,
				'ip_trunc'     => inet_pton( '203.0.113.0' ),
				'behind_proxy' => 1,
			),
			$row
		);
		$c2   = new Classification( 'gptbot', 'openai', 'training', 0, null, 'remote_addr', false );
		$row2 = EventRow::build( $c2, 0, array(), false, 1765540800 );
		$this->assertSame( 0, $row2['status'] );
		$this->assertNull( $row2['ip_trunc'] );
		$this->assertSame( '/', $row2['path'] );
		$this->assertSame( 0, $row2['behind_proxy'] );
	}
}
