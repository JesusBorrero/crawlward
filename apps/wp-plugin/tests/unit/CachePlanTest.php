<?php
/**
 * What to add to and remove from a cache plugin's user agent list.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Unit;

use Crawlward\Cache\Plan;
use PHPUnit\Framework\TestCase;

class CachePlanTest extends TestCase {

	private static function plan( array $write, array $added, array $declined = array() ) {
		return array(
			'write'    => $write,
			'added'    => $added,
			'declined' => $declined,
		);
	}

	public function test_fresh_apply() {
		$this->assertSame( self::plan( array( 'MyBot', 'A', 'B' ), array( 'A', 'B' ) ), Plan::apply( array( 'MyBot' ), array( 'A', 'B' ), array() ) );
	}

	public function test_existing_token_other_case() {
		$this->assertSame( self::plan( array( 'gptbot' ), array() ), Plan::apply( array( 'gptbot' ), array( 'GPTBot' ), array() ) );
		$this->assertSame( array( 'gptbot' ), Plan::revert( array( 'gptbot' ), array() ) );
	}

	public function test_user_removed_not_readded() {
		$first = Plan::apply( array( 'A' ), array( 'A', 'B' ), array( 'A', 'B' ) );
		$this->assertSame( self::plan( array( 'A' ), array( 'A' ), array( 'B' ) ), $first );
		// Nor on any later run.
		$this->assertSame( $first, Plan::apply( $first['write'], array( 'A', 'B' ), $first['added'], $first['declined'] ) );
	}

	public function test_declined_token_the_user_put_back_is_theirs() {
		$this->assertSame( self::plan( array( 'A', 'B' ), array( 'A' ) ), Plan::apply( array( 'A', 'B' ), array( 'A', 'B' ), array( 'A' ), array( 'B' ) ) );
	}

	public function test_registry_removed_token() {
		$this->assertSame( self::plan( array( 'A' ), array( 'A' ) ), Plan::apply( array( 'A', 'B' ), array( 'A' ), array( 'A', 'B' ) ) );
		$this->assertSame( self::plan( array( 'A', 'Mine' ), array( 'A' ) ), Plan::apply( array( 'A', 'Mine' ), array( 'A' ), array( 'A' ), array( 'Gone' ) ) );
	}

	public function test_new_registry_token_added() {
		$this->assertSame( self::plan( array( 'A', 'C' ), array( 'A', 'C' ) ), Plan::apply( array( 'A' ), array( 'A', 'C' ), array( 'A' ) ) );
	}

	public function test_revert_keeps_user_tokens() {
		$this->assertSame( array( 'Mine', 'Later' ), Plan::revert( array( 'Mine', 'A', 'Later', 'B' ), array( 'A', 'B', 'C' ) ) );
	}

	public function test_revert_empty_record_noop() {
		$this->assertSame( array( 'A' ), Plan::revert( array( 'A' ), array() ) );
	}

	public function test_idempotent() {
		$first = Plan::apply( array( 'Mine' ), array( 'A', 'B' ), array() );
		$this->assertSame( $first, Plan::apply( $first['write'], array( 'A', 'B' ), $first['added'], $first['declined'] ) );
	}

	public function test_numeric_looking_tokens_stay_strings() {
		$this->assertSame( self::plan( array( '360', '123' ), array( '123' ) ), Plan::apply( array( '360' ), array( '123' ), array() ) );
	}
}
