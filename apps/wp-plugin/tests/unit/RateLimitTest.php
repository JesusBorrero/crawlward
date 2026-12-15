<?php
/**
 * @package Crawlward
 */

namespace Crawlward\Tests\Unit;

use Crawlward\Referrals\RateLimit;
use PHPUnit\Framework\TestCase;

class RateLimitTest extends TestCase {

	public function test_bucket_is_stable_within_a_minute() {
		$this->assertSame( RateLimit::bucket( '203.0.113.7', 100, 'salt' ), RateLimit::bucket( '203.0.113.7', 100, 'salt' ) );
	}

	public function test_bucket_changes_with_minute_and_salt() {
		$minute = 0;
		$salt   = 0;
		for ( $i = 1; $i <= 100; $i++ ) {
			$bucket = RateLimit::bucket( "203.0.113.{$i}", 100, 'salt' );
			$this->assertGreaterThanOrEqual( 0, $bucket );
			$this->assertLessThan( 4096, $bucket );
			$minute += RateLimit::bucket( "203.0.113.{$i}", 101, 'salt' ) !== $bucket ? 1 : 0;
			$salt   += RateLimit::bucket( "203.0.113.{$i}", 100, 'other' ) !== $bucket ? 1 : 0;
		}
		$this->assertGreaterThanOrEqual( 90, $minute );
		$this->assertGreaterThanOrEqual( 90, $salt );
	}

	public function test_addresses_spread_over_buckets() {
		$seen = array();
		for ( $i = 0; $i < 200; $i++ ) {
			$seen[ RateLimit::bucket( "198.51.100.{$i}", 100, 'salt' ) ] = true;
		}
		$this->assertGreaterThan( 150, count( $seen ) );
	}

	public function test_ipv6_grouped_by_64() {
		$a = RateLimit::bucket( '2001:db8:1:2::1', 100, 'salt' );
		$this->assertSame( $a, RateLimit::bucket( '2001:db8:1:2:ffff::9', 100, 'salt' ) );
		$this->assertNotSame( $a, RateLimit::bucket( '2001:db8:1:3::1', 100, 'salt' ) );
	}
}
