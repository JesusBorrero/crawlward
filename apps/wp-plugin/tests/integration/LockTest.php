<?php
/**
 * Run locks: add_option claim, stale takeover by compare-and-set.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

use Crawlward\Lock;
use WP_UnitTestCase;

class LockTest extends WP_UnitTestCase {

	const NAME = 'crawlward_test_lock';

	public function tear_down() {
		delete_option( self::NAME );
		parent::tear_down();
	}

	public function test_free_lock_is_taken() {
		$this->assertTrue( Lock::take( self::NAME, 1000, 600 ) );
		$this->assertFalse( Lock::take( self::NAME, 1001, 600 ) );
	}

	public function test_stale_lock_is_taken_over() {
		add_option( self::NAME, 100, '', false );
		$this->assertFalse( Lock::take( self::NAME, 700, 600 ) );
		$this->assertTrue( Lock::take( self::NAME, 701, 600 ) );
		$this->assertSame( '701', (string) get_option( self::NAME ) );
	}

	public function test_two_takeovers_of_the_same_stale_lock_have_one_winner() {
		add_option( self::NAME, 100, '', false );
		$this->assertTrue( Lock::take_over( self::NAME, '100', 900 ) );
		$this->assertFalse( Lock::take_over( self::NAME, '100', 901 ), 'the second run saw the old value too' );
		$this->assertSame( '900', (string) get_option( self::NAME ) );
	}

	public function test_garbage_value_is_taken_over() {
		add_option( self::NAME, 'garbage', '', false );
		$this->assertTrue( Lock::take( self::NAME, 1000, 600 ) );
	}
}
