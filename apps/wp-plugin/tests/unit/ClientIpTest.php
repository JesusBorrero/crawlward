<?php
/**
 * @package Crawlward
 */

namespace Crawlward\Tests\Unit;

use Crawlward\Net\ClientIp;
use PHPUnit\Framework\TestCase;

class ClientIpTest extends TestCase {

	const CF = array( '173.245.48.0/20', '2400:cb00::/32' );

	private static function expect( $ip, $source, $behind_proxy ) {
		return array(
			'ip'           => $ip,
			'source'       => $source,
			'behind_proxy' => $behind_proxy,
		);
	}

	public function test_remote_addr_default() {
		$this->assertSame(
			self::expect( '66.249.66.1', ClientIp::SOURCE_REMOTE_ADDR, false ),
			ClientIp::resolve( array( 'REMOTE_ADDR' => '66.249.66.1' ), self::CF, null )
		);
	}

	public function test_cf_header_ignored_when_remote_not_edge() {
		$server = array(
			'REMOTE_ADDR'           => '66.249.66.1',
			'HTTP_CF_CONNECTING_IP' => '9.9.9.9',
		);
		$this->assertSame( self::expect( '66.249.66.1', 'remote_addr', false ), ClientIp::resolve( $server, self::CF, null ) );
	}

	public function test_cf_edge_with_header() {
		$server = array(
			'REMOTE_ADDR'           => '173.245.48.5',
			'HTTP_CF_CONNECTING_IP' => '66.249.66.1',
		);
		$this->assertSame( self::expect( '66.249.66.1', ClientIp::SOURCE_CLOUDFLARE, false ), ClientIp::resolve( $server, self::CF, null ) );
	}

	/**
	 * @dataProvider bad_cf_headers
	 */
	public function test_cf_edge_with_garbage_or_missing_header( $server ) {
		$this->assertSame( self::expect( '173.245.48.5', 'remote_addr', true ), ClientIp::resolve( $server, self::CF, null ) );
	}

	public function bad_cf_headers() {
		return array(
			'missing' => array( array( 'REMOTE_ADDR' => '173.245.48.5' ) ),
			'garbage' => array(
				array(
					'REMOTE_ADDR'           => '173.245.48.5',
					'HTTP_CF_CONNECTING_IP' => 'abc',
				),
			),
			'empty'   => array(
				array(
					'REMOTE_ADDR'           => '173.245.48.5',
					'HTTP_CF_CONNECTING_IP' => '',
				),
			),
		);
	}

	public function test_xff_last_valid_entry() {
		$server = array(
			'REMOTE_ADDR'          => '10.0.0.2',
			'HTTP_X_FORWARDED_FOR' => '1.1.1.1, nonsense , 66.249.66.1 ',
		);
		$this->assertSame( self::expect( '66.249.66.1', ClientIp::SOURCE_HEADER, false ), ClientIp::resolve( $server, self::CF, 'X-Forwarded-For' ) );
	}

	public function test_xff_uses_only_the_last_entry() {
		$server = array(
			'REMOTE_ADDR'          => '10.0.0.2',
			'HTTP_X_FORWARDED_FOR' => '66.249.66.1, unknown',
		);
		$this->assertSame( self::expect( '10.0.0.2', 'remote_addr', true ), ClientIp::resolve( $server, self::CF, 'X-Forwarded-For' ) );
		$server['HTTP_X_FORWARDED_FOR'] = '66.249.66.1, 203.0.113.9:51234:9';
		$this->assertSame( self::expect( '10.0.0.2', 'remote_addr', true ), ClientIp::resolve( $server, self::CF, 'X-Forwarded-For' ) );
		$server['HTTP_X_FORWARDED_FOR'] = '1.1.1.1, 66.249.66.1, ';
		$this->assertSame( self::expect( '66.249.66.1', 'header', false ), ClientIp::resolve( $server, self::CF, 'X-Forwarded-For' ) );
	}

