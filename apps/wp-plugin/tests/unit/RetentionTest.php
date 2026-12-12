<?php
/**
 * Retention setting clamp.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Unit;

use Crawlward\Data\Retention;
use PHPUnit\Framework\TestCase;

class RetentionTest extends TestCase {

	public function test_clamp() {
		$this->assertSame( 7, Retention::days( array( 'retention_days' => 3 ) ) );
		$this->assertSame( 90, Retention::days( array( 'retention_days' => 200 ) ) );
		$this->assertSame( 30, Retention::days( array( 'retention_days' => 'abc' ) ) );
		$this->assertSame( 45, Retention::days( array( 'retention_days' => '45' ) ) );
		$this->assertSame( 30, Retention::days( array() ) );
		$this->assertSame( 30, Retention::days( null ) );
	}
}
