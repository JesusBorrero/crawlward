<?php
/**
 * @package Crawlward
 */

namespace Crawlward\Tests\Unit;

use Crawlward\Policy\Evaluator;
use Crawlward\Policy\Policy;
use PHPUnit\Framework\TestCase;

class EvaluatorTest extends TestCase {

	const NOW = 1765540800;

	private static function decide( array $policy, $bot, $category, $operator = 'acme', $verification = 1, $gate = array() ) {
		return Evaluator::decide( $policy, $bot, $category, $operator, $verification, $gate, self::NOW );
	}

	private static function blocks( array $policy, $category, $verification = 1 ) {
		return self::decide( $policy, 'somebot', $category, 'acme', $verification )['block'];
	}

	public function test_balanced_table() {
		$p = Policy::preset( 'balanced' );
		$this->assertSame(
			array(
				'block'  => true,
				'reason' => 'category',
			),
			self::decide( $p, 'gptbot', 'training' )
		);
		$this->assertTrue( self::blocks( $p, 'scraper' ) );
		foreach ( array( 'ai_search', 'user_fetch', 'ai_other', 'seo_search' ) as $category ) {
			$this->assertSame(
				array(
					'block'  => false,
					'reason' => 'allowed',
				),
				self::decide( $p, 'x', $category ),
				$category
			);
		}
	}

	public function test_strict_and_open() {
		$strict = Policy::preset( 'strict' );
		foreach ( array( 'ai_search', 'user_fetch', 'ai_other', 'training', 'scraper' ) as $category ) {
			$this->assertTrue( self::blocks( $strict, $category ), $category );
		}
		$this->assertFalse( self::blocks( $strict, 'seo_search' ) );
		foreach ( Policy::CATEGORIES as $category ) {
			$this->assertFalse( self::blocks( Policy::preset( 'open' ), $category ), $category );
		}
	}

	public function test_override_beats_category() {
		$p                               = Policy::preset( 'balanced' );
		$p['overrides']['gptbot']        = 'allow';
		$p['overrides']['perplexitybot'] = 'block';
		$this->assertFalse( self::decide( $p, 'gptbot', 'training' )['block'] );
		$this->assertSame(
			array(
				'block'  => true,
				'reason' => 'override',
			),
			self::decide( $p, 'perplexitybot', 'ai_search' )
		);
	}

	public function test_charge_is_allow() {
		$p                            = Policy::preset( 'balanced' );
		$p['categories']['training']  = 'charge';
		$p['overrides']['bytespider'] = 'charge';
		$this->assertFalse( self::decide( $p, 'gptbot', 'training' )['block'] );
		$this->assertFalse( self::decide( $p, 'bytespider', 'scraper' )['block'] );
	}

	public function test_seo_rail() {
		$p                             = Policy::preset( 'strict' );
		$p['categories']['seo_search'] = 'block';
		foreach ( array( 0, 1, 2 ) as $verification ) {
			$this->assertSame(
				array(
					'block'  => false,
					'reason' => 'seo_rail',
				),
				self::decide( $p, 'googlebot', 'seo_search', 'google', $verification ),
				(string) $verification
			);
		}
		$p['allow_seo_block'] = true;
		$this->assertSame(
			array(
				'block'  => true,
				'reason' => 'category',
			),
			self::decide( $p, 'googlebot', 'seo_search', 'google' )
		);
		$o                           = Policy::preset( 'open' );
		$o['overrides']['googlebot'] = 'block';
		$this->assertSame(
			array(
				'block'  => false,
				'reason' => 'seo_rail',
			),
			self::decide( $o, 'googlebot', 'seo_search', 'google' )
		);
	}

