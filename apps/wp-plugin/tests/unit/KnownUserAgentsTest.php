<?php
/**
 * Shared User-Agent fixture: the same file is checked by packages/registry (Vitest), so PHP and TS can't drift.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Unit;

use Crawlward\Detection\Matcher;
use PHPUnit\Framework\TestCase;

class KnownUserAgentsTest extends TestCase {

	private static $compiled;

	/**
	 * @dataProvider known_user_agents
	 */
	public function test_every_known_ua_classifies_as_expected( $bot, $ua ) {
		if ( null === self::$compiled ) {
			self::$compiled = Matcher::compile( CompilerTest::snapshot()['bots'] );
		}
		$actual = 1 === preg_match( self::$compiled['regex'], $ua ) ? Matcher::match_bot( $ua, self::$compiled['tokens'] ) : null;
		$this->assertSame( $bot, $actual, $ua );
	}

	public function known_user_agents() {
		$rows = json_decode( file_get_contents( dirname( __DIR__, 4 ) . '/packages/registry/data/known-user-agents.json' ), true );
		$out  = array();
		foreach ( $rows as $i => $row ) {
			$out[ $i . ' ' . ( null === $row['bot'] ? 'none' : $row['bot'] ) ] = array( $row['bot'], $row['ua'] );
		}
		return $out;
	}
}
