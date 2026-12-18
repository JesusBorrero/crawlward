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

	const SIGNAL = "\nUser-agent: __usage_ai-training\nDisallow: /\n";

	private static function index() {
		return Compiler::compile( CompilerTest::snapshot(), '9.9.9' )['index'];
	}

	/** Names in the group of blocked bots: the first group, unless the signal stands alone. */
	private static function agents( $block ) {
		$group = explode( "\n\n", trim( $block ) )[0];
		preg_match_all( '/^User-agent: (.+)$/m', $group, $m );
		return $m[1];
	}

	private static function with_rule( $preset, array $overrides ) {
		return array_merge( Policy::preset( $preset ), array( 'overrides' => $overrides ) );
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
		$this->assertSame( 2, substr_count( $block, 'Disallow:' ), 'One for the bots, one for the training signal.' );
	}

	public function test_signal_with_training_blocked() {
		foreach ( array( 'balanced', 'strict' ) as $preset ) {
			$block = Robots::block( Policy::preset( $preset ), self::index() );
			$this->assertStringEndsWith( "\nDisallow: /\n" . self::SIGNAL . "# END Crawlward\n", $block, $preset );
			$this->assertStringNotContainsString( 'Allow:', $block, $preset );
			$this->assertTrue( Robots::training_signal( Policy::preset( $preset ), self::index() ), $preset );
		}
	}

	public function test_no_signal_while_training_is_allowed() {
		$this->assertFalse( Robots::training_signal( Policy::preset( 'open' ), self::index() ) );
		$block = Robots::block( self::with_rule( 'open', array( 'gptbot' => 'block' ) ), self::index() );
		$this->assertSame( array( 'GPTBot' ), self::agents( $block ) );
		$this->assertStringNotContainsString( '__usage', $block );
	}

	/** @dataProvider allowed_training_bots */
	public function test_exception_for_a_training_bot_leaves_the_signal_out( $bot_id, $action ) {
		$policy = self::with_rule( 'balanced', array( $bot_id => $action ) );
		$block  = Robots::block( $policy, self::index() );
		$this->assertFalse( Robots::training_signal( $policy, self::index() ) );
		$this->assertStringNotContainsString( '__usage', $block );
		$this->assertStringNotContainsString( 'Allow:', $block );
		$this->assertContains( 'CCBot', self::agents( $block ) );
	}

	public static function allowed_training_bots() {
		return array(
			'allowed'               => array( 'gptbot', 'allow' ),
			'charge reads as allow' => array( 'gptbot', 'charge' ),
			'a lesser-known one'    => array( 'awario', 'allow' ),
		);
	}

	public function test_exception_for_google_extended_keeps_the_signal() {
		$block = Robots::block( self::with_rule( 'balanced', array( 'google-extended' => 'allow' ) ), self::index() );
		$this->assertStringEndsWith( self::SIGNAL . "\nUser-agent: Google-Extended\nAllow: /\n# END Crawlward\n", $block );
		$this->assertNotContains( 'Google-Extended', self::agents( $block ) );
		$this->assertSame( 1, substr_count( $block, 'Google-Extended' ) );
	}

	public function test_google_extended_and_another_training_bot_allowed() {
		$policy = self::with_rule(
			'balanced',
			array(
				'google-extended' => 'allow',
				'gptbot'          => 'allow',
			)
		);
		$block  = Robots::block( $policy, self::index() );
		$this->assertStringNotContainsString( '__usage', $block );
		$this->assertStringNotContainsString( 'Allow:', $block );
	}

	public function test_exception_for_another_kind_of_bot_keeps_the_signal() {
		$block = Robots::block( self::with_rule( 'strict', array( 'perplexitybot' => 'allow' ) ), self::index() );
		$this->assertStringContainsString( self::SIGNAL, $block );
		$this->assertStringNotContainsString( 'Allow:', $block );
	}

	public function test_signal_alone() {
		$index = array(
			'bots' => array(
				'helper' => array(
					'category' => 'user_fetch',
					'robots'   => array( 'Helper' ),
				),
			),
		);
		$this->assertSame(
			"\n# BEGIN Crawlward\n# Managed by the Crawlward plugin; edit your rules in its settings." . self::SIGNAL . "# END Crawlward\n",
			Robots::block( Policy::preset( 'balanced' ), $index )
		);
	}

	public function test_no_signal_without_a_bot_list() {
		foreach ( array( array(), 'x', false, array( 'bots' => 'x' ), array( 'bots' => array( 'gptbot' => 'x' ) ) ) as $index ) {
			$this->assertSame( '', Robots::block( Policy::preset( 'strict' ), $index ) );
			$this->assertFalse( Robots::training_signal( Policy::preset( 'strict' ), $index ) );
		}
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
