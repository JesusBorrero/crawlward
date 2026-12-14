<?php
/**
 * @package Crawlward
 */

namespace Crawlward\Tests\Unit;

use Crawlward\Registry\Guard;
use PHPUnit\Framework\TestCase;

class RegistryGuardTest extends TestCase {

	private static function probes() {
		return json_decode( (string) file_get_contents( dirname( __DIR__, 2 ) . '/data/guard-user-agents.json' ), true );
	}

	private static function check( array $registry ) {
		$bundled = CompilerTest::snapshot();
		return Guard::check( $registry, Guard::seo_ids( $bundled ), self::probes(), Guard::seo_robots_tokens( $bundled ) );
	}

	private static function bot_index( array $registry, $id ) {
		foreach ( $registry['bots'] as $i => $bot ) {
			if ( $id === $bot['id'] ) {
				return $i;
			}
		}
		return null;
	}

	public function test_probe_file_matches_registry_fixture() {
		$known    = json_decode( (string) file_get_contents( dirname( __DIR__, 4 ) . '/packages/registry/data/known-user-agents.json' ), true );
		$seo      = Guard::seo_ids( CompilerTest::snapshot() );
		$expected = array();
		foreach ( $known as $row ) {
			if ( null === $row['bot'] ) {
				$expected[] = array(
					'ua'     => $row['ua'],
					'expect' => null,
				);
			} elseif ( in_array( $row['bot'], $seo, true ) ) {
				$expected[] = array(
					'ua'     => $row['ua'],
					'expect' => 'seo_search',
				);
			}
		}
		$this->assertSame( $expected, self::probes() );
		$this->assertGreaterThanOrEqual(
			4,
			count(
				array_filter(
					self::probes(),
					function ( $p ) {
						return 'seo_search' === $p['expect'];
					}
				)
			)
		);
	}

	public function test_seo_ids() {
		$this->assertSame( array( 'applebot', 'bingbot', 'duckduckbot', 'googlebot' ), Guard::seo_ids( CompilerTest::snapshot() ) );
	}

	public function test_snapshot_passes() {
		$this->assertNull( self::check( CompilerTest::snapshot() ) );
	}

	public function test_browser_token_rejected() {
		$r                           = CompilerTest::snapshot();
		$r['bots'][0]['ua_tokens'][] = 'Mozilla';
		$reason                      = self::check( $r );
		$this->assertNotNull( $reason );
		$this->assertStringContainsString( 'Mozilla/5.0', $reason );
	}

	public function test_library_token_rejected() {
		$r                           = CompilerTest::snapshot();
		$r['bots'][0]['ua_tokens'][] = 'curl';
		$this->assertStringContainsString( 'curl/8.5.0', (string) self::check( $r ) );
	}

	public function test_seo_recategorised_rejected() {
		$r = CompilerTest::snapshot();
		$r['bots'][ self::bot_index( $r, 'googlebot' ) ]['category'] = 'training';
		$this->assertNotNull( self::check( $r ) );
	}

	public function test_token_stolen_rejected() {
		$r           = CompilerTest::snapshot();
		$g           = $r['bots'][ self::bot_index( $r, 'googlebot' ) ];
		$r['bots'][] = array_merge(
			$g,
			array(
				'id'        => 'aaa',
				'category'  => 'training',
				'ua_tokens' => array( 'Googlebot' ),
			)
		);
		$this->assertNotNull( self::check( $r ) );
	}

	public function test_seo_bot_removed_rejected() {
		$r = CompilerTest::snapshot();
		array_splice( $r['bots'], self::bot_index( $r, 'googlebot' ), 1 );
		$this->assertStringContainsString( 'Googlebot', (string) self::check( $r ) );
	}

	public function test_seo_bot_renamed_accepted() {
		$r = CompilerTest::snapshot();
		$r['bots'][ self::bot_index( $r, 'googlebot' ) ]['id'] = 'google-search';
		$this->assertNull( self::check( $r ) );
	}

	public function test_range_width() {
		$wide = array(
			array( 'cloudflare', '0.0.0.0/0' ),
			array( 'bot', '10.0.0.0/7' ),
			array( 'bot', '2000::/15' ),
			array( 'cloudflare', '::/0' ),
		);
		foreach ( $wide as $case ) {
			$r = self::with_range( $case[0], $case[1] );
			$this->assertStringContainsString( $case[1], (string) self::check( $r ), $case[1] );
		}
		foreach ( array( '10.0.0.0/8', '2000::/16' ) as $ok ) {
			$this->assertNull( self::check( self::with_range( 'bot', $ok ) ), $ok );
			$this->assertNull( self::check( self::with_range( 'cloudflare', $ok ) ), $ok );
		}
	}

	private static function with_range( $where, $cidr ) {
		$r = CompilerTest::snapshot();
		if ( 'cloudflare' === $where ) {
			$r['trusted_proxies']['cloudflare'][] = $cidr;
		} else {
			$r['bots'][ self::bot_index( $r, 'gptbot' ) ]['ip_ranges'][] = $cidr;
		}
		return $r;
	}
	public function test_seo_robots_tokens() {
		$this->assertSame( array( 'applebot', 'bingbot', 'duckduckbot', 'googlebot' ), Guard::seo_robots_tokens( CompilerTest::snapshot() ) );
	}

	public function test_wildcard_robots_token_rejected() {
		foreach ( array( '*', 'GPT*' ) as $token ) {
			$r = CompilerTest::snapshot();
			$r['bots'][ self::bot_index( $r, 'gptbot' ) ]['robots_tokens'][] = $token;
			$this->assertStringContainsString( $token, (string) self::check( $r ), $token );
		}
	}

	public function test_seo_robots_token_on_other_category_rejected() {
		$r                                = CompilerTest::snapshot();
		$g                                = self::bot_index( $r, 'googlebot' );
		$r['bots'][ $g ]['robots_tokens'] = array( 'Googlebot-Web' );
		$r['bots'][]                      = array_merge(
			$r['bots'][ $g ],
			array(
				'id'            => 'zzz',
				'category'      => 'training',
				'robots_tokens' => array( 'googlebot' ),
				'ua_tokens'     => array(),
			)
		);
		$this->assertStringContainsString( 'googlebot', (string) self::check( $r ) );
	}

	public function test_seo_robots_token_shared_by_seo_bots_accepted() {
		$r           = CompilerTest::snapshot();
		$g           = self::bot_index( $r, 'googlebot' );
		$r['bots'][] = array_merge(
			$r['bots'][ $g ],
			array(
				'id'        => 'googlebot-news',
				'ua_tokens' => array(),
			)
		);
		$this->assertNull( self::check( $r ) );
	}
}
