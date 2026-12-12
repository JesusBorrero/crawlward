<?php
/**
 * @package Crawlward
 */

namespace Crawlward\Tests\Unit;

use Crawlward\Detection\Matcher;
use PHPUnit\Framework\TestCase;

class MatcherTest extends TestCase {

	private static function bots() {
		return array(
			array(
				'id'        => 'baiduspider',
				'ua_tokens' => array( 'Baiduspider' ),
			),
			array(
				'id'        => 'spider',
				'ua_tokens' => array( 'Spider' ),
			),
			array(
				'id'        => 'diffbot',
				'ua_tokens' => array( 'Diffbot' ),
			),
			array(
				'id'        => 'diffbot-user',
				'ua_tokens' => array( 'Diffbot-User' ),
			),
			array(
				'id'        => 'gptbot',
				'ua_tokens' => array( 'GPTBot' ),
			),
			array(
				'id'        => 'quoted',
				'ua_tokens' => array( 'a.b/c+' ),
			),
			array(
				'id'        => 'empty',
				'ua_tokens' => array(),
			),
			array( 'id' => 'no-tokens-key' ),
		);
	}

	private static function classify( $ua, array $bots = null ) {
		$compiled = Matcher::compile( null === $bots ? self::bots() : $bots );
		return 1 === preg_match( $compiled['regex'], $ua ) ? Matcher::match_bot( $ua, $compiled['tokens'] ) : null;
	}

	public function test_boundaries() {
		$this->assertSame( 'baiduspider', self::classify( 'Mozilla/5.0 (compatible; Baiduspider/2.0)' ) );
		$this->assertNull( self::classify( 'XSpider/1' ) );
		$this->assertNull( self::classify( 'Spider2' ) );
		$this->assertSame( 'spider', self::classify( 'my-Spider/1' ) );
	}

	public function test_case_insensitive() {
		$this->assertSame( 'gptbot', self::classify( 'gptbot/1.2' ) );
		$this->assertSame( 'gptbot', self::classify( 'GPTBOT' ) );
	}

	public function test_longest_match_wins() {
		$this->assertSame( 'diffbot-user', self::classify( 'Diffbot-User/1.0' ) );
		$this->assertSame( 'diffbot', self::classify( 'Diffbot/1.0' ) );
	}

	public function test_tie_breaks_by_bot_id() {
		$bots     = array(
			array(
				'id'        => 'b',
				'ua_tokens' => array( 'Same' ),
			),
			array(
				'id'        => 'a',
				'ua_tokens' => array( 'same' ),
			),
		);
		$compiled = Matcher::compile( $bots );
		$this->assertSame( array( 'same' => 'a' ), $compiled['tokens'] );
		$this->assertSame( 'a', self::classify( 'x Same y', $bots ) );
	}

	public function test_equal_length_tokens_of_different_bots_break_by_bot_id() {
		$bots = array(
			array(
				'id'        => 'zeta',
				'ua_tokens' => array( 'AlphaBot' ),
			),
			array(
				'id'        => 'eta',
				'ua_tokens' => array( 'OmegaBot' ),
			),
		);
		$this->assertSame( 'eta', self::classify( 'AlphaBot OmegaBot', $bots ) );
	}

	public function test_regex_agrees_with_match_bot() {
		$compiled = Matcher::compile( self::bots() );
		foreach ( array( 'Mozilla/5.0 (compatible; Baiduspider/2.0)', 'XSpider/1', 'Spider2', 'my-Spider/1', 'gptbot/1.2', 'Diffbot-User/1.0', 'Diffbot/1.0', 'Chrome', '' ) as $ua ) {
			$this->assertSame( 1 === preg_match( $compiled['regex'], $ua ), null !== Matcher::match_bot( $ua, $compiled['tokens'] ), $ua );
		}
	}

	public function test_empty_ua_and_empty_tokens() {
		$this->assertNull( self::classify( '' ) );
		$this->assertNotContains( 'empty', Matcher::compile( self::bots() )['tokens'] );
		$this->assertNotContains( 'no-tokens-key', Matcher::compile( self::bots() )['tokens'] );
		$none = Matcher::compile( array() );
		$this->assertSame( 0, preg_match( $none['regex'], 'anything GPTBot' ) );
		$this->assertSame( array(), $none['tokens'] );
	}

	public function test_special_characters_quoted() {
		$this->assertSame( 'quoted', self::classify( 'x a.b/c+ y' ) );
		$this->assertNull( self::classify( 'aXb/c+' ) );
	}

	public function test_non_utf8_and_long_ua() {
		$this->assertSame( 'gptbot', self::classify( "\xff\xfe GPTBot/1.2 " ) );
		$this->assertSame( 'gptbot', self::classify( str_repeat( 'A ', 4096 ) . 'GPTBot/1.2' ) );
	}
}
