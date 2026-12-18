<?php
/**
 * @package Crawlward
 */

namespace Crawlward\Tests\Unit;

use Crawlward\Policy\Policy;
use Crawlward\Policy\Robots;
use Crawlward\Registry\Compiler;
use PHPUnit\Framework\TestCase;

class RobotsTest extends TestCase {

	private static function index() {
		return Compiler::compile( CompilerTest::snapshot(), '9.9.9' )['index'];
	}

	private static function agents( $block ) {
		preg_match_all( '/^User-agent: (.+)$/m', $block, $m );
		return $m[1];
	}

	public function test_open_empty() {
		$this->assertSame( '', Robots::block( Policy::preset( 'open' ), self::index() ) );
		$this->assertSame( '', Robots::block( Policy::preset( 'balanced' ), array() ) );
	}

	public function test_balanced_block() {
		$block = Robots::block( Policy::preset( 'balanced' ), self::index() );
		$this->assertStringStartsWith( "\n# BEGIN Crawlward\n# Managed by the Crawlward plugin; edit your rules in its settings.\nUser-agent: ", $block );
		$this->assertStringEndsWith( "\nDisallow: /\n# END Crawlward\n", $block );
		$agents = self::agents( $block );
		foreach ( array( 'GPTBot', 'Google-Extended', 'CCBot' ) as $token ) {
			$this->assertContains( $token, $agents );
		}
		foreach ( array( 'Googlebot', 'PerplexityBot', 'CloudVertexBot' ) as $token ) {
			$this->assertNotContains( $token, $agents );
		}
		$sorted = $agents;
		usort( $sorted, 'strcasecmp' );
		$this->assertSame( $sorted, $agents );
		$this->assertSame( 1, count( preg_grep( '/^webzio-extended$/i', $agents ) ) );
		$this->assertSame( 1, substr_count( $block, 'Disallow:' ) );
	}

	public function test_shared_token_conflict() {
		$this->assertSame(
			array(
				'CloudVertexBot' => array(
					'blocked' => array( 'cloudvertexbot' ),
					'allowed' => array( 'google-cloudvertexbot' ),
				),
			),
			Robots::conflicts( Policy::preset( 'balanced' ), self::index() )
		);
		$this->assertSame( array(), Robots::conflicts( Policy::preset( 'strict' ), self::index() ) );
		$this->assertContains( 'CloudVertexBot', self::agents( Robots::block( Policy::preset( 'strict' ), self::index() ) ) );
	}

	public function test_strict_seo_rail() {
		$agents = self::agents( Robots::block( Policy::preset( 'strict' ), self::index() ) );
		$this->assertNotContains( 'Googlebot', $agents );
		$this->assertNotContains( 'Bingbot', $agents );
		$p                             = Policy::preset( 'strict' );
		$p['categories']['seo_search'] = 'block';
		$this->assertNotContains( 'Googlebot', self::agents( Robots::block( $p, self::index() ) ) );
		$p['allow_seo_block'] = true;
		$this->assertContains( 'Googlebot', self::agents( Robots::block( $p, self::index() ) ) );
	}

	public function test_override_for_unknown_bot_ignored() {
		$p                          = Policy::preset( 'balanced' );
		$p['overrides']['gone-bot'] = 'block';
		$this->assertSame( Robots::block( Policy::preset( 'balanced' ), self::index() ), Robots::block( $p, self::index() ) );
	}

	public function test_names_with_line_breaks_or_control_characters_are_not_written() {
		$index = array(
			'bots' => array(
				'evil-bot'  => array(
					'category' => 'training',
					'robots'   => array( "EvilBot\nDisallow: /", "Tab\tBot", ' Padded', "Nul\0Bot" ),
				),
				'agent-bot' => array(
					'category' => 'training',
					'robots'   => array( 'ChatGPT Agent' ),
				),
			),
		);
		$block = Robots::block( Policy::preset( 'strict' ), $index );
		$this->assertSame( array( 'ChatGPT Agent' ), self::agents( $block ) );
		$this->assertStringNotContainsString( 'EvilBot', $block );
	}

	public function test_index_without_robots_key_skips_bot() {
		$index = array(
			'bots' => array(
				'old-bot'  => array( 'category' => 'training' ),
				'odd-bot'  => array(
					'category' => 'training',
					'robots'   => 'OddBot',
				),
				'good-bot' => array(
					'category' => 'training',
					'robots'   => array( 'GoodBot', 5 ),
				),
			),
		);
		$this->assertSame( array( 'GoodBot' ), self::agents( Robots::block( Policy::preset( 'balanced' ), $index ) ) );
	}
}
