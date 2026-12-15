<?php
/**
 * The file WP Super Cache loads before WordPress starts.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class CacheWpscAddonTest extends TestCase {

	private static function bypassed( $tokens, $agent ) {
		unset( $_SERVER['HTTP_USER_AGENT'] );
		if ( null !== $agent ) {
			$_SERVER['HTTP_USER_AGENT'] = $agent;
		}
		$GLOBALS['crawlward_uncached_user_agents'] = $tokens;
		include dirname( __DIR__, 2 ) . '/includes/Cache/wpsc-addon.php';
		self::assertSame( defined( 'WPSC_SERVE_DISABLED' ), defined( 'DONOTCACHEPAGE' ) );
		return defined( 'WPSC_SERVE_DISABLED' );
	}

	public function test_listed_bot_is_neither_served_nor_cached() {
		$this->assertTrue( self::bypassed( array( 'ClaudeBot', 'GPTBot' ), 'Mozilla/5.0 (compatible; gptbot/1.1)' ) );
	}

	public function test_others_are_untouched() {
		$this->assertFalse( self::bypassed( array( 'GPTBot', '', 3 ), 'Mozilla/5.0 Chrome/140 (3)' ) );
		$this->assertFalse( self::bypassed( array( 'GPTBot' ), null ) );
		$this->assertFalse( self::bypassed( null, 'GPTBot' ) );
	}
}
