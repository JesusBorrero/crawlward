<?php
/**
 * @package Crawlward
 */

namespace Crawlward\Tests\Unit;

use Crawlward\Net\Cidr;
use PHPUnit\Framework\TestCase;

class CidrTest extends TestCase {

	public function test_normalize_masks_host_bits() {
		$this->assertSame( '192.178.4.128/27', Cidr::normalize( '192.178.4.130/27' ) );
		$this->assertSame( '2001:4860:4801:10::/64', Cidr::normalize( '2001:4860:4801:10::5/64' ) );
		$this->assertSame( '2001:db8::/32', Cidr::normalize( '2001:DB8::1/32' ) );
		$this->assertSame( '8.8.8.8/32', Cidr::normalize( ' 8.8.8.8 ' ) );
		$this->assertSame( '2001:db8::1/128', Cidr::normalize( '2001:db8::1' ) );
		$this->assertSame( '0.0.0.0/0', Cidr::normalize( '1.2.3.4/0' ) );
	}

	/**
	 * @dataProvider garbage_cidrs
	 */
	public function test_normalize_rejects_garbage( $cidr ) {
		$this->assertNull( Cidr::normalize( $cidr ) );
	}

	public function garbage_cidrs() {
		return array(
			array( '' ),
			array( 'x' ),
			array( '1.2.3.4/33' ),
			array( '::/129' ),
			array( '1.2.3.4/-1' ),
			array( '1.2.3/24' ),
			array( '1.2.3.4/2a' ),
			array( '1.2.3.4/' ),
			array( '/24' ),
			array( '1.2.3.4/24/1' ),
		);
	}

	public function test_contains_ipv4() {
		$this->assertTrue( Cidr::contains( '192.178.4.140', '192.178.4.128/27' ) );
		$this->assertFalse( Cidr::contains( '192.178.4.161', '192.178.4.128/27' ) );
		$this->assertTrue( Cidr::contains( '10.9.9.9', '10.1.2.3/8' ) );
	}

	public function test_edges() {
		$this->assertTrue( Cidr::contains( '1.2.3.4', '0.0.0.0/0' ) );
		$this->assertTrue( Cidr::contains( '2001:db8::1', '::/0' ) );
		$this->assertTrue( Cidr::contains( '8.8.8.8', '8.8.8.8/32' ) );
		$this->assertFalse( Cidr::contains( '8.8.8.9', '8.8.8.8/32' ) );
		$this->assertTrue( Cidr::contains( '2001:db8::1', '2001:db8::1/128' ) );
		$this->assertFalse( Cidr::contains( '2001:db8::2', '2001:db8::1/128' ) );
	}

	public function test_contains_ipv6() {
		$this->assertTrue( Cidr::contains( '2001:4860:4801:10::abcd', '2001:4860:4801:10::/64' ) );
		$this->assertFalse( Cidr::contains( '2001:4860:4801:11::1', '2001:4860:4801:10::/64' ) );
		$this->assertTrue( Cidr::contains( '2400:cb00:1::1', '2400:cb00::/32' ) );
	}

	public function test_mapped_ipv4() {
		$this->assertTrue( Cidr::contains( '::ffff:192.178.4.140', '192.178.4.128/27' ) );
		$this->assertFalse( Cidr::contains( '::ffff:192.178.4.161', '192.178.4.128/27' ) );
	}

	public function test_family_mismatch_and_garbage_are_false() {
		$this->assertFalse( Cidr::contains( '1.2.3.4', '::/0' ) );
		$this->assertFalse( Cidr::contains( '2001:db8::1', '0.0.0.0/0' ) );
		$this->assertFalse( Cidr::contains( 'garbage', '0.0.0.0/0' ) );
		$this->assertFalse( Cidr::contains( '', '0.0.0.0/0' ) );
		$this->assertFalse( Cidr::contains( '1.2.3.4', 'nope' ) );
		$this->assertFalse( Cidr::contains( '1.2.3.4', '1.2.3.4/40' ) );
	}

	public function test_is_network() {
		foreach ( array( '10.0.0.0/8', '10.0.0.1/32', '0.0.0.0/0', '2001:db8::/32', '2001:DB8::/32', '::1/128' ) as $ok ) {
			$this->assertTrue( Cidr::is_network( $ok ), $ok );
		}
		foreach ( array( '10.0.0.1/8', '20.15.240.65/28', '2001:db8::1/32', '1.2.3.4/0', 'x', null ) as $bad ) {
			$this->assertFalse( Cidr::is_network( $bad ), (string) json_encode( $bad ) );
		}
	}
}
