<?php
/**
 * @package Crawlward
 */

namespace Crawlward\Tests\Unit;

use Crawlward\Detection\Verifier;
use PHPUnit\Framework\TestCase;

class VerifierTest extends TestCase {

	const RANGES = array( '66.249.64.0/19', '2001:4860:4801:10::/64' );

	public function test_codes_match_spec() {
		$this->assertSame( array( 0, 1, 2 ), array( Verifier::UNVERIFIABLE, Verifier::VERIFIED, Verifier::SPOOFED ) );
	}

	public function test_no_ip_or_no_ranges_is_unverifiable() {
		$this->assertSame( Verifier::UNVERIFIABLE, Verifier::verify( null, false, self::RANGES ) );
		$this->assertSame( Verifier::UNVERIFIABLE, Verifier::verify( '66.249.66.1', false, array() ) );
	}

	public function test_in_range_is_verified_even_behind_proxy() {
		$this->assertSame( Verifier::VERIFIED, Verifier::verify( '66.249.66.1', false, self::RANGES ) );
		$this->assertSame( Verifier::VERIFIED, Verifier::verify( '2001:4860:4801:10::9', true, self::RANGES ) );
	}

	public function test_public_ip_outside_ranges_is_spoofed() {
		$this->assertSame( Verifier::SPOOFED, Verifier::verify( '9.9.9.9', false, self::RANGES ) );
	}

	public function test_proxy_ip_outside_ranges_is_unverifiable() {
		$this->assertSame( Verifier::UNVERIFIABLE, Verifier::verify( '10.0.0.5', true, self::RANGES ) );
	}
}
