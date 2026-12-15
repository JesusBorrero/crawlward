<?php
/**
 * Which user agents are kept out of page caches.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Unit;

use Crawlward\Cache\Tokens;
use Crawlward\Registry\Compiler;
use PHPUnit\Framework\TestCase;

class CacheTokensTest extends TestCase {

	private static function index( array $bots ) {
		return array( 'bots' => $bots );
	}

	private static function bot( array $tokens, $category = 'training' ) {
		return array(
			'category'  => $category,
			'ua_tokens' => $tokens,
		);
	}

	private static function snapshot_tokens() {
		return Tokens::from_index( Compiler::compile( CompilerTest::snapshot(), '9.9.9' )['index'] );
	}

	public function test_excludes_seo_search() {
		$tokens = self::snapshot_tokens();
		$this->assertContains( 'GPTBot', $tokens );
		$this->assertContains( 'iaskspider/2.0', $tokens );
		foreach ( array( 'Googlebot', 'Bingbot', 'Applebot', 'DuckDuckBot' ) as $search ) {
			$this->assertNotContains( $search, $tokens );
		}
	}

	public function test_keeps_every_other_snapshot_token() {
		$expected = array();
		foreach ( CompilerTest::snapshot()['bots'] as $bot ) {
			if ( 'seo_search' !== $bot['category'] ) {
				foreach ( $bot['ua_tokens'] as $token ) {
					$expected[ strtolower( $token ) ] = true;
				}
			}
		}
		$this->assertCount( count( $expected ), self::snapshot_tokens() );
	}

	public function test_includes_selftest() {
		$this->assertContains( 'Crawlward-SelfTest', self::snapshot_tokens() );
	}

	public function test_dedupe_case_insensitive_and_sorted() {
		$index = self::index(
			array(
				'b' => self::bot( array( 'Zed', 'Foo' ) ),
				'a' => self::bot( array( 'foo', 'alpha', 'Beta' ) ),
			)
		);
		$this->assertSame( array( 'alpha', 'Beta', 'Foo', 'Zed' ), Tokens::from_index( $index ) );
	}

	public function test_garbage_index() {
		$this->assertSame( array(), Tokens::from_index( array() ) );
		$this->assertSame( array(), Tokens::from_index( array( 'bots' => 'x' ) ) );
		$index = self::index(
			array(
				'a' => 'x',
				'b' => array( 'category' => 'training' ),
				'c' => array( 'ua_tokens' => array( 'NoCategory' ) ),
				'd' => self::bot( array( 7, null, '', 'Good' ) ),
			)
		);
		$this->assertSame( array( 'Good' ), Tokens::from_index( $index ) );
	}

	/** Tokens end up in .htaccess rules and PHP config files. */
	public function test_unsafe_characters_dropped() {
		$bad   = array( "a'b", 'a"b', 'a$b', 'a)b', 'a|b', 'a\\b', "a\nb", "ab\n", 'a<b', 'a*b', ' ab', 'é', 'ab' );
		$index = self::index( array( 'x' => self::bot( array_merge( $bad, array( 'Bot 1.0/x_y-z' ) ) ) ) );
		$this->assertSame( array( 'Bot 1.0/x_y-z' ), Tokens::from_index( $index ) );
	}

	/** Caches match plain substrings, so a token inside a browser or search engine user agent would uncache everyone. */
	public function test_token_inside_browser_or_search_ua_dropped() {
		$index = self::index( array( 'x' => self::bot( array( 'ozilla', 'googleb', 'RealBot' ) ) ) );
		$this->assertSame( array( 'RealBot' ), Tokens::from_index( $index ) );
	}
}
