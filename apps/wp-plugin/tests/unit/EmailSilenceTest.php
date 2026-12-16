<?php
/**
 * @package Crawlward
 */

namespace Crawlward\Tests\Unit;

use Crawlward\Email\Silence;
use PHPUnit\Framework\TestCase;

class EmailSilenceTest extends TestCase {

	public function test_weeks() {
		$silence = null;
		foreach ( array(
			array( array( 'a' ), true, array( 'a' ) ),
			array( array( 'a' ), false, array() ),
			array( array( 'a', 'b' ), true, array( 'b' ) ),
			array( array( 'b' ), false, array() ),
			array( array( 'a' ), false, array() ),
		) as $week => list( $problems, $send, $list ) ) {
			$decision = Silence::decide( $silence, $problems );
			$this->assertSame( $send, $decision['send'], "week $week" );
			$this->assertSame( $list, $decision['list'], "week $week" );
			$silence = $decision['silence'];
		}
		$this->assertSame( array( 'a', 'b' ), $silence );
	}

	public function test_no_problem() {
		$first = Silence::decide( null, array() );
		$this->assertTrue( $first['send'] );
		$this->assertSame( array(), $first['list'] );
		$this->assertFalse( Silence::decide( $first['silence'], array() )['send'] );
	}
}
