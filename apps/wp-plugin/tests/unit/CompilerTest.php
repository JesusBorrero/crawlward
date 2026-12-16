<?php
/**
 * @package Crawlward
 */

namespace Crawlward\Tests\Unit;

use Crawlward\Net\Cidr;
use Crawlward\Registry\Compiler;
use PHPUnit\Framework\TestCase;

class CompilerTest extends TestCase {

	public static function snapshot() {
		return json_decode( file_get_contents( dirname( __DIR__, 2 ) . '/data/registry.snapshot.json' ), true );
	}

	private static function registry( array $bots ) {
		return array(
			'version' => '2026.12.12-test',
			'bots'    => $bots,
		);
	}

	public function test_compiles_bundled_snapshot() {
		$snapshot = self::snapshot();
		$out      = Compiler::compile( $snapshot, '9.9.9' );

		$this->assertSame( $snapshot['version'], $out['matcher']['registry_version'] );
		$this->assertSame( '9.9.9', $out['matcher']['plugin_version'] );
		$this->assertLessThan( 8192, strlen( $out['matcher']['regex'] ) );
		$this->assertSame( $snapshot['version'], $out['index']['version'] );
		$this->assertCount( count( $snapshot['bots'] ), $out['index']['bots'] );

		$with_ranges = array();
		foreach ( $snapshot['bots'] as $bot ) {
			$entry = $out['index']['bots'][ $bot['id'] ];
			$this->assertSame( $bot['operator'], $entry['operator'] );
			$this->assertSame( $bot['category'], $entry['category'] );
			$this->assertSame( ! empty( $bot['ip_ranges'] ), $entry['has_ranges'], $bot['id'] );
			if ( ! empty( $bot['ip_ranges'] ) ) {
				$with_ranges[] = $bot['id'];
			}
		}
		$this->assertSame( $with_ranges, array_keys( $out['ranges'] ) );
		$this->assertContains( 'googlebot', $with_ranges );

		$this->assertNotEmpty( $out['index']['cloudflare'] );
		foreach ( $out['index']['cloudflare'] as $cidr ) {
			$this->assertSame( Cidr::normalize( $cidr ), $cidr );
		}
	}

	public function test_referral_sources_and_operator_names() {
		$out = Compiler::compile( self::snapshot(), '9.9.9' );
		$this->assertSame( 'openai', $out['matcher']['sources']['chatgpt.com'] );
		$this->assertSame( array( 'name' => 'OpenAI' ), $out['index']['operators']['openai'] );
		$this->assertCount( count( self::snapshot()['operators'] ), $out['index']['operators'] );
	}

	public function test_registry_without_operators_still_compiles() {
		$out = Compiler::compile( self::registry( array() ), '9.9.9' );
		$this->assertSame( array(), $out['matcher']['sources'] );
		$this->assertSame( array(), $out['index']['operators'] );
	}

	public function test_index_has_name_and_robots() {
		$out = Compiler::compile( self::snapshot(), '9.9.9' );
		$this->assertSame( 5, Compiler::FORMAT );
		$this->assertSame( Compiler::FORMAT, $out['matcher']['format'] );
		$this->assertSame( 'Google-Extended', $out['index']['bots']['google-extended']['name'] );
		$this->assertSame( array( 'Google-Extended' ), $out['index']['bots']['google-extended']['robots'] );
		$this->assertSame( array( 'Google-CloudVertexBot', 'CloudVertexBot' ), $out['index']['bots']['google-cloudvertexbot']['robots'] );
		$this->assertSame( 'GPTBot', $out['index']['bots']['gptbot']['name'] );
	}

	public function test_index_keeps_ua_tokens() {
		$out = Compiler::compile( self::snapshot(), '9.9.9' );
		$this->assertSame( array( 'GPTBot' ), $out['index']['bots']['gptbot']['ua_tokens'] );
		$out = Compiler::compile( self::registry( array( array( 'id' => 'no-tokens' ) ) ), '9.9.9' );
		$this->assertSame( array(), $out['index']['bots']['no-tokens']['ua_tokens'] );
	}

	public function test_index_name_and_robots_fallbacks() {
		$out = Compiler::compile(
			self::registry(
				array(
					array(
						'id'            => 'odd-bot',
						'robots_tokens' => array( 'OddBot', array( 'x' ), 7 ),
					),
				)
			),
			'9.9.9'
		);
		$this->assertSame( 'odd-bot', $out['index']['bots']['odd-bot']['name'] );
		$this->assertSame( array( 'OddBot' ), $out['index']['bots']['odd-bot']['robots'] );
	}

	public function test_ranges_normalised_and_bogus_dropped() {
		$out = Compiler::compile(
			self::registry(
				array(
					array(
						'id'        => 'one',
						'operator'  => 'op',
						'category'  => 'training',
						'ua_tokens' => array( 'OneBot' ),
						'ip_ranges' => array( '10.1.2.3/8', 'bogus', '10.0.0.0/8' ),
					),
					array(
						'id'        => 'two',
						'operator'  => 'op',
						'category'  => 'training',
						'ua_tokens' => array( 'TwoBot' ),
						'ip_ranges' => array( 'bogus' ),
					),
				)
			),
			'0.1.0'
		);
		$this->assertSame( array( 'one' => array( '10.0.0.0/8' ) ), $out['ranges'] );
		$this->assertTrue( $out['index']['bots']['one']['has_ranges'] );
		$this->assertFalse( $out['index']['bots']['two']['has_ranges'] );
		$this->assertSame( array(), $out['index']['cloudflare'] );
		$this->assertSame(
			array(
				'onebot' => 'one',
				'twobot' => 'two',
			),
			$out['index']['tokens']
		);
	}

	/**
	 * @dataProvider invalid_registries
	 */
	public function test_invalid_registry_throws( $registry ) {
		$this->expectException( \InvalidArgumentException::class );
		Compiler::compile( $registry, '0.1.0' );
	}

	public function invalid_registries() {
		return array(
			'empty'          => array( array() ),
			'bad version'    => array(
				array(
					'version' => 'x',
					'bots'    => array(),
				),
			),
			'bots not list'  => array(
				array(
					'version' => '2026.12.12-a',
					'bots'    => 'no',
				),
			),
			'bot without id' => array( self::registry( array( array( 'ua_tokens' => array( 'X' ) ) ) ) ),
		);
	}

	public function test_is_newer() {
		$this->assertTrue( Compiler::is_newer( '2026.12.12-a', '2026.12.11-z' ) );
		$this->assertFalse( Compiler::is_newer( '2026.12.11-a', '2026.12.11-b' ) );
		$this->assertFalse( Compiler::is_newer( '2026.12.10-a', '2026.12.11-a' ) );
		$this->assertTrue( Compiler::is_newer( '2026.12.11-a', null ) );
	}

	public function test_index_keeps_docs_url() {
		$bots = array(
			array(
				'id'       => 'with-docs',
				'docs_url' => 'https://example.com/bot',
			),
			array( 'id' => 'without' ),
			array(
				'id'       => 'odd',
				'docs_url' => array( 'x' ),
			),
		);
		$out  = Compiler::compile( self::registry( $bots ), '9.9.9' );
		$this->assertSame( 'https://example.com/bot', $out['index']['bots']['with-docs']['docs_url'] );
		$this->assertNull( $out['index']['bots']['without']['docs_url'] );
		$this->assertNull( $out['index']['bots']['odd']['docs_url'] );
	}
}