	public function test_xff_strips_ports() {
		$server = array(
			'REMOTE_ADDR'          => '10.0.0.2',
			'HTTP_X_FORWARDED_FOR' => '66.249.66.1, 52.230.152.10:51234',
		);
		$this->assertSame( self::expect( '52.230.152.10', 'header', false ), ClientIp::resolve( $server, self::CF, 'X-Forwarded-For' ) );
		$server['HTTP_X_FORWARDED_FOR'] = '66.249.66.1, [2001:4860:4801:10::9]:443';
		$this->assertSame( self::expect( '2001:4860:4801:10::9', 'header', false ), ClientIp::resolve( $server, self::CF, 'X-Forwarded-For' ) );
		$server['HTTP_X_FORWARDED_FOR'] = '[2001:4860:4801:10::9]';
		$this->assertSame( self::expect( '2001:4860:4801:10::9', 'header', false ), ClientIp::resolve( $server, self::CF, 'X-Forwarded-For' ) );
	}

	public function test_x_real_ip() {
		$server = array(
			'REMOTE_ADDR'    => '10.0.0.2',
			'HTTP_X_REAL_IP' => '66.249.66.1',
		);
		$this->assertSame( self::expect( '66.249.66.1', 'header', false ), ClientIp::resolve( $server, self::CF, 'x-real-ip' ) );
	}

	public function test_unset_or_unknown_header_ignored() {
		$server = array(
			'REMOTE_ADDR'          => '66.249.66.9',
			'HTTP_X_FORWARDED_FOR' => '66.249.66.1',
			'HTTP_X_CLIENT_IP'     => '66.249.66.1',
		);
		$this->assertSame( self::expect( '66.249.66.9', 'remote_addr', false ), ClientIp::resolve( $server, self::CF, null ) );
		$this->assertSame( self::expect( '66.249.66.9', 'remote_addr', false ), ClientIp::resolve( $server, self::CF, 'X-Client-IP' ) );
	}

	public function test_cloudflare_behind_load_balancer() {
		$server = array(
			'REMOTE_ADDR'           => '10.0.0.2',
			'HTTP_X_FORWARDED_FOR'  => '66.249.66.1, 173.245.48.9',
			'HTTP_CF_CONNECTING_IP' => '52.230.152.10',
		);
		$this->assertSame( self::expect( '52.230.152.10', 'cloudflare', false ), ClientIp::resolve( $server, self::CF, 'X-Forwarded-For' ) );
	}

	public function test_private_is_behind_proxy() {
		$this->assertTrue( ClientIp::resolve( array( 'REMOTE_ADDR' => '10.0.0.2' ), self::CF, null )['behind_proxy'] );
		$this->assertTrue( ClientIp::resolve( array( 'REMOTE_ADDR' => 'fd00::1' ), self::CF, null )['behind_proxy'] );
		$this->assertTrue( ClientIp::resolve( array( 'REMOTE_ADDR' => '127.0.0.1' ), self::CF, null )['behind_proxy'] );
	}

	public function test_cgnat_is_behind_proxy() {
		$this->assertTrue( ClientIp::resolve( array( 'REMOTE_ADDR' => '100.64.0.1' ), self::CF, null )['behind_proxy'] );
		$this->assertTrue( ClientIp::resolve( array( 'REMOTE_ADDR' => '100.127.255.254' ), self::CF, null )['behind_proxy'] );
		$this->assertFalse( ClientIp::resolve( array( 'REMOTE_ADDR' => '100.128.0.1' ), self::CF, null )['behind_proxy'] );
	}

	public function test_mapped_ipv4_is_normalised() {
		$this->assertSame(
			self::expect( '66.249.66.1', 'remote_addr', false ),
			ClientIp::resolve( array( 'REMOTE_ADDR' => '::ffff:66.249.66.1' ), self::CF, null )
		);
	}

	public function test_no_valid_ip() {
		$this->assertSame( self::expect( null, 'remote_addr', false ), ClientIp::resolve( array(), self::CF, null ) );
		$this->assertSame( self::expect( null, 'remote_addr', false ), ClientIp::resolve( array( 'REMOTE_ADDR' => array( '1.2.3.4' ) ), self::CF, null ) );
	}
}
