<?php
/**
 * @package Crawlward
 */

namespace Crawlward\Tests\Unit;

use Crawlward\Llms\Noindex;
use PHPUnit\Framework\TestCase;

class LlmsNoindexTest extends TestCase {

	public function test_meta_keys() {
		$this->assertSame( array( '_yoast_wpseo_meta-robots-noindex', 'rank_math_robots' ), Noindex::META_KEYS );
	}

	public function test_yoast() {
		foreach ( array( true, false ) as $active ) {
			foreach ( array( true, false ) as $type ) {
				$this->assertTrue( Noindex::yoast( '1', $active, $type ) );
				$this->assertFalse( Noindex::yoast( '2', $active, $type ) );
				$this->assertSame( $active && $type, Noindex::yoast( '', $active, $type ) );
				$this->assertSame( $active && $type, Noindex::yoast( false, $active, $type ) );
			}
		}
	}

	public function test_rank_math() {
		foreach ( array( true, false ) as $active ) {
			foreach ( array( true, false ) as $type ) {
				$this->assertTrue( Noindex::rank_math( array( 'noindex', 'nofollow' ), $active, $type ) );
				$this->assertFalse( Noindex::rank_math( array( 'index' ), $active, $type ) );
				$this->assertSame( $active && $type, Noindex::rank_math( '', $active, $type ) );
				$this->assertSame( $active && $type, Noindex::rank_math( array(), $active, $type ) );
			}
		}
	}
}
