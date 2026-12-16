<?php
/**
 * @package Crawlward
 */

namespace Crawlward\Tests\Unit;

use Crawlward\Policy\Evaluator;
use Crawlward\Policy\Policy;
use Crawlward\Policy\Writer;
use PHPUnit\Framework\TestCase;

class PolicyWriterTest extends TestCase {

	const INDEX = array(
		'bots' => array(
			'gptbot'    => array( 'category' => 'training' ),
			'googlebot' => array( 'category' => 'seo_search' ),
			'bingbot'   => array( 'category' => 'seo_search' ),
		),
	);

	private static function policy( array $changes = array(), $preset = 'balanced' ) {
		return array_replace_recursive( Policy::preset( $preset ), $changes );
	}

	/** @dataProvider changes */
	public function test_customized( array $changes, $customized ) {
		$policy = Writer::normalize( self::policy( $changes ), self::INDEX );
		$this->assertSame( $customized, $policy['customized'] );
		$this->assertSame( 'balanced', $policy['preset'] );
		$this->assertTrue( Policy::is_valid( $policy ) );
	}

	public static function changes() {
		return array(
			'the preset itself'               => array( array(), false ),
			'back to the preset'              => array( array( 'customized' => true ), false ),
			'category'                        => array( array( 'categories' => array( 'training' => 'allow' ) ), true ),
			'exception'                       => array( array( 'overrides' => array( 'gptbot' => 'allow' ) ), true ),
			'exception equal to its category' => array( array( 'overrides' => array( 'gptbot' => 'block' ) ), true ),
			'fakes switch'                    => array( array( 'block_spoofed' => false ), true ),
			'search engines'                  => array( array( 'categories' => array( 'seo_search' => 'block' ) ), true ),
		);
	}

	public function test_charge_becomes_allow() {
		$policy = Writer::normalize(
			self::policy(
				array(
					'categories' => array( 'scraper' => 'charge' ),
					'overrides'  => array( 'gptbot' => 'charge' ),
				)
			),
			self::INDEX
		);
		$this->assertSame( 'allow', $policy['categories']['scraper'] );
		$this->assertSame( 'allow', $policy['overrides']['gptbot'] );
	}

	/** @dataProvider seo_rules */
	public function test_seo_flag_follows_rules( array $changes, $flag ) {
		$this->assertSame( $flag, Writer::normalize( self::policy( $changes ), self::INDEX )['allow_seo_block'] );
	}

	public static function seo_rules() {
		return array(
			'no such rule'         => array( array(), false ),
			'stored flag, no rule' => array( array( 'allow_seo_block' => true ), false ),
			'category'             => array( array( 'categories' => array( 'seo_search' => 'block' ) ), true ),
			'one search bot'       => array( array( 'overrides' => array( 'googlebot' => 'block' ) ), true ),
			'search bot allowed'   => array( array( 'overrides' => array( 'googlebot' => 'allow' ) ), false ),
			'another bot'          => array( array( 'overrides' => array( 'gptbot' => 'block' ) ), false ),
			'a bot we do not know' => array( array( 'overrides' => array( 'gone-bot' => 'block' ) ), false ),
		);
	}

	public function test_normalized_rule_really_blocks() {
		$policy = Writer::normalize( self::policy( array( 'overrides' => array( 'googlebot' => 'block' ) ) ), self::INDEX );
		$this->assertTrue( Evaluator::by_rule( $policy, 'googlebot', 'seo_search' )['block'] );
		$this->assertFalse( Evaluator::by_rule( $policy, 'bingbot', 'seo_search' )['block'] );
	}

	public function test_new_search_blocks() {
		$plain  = Policy::preset( 'balanced' );
		$google = Writer::normalize( self::policy( array( 'overrides' => array( 'googlebot' => 'block' ) ) ), self::INDEX );
		$all    = Writer::normalize( self::policy( array( 'categories' => array( 'seo_search' => 'block' ) ) ), self::INDEX );
		$new    = function ( $old, $old_on, $next, $next_on ) {
			return Writer::new_search_blocks( $old, $old_on, $next, $next_on, self::INDEX );
		};
		$this->assertSame( array(), $new( $plain, true, $plain, true ) );
		$this->assertSame( array( 'googlebot' ), $new( $plain, true, $google, true ) );
		$this->assertSame( array( 'googlebot' ), $new( $google, false, $google, true ), 'resuming' );
		$this->assertSame( array(), $new( $google, true, $google, true ), 'already blocked' );
		$this->assertSame( array( 'bingbot' ), $new( $google, true, $all, true ), 'one more' );
		$this->assertSame( array(), $new( $plain, true, $all, false ), 'switched off' );
		$this->assertSame( array(), $new( $all, true, $plain, true ) );
	}

	public function test_category_still_counts_without_registry_data() {
		$plain = Policy::preset( 'balanced' );
		$all   = Writer::normalize( self::policy( array( 'categories' => array( 'seo_search' => 'block' ) ) ), array() );
		$this->assertSame( array( 'googlebot' ), Writer::new_search_blocks( $plain, true, $all, true, array() ) );
		$this->assertSame( array(), Writer::new_search_blocks( $all, true, $all, true, array() ) );
	}

	public function test_present() {
		$this->assertStringContainsString( '"overrides":{}', json_encode( Writer::present( Policy::preset( 'open' ) ) ) );
		$shown = Writer::present(
			self::policy(
				array(
					'categories' => array( 'scraper' => 'charge' ),
					'overrides'  => array( 'gptbot' => 'charge' ),
				)
			)
		);
		$this->assertSame( 'allow', $shown['categories']['scraper'] );
		$this->assertSame( array( 'gptbot' => 'allow' ), (array) $shown['overrides'] );
	}

	public function test_confirmed_search_block_survives_a_missing_bot_list() {
		$old = Writer::normalize( self::policy( array( 'overrides' => array( 'bingbot' => 'block' ) ) ), self::INDEX );
		$this->assertTrue( Writer::normalize( $old, array(), $old )['allow_seo_block'] );
		$this->assertFalse( Writer::normalize( self::policy(), array(), $old )['allow_seo_block'], 'The exception was removed.' );
		$this->assertFalse( Writer::normalize( $old, array(), self::policy() )['allow_seo_block'], 'Never confirmed.' );
		$this->assertFalse( Writer::normalize( self::policy(), self::INDEX, $old )['allow_seo_block'] );
	}

	public function test_resuming_a_search_block_without_bot_list_asks() {
		$old = Writer::normalize( self::policy( array( 'overrides' => array( 'bingbot' => 'block' ) ) ), self::INDEX );
		$this->assertSame( array( 'bingbot' ), Writer::new_search_blocks( $old, false, $old, true, array() ) );
		$this->assertSame( array(), Writer::new_search_blocks( $old, true, $old, true, array() ) );
	}
}
