<?php
/**
 * @package Crawlward
 */

namespace Crawlward\Tests\Unit;

use Crawlward\Policy\BlockPage;
use PHPUnit\Framework\TestCase;

class BlockPageTest extends TestCase {

	private static function body( $reason, $category, $bot = 'GPTBot' ) {
		return BlockPage::body( $reason, $category, $bot, 'Example Blog', 'https://example.com/' );
	}

	private static function expected( $sentence ) {
		return "403 Forbidden\n\nBlocked by Crawlward on Example Blog: " . $sentence . "\nQuestions: https://example.com/\n";
	}

	public function test_category_bodies() {
		$sentences = array(
			'training'   => 'this site does not allow AI training crawlers.',
			'ai_search'  => 'this site does not allow AI search crawlers.',
			'user_fetch' => 'this site does not allow AI agents fetching pages for users.',
			'seo_search' => 'this site does not allow search engine crawlers.',
			'ai_other'   => 'this site does not allow this kind of AI crawler.',
			'scraper'    => 'this site does not allow scrapers.',
		);
		foreach ( $sentences as $category => $sentence ) {
			$this->assertSame( self::expected( $sentence ), self::body( 'category', $category ), $category );
		}
		$this->assertSame( self::expected( 'this site does not allow this kind of AI crawler.' ), self::body( 'category', 'new_kind' ) );
	}

	public function test_override_and_spoofed_bodies() {
		$this->assertSame( self::expected( 'this site does not allow GPTBot.' ), self::body( 'override', 'training' ) );
		$this->assertSame( self::expected( 'your IP address does not match the crawler you claim to be.' ), self::body( 'spoofed', 'seo_search' ) );
	}

	public function test_site_name() {
		$this->assertSame( 'Tom & Jerry', BlockPage::site_name( 'Tom &amp; Jerry', 'https://example.com/' ) );
		$this->assertSame( 'example.com', BlockPage::site_name( '', 'https://example.com/blog/' ) );
		$this->assertSame( 'example.com', BlockPage::site_name( '   ', 'https://example.com/' ) );
	}
}