	public function test_spoofed_gate() {
		$p                  = Policy::preset( 'open' );
		$p['block_spoofed'] = true;
		$fresh              = array( 'openai' => self::NOW - 3600 );
		$this->assertSame(
			array(
				'block'  => true,
				'reason' => 'spoofed',
			),
			self::decide( $p, 'oai-searchbot', 'ai_search', 'openai', 2, $fresh )
		);
		$this->assertFalse( self::decide( $p, 'oai-searchbot', 'ai_search', 'openai', 2, array() )['block'] );
		$this->assertFalse( self::decide( $p, 'oai-searchbot', 'ai_search', 'openai', 2, array( 'openai' => self::NOW - 8 * 86400 ) )['block'] );
		$this->assertFalse( self::decide( $p, 'oai-searchbot', 'ai_search', 'openai', 1, $fresh )['block'] );
		$p['block_spoofed'] = false;
		$this->assertFalse( self::decide( $p, 'oai-searchbot', 'ai_search', 'openai', 2, $fresh )['block'] );
	}

	public function test_spoofed_googlebot_gate_open_blocked() {
		$this->assertSame(
			array(
				'block'  => true,
				'reason' => 'spoofed',
			),
			self::decide( Policy::preset( 'balanced' ), 'googlebot', 'seo_search', 'google', 2, array( 'google' => self::NOW - 60 ) )
		);
	}

	public function test_allow_override_does_not_save_spoofed() {
		$p                               = Policy::preset( 'balanced' );
		$p['overrides']['oai-searchbot'] = 'allow';
		$this->assertSame( 'spoofed', self::decide( $p, 'oai-searchbot', 'ai_search', 'openai', 2, array( 'openai' => self::NOW - 60 ) )['reason'] );
	}

	public function test_spoofed_of_blocked_category_blocked_without_gate() {
		$this->assertSame(
			array(
				'block'  => true,
				'reason' => 'category',
			),
			self::decide( Policy::preset( 'balanced' ), 'gptbot', 'training', 'openai', 2, array() )
		);
	}

	public function test_unknown_category_uses_ai_other() {
		$this->assertTrue( self::blocks( Policy::preset( 'strict' ), 'new_kind' ) );
		$this->assertFalse( self::blocks( Policy::preset( 'balanced' ), 'new_kind' ) );
	}

	public function test_gate_time_in_the_future_is_closed() {
		$this->assertTrue( Evaluator::gate_open( array( 'openai' => self::NOW + 3600 ), 'openai', self::NOW ) );
		$this->assertFalse( Evaluator::gate_open( array( 'openai' => self::NOW + 3601 ), 'openai', self::NOW ) );
		$this->assertFalse( Evaluator::gate_open( array( 'openai' => self::NOW + 86400 * 365 ), 'openai', self::NOW ) );
	}

	public function test_garbage_gate_entries_closed() {
		$this->assertFalse( Evaluator::gate_open( 'x', 'openai', self::NOW ) );
		$this->assertFalse( Evaluator::gate_open( array( 'openai' => 'soon' ), 'openai', self::NOW ) );
		$this->assertFalse( Evaluator::gate_open( array( 'openai' => array( 1 ) ), 'openai', self::NOW ) );
		$this->assertFalse( Evaluator::gate_open( array( 'openai' => 1.5 ), 'openai', self::NOW ) );
		$this->assertTrue( Evaluator::gate_open( array( 'openai' => (string) ( self::NOW - 60 ) ), 'openai', self::NOW ) );
		$this->assertTrue( Evaluator::gate_open( array( 'openai' => self::NOW - Evaluator::GATE_WINDOW ), 'openai', self::NOW ) );
	}

	public function test_by_rule_ignores_verification() {
		$this->assertSame(
			array(
				'block'  => true,
				'reason' => 'category',
			),
			Evaluator::by_rule( Policy::preset( 'balanced' ), 'gptbot', 'training' )
		);
		$this->assertSame(
			array(
				'block'  => false,
				'reason' => 'allowed',
			),
			Evaluator::by_rule( Policy::preset( 'open' ), 'googlebot', 'seo_search' )
		);
		$p                             = Policy::preset( 'strict' );
		$p['categories']['seo_search'] = 'block';
		$this->assertSame(
			array(
				'block'  => false,
				'reason' => 'seo_rail',
			),
			Evaluator::by_rule( $p, 'googlebot', 'seo_search' )
		);
	}
}
