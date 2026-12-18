<?php
/**
 * @package Crawlward
 */

namespace Crawlward\Tests\Unit;

use Crawlward\Referrals\Ratio;
use Crawlward\Registry\Compiler;
use PHPUnit\Framework\TestCase;

class RatioTest extends TestCase {

	private static $compiled;

	public static function setUpBeforeClass(): void {
		self::$compiled = Compiler::compile( json_decode( file_get_contents( dirname( __DIR__, 2 ) . '/data/registry.snapshot.json' ), true ), '0.1.0' );
	}

	/** One row as Repository::bot_totals() returns it. */
	private static function bot( $id, $delivered, $blocked = 0, $spoofed = 0 ) {
		$bot = self::$compiled['index']['bots'][ $id ];
		return array(
			'bot_id'       => $id,
			'operator_id'  => $bot['operator'],
			'category'     => $bot['category'],
			'verified'     => $delivered + $blocked,
			'unverifiable' => 0,
			'spoofed'      => $spoofed,
			'blocked'      => $blocked,
			'delivered'    => $delivered,
		);
	}

	private static function rows( array $bots, array $visits = array(), $status = 'working' ) {
		$rows = Ratio::rows( $bots, $visits, self::$compiled['index'], self::$compiled['matcher']['sources'], $status );
		return array_column( $rows, null, 'operator_id' );
	}

	public function test_full_row() {
		$rows = self::rows( array( self::bot( 'gptbot', 1000, 5 ), self::bot( 'oai-searchbot', 240, 2 ) ), array( 'openai' => 3 ) );
		$this->assertEqualsWithDelta( 413.33, $rows['openai']['ratio'], 0.01 );
		unset( $rows['openai']['ratio'] );
		$this->assertSame(
			array(
				'openai' => array(
					'operator_id'     => 'openai',
					'name'            => 'OpenAI',
					'read'            => 1240,
					'blocked'         => 7,
					'visits'          => 3,
					'state'           => 'ratio',
					'search_excluded' => false,
				),
			),
			$rows
		);
	}

	/** @dataProvider states */
	public function test_states( $state, $visits_shown, $bot, $read, $visits, $status ) {
		$operator = self::$compiled['index']['bots'][ $bot ]['operator'];
		$row      = self::rows( array( self::bot( $bot, $read, 1 ) ), $visits ? array( $operator => $visits ) : array(), $status )[ $operator ];
		$this->assertSame( $state, $row['state'] );
		$this->assertSame( $visits_shown, $row['visits'] );
		$this->assertSame( 'ratio' === $state && 'broken' !== $status, null !== $row['ratio'], 'no ratio while counting is broken' );
	}

	public static function states() {
		return array(
			'ratio'                          => array( 'ratio', 3, 'gptbot', 10, 3, 'working' ),
			'nobody sent'                    => array( 'no_visitors', 0, 'gptbot', 10, 0, 'working' ),
			'nothing read'                   => array( 'no_reads', 2, 'gptbot', 0, 2, 'working' ),
			'no source'                      => array( 'not_measurable', null, 'bytespider', 10, 0, 'working' ),
			'no source, counting broken'     => array( 'not_measurable', null, 'bytespider', 10, 0, 'broken' ),
			'no source now, but past visits' => array( 'ratio', 2, 'bytespider', 10, 2, 'working' ),
			'off'                            => array( 'tracking_off', null, 'gptbot', 10, 3, 'off' ),
			'off, no source'                 => array( 'tracking_off', null, 'bytespider', 10, 0, 'off' ),
			'broken without visits'          => array( 'not_working', null, 'gptbot', 10, 0, 'broken' ),
			'broken with visits'             => array( 'ratio', 3, 'gptbot', 10, 3, 'broken' ),
			'unconfirmed without visits'     => array( 'unconfirmed', 0, 'gptbot', 10, 0, 'unconfirmed' ),
			'unconfirmed with visits'        => array( 'ratio', 3, 'gptbot', 10, 3, 'unconfirmed' ),
		);
	}

	public function test_search_bots_left_out() {
		$rows = self::rows( array( self::bot( 'googlebot', 900, 9 ), self::bot( 'googleother', 20 ), self::bot( 'gptbot', 5 ) ) );
		$this->assertSame( 20, $rows['google']['read'] );
		$this->assertSame( 0, $rows['google']['blocked'] );
		$this->assertTrue( $rows['google']['search_excluded'] );
		$this->assertFalse( $rows['openai']['search_excluded'] );
	}

	public function test_nothing_to_show_no_row() {
		$this->assertSame( array(), self::rows( array( self::bot( 'googlebot', 900, 9 ), self::bot( 'gptbot', 0, 0, 50 ) ) ) );
	}

	public function test_visitors_without_bot_visits() {
		$row = self::rows( array(), array( 'perplexity' => 4 ) )['perplexity'];
		$this->assertSame( array( 'no_reads', 4, 0, 'Perplexity' ), array( $row['state'], $row['visits'], $row['read'], $row['name'] ) );
	}

	public function test_unknown_operator_is_never_measured() {
		$bot                = self::bot( 'gptbot', 500 );
		$bot['operator_id'] = Ratio::UNGROUPED;
		$row                = self::rows( array( $bot ), array( Ratio::UNGROUPED => 2 ) )[ Ratio::UNGROUPED ];
		$this->assertSame( array( 'not_measurable', null, null, 500 ), array( $row['state'], $row['visits'], $row['ratio'], $row['read'] ) );
	}

	public function test_operator_missing_from_index() {
		$bot                = self::bot( 'gptbot', 5 );
		$bot['operator_id'] = 'gone';
		$this->assertSame( 'gone', self::rows( array( $bot ) )['gone']['name'] );
	}

	public function test_order() {
		$rows = self::rows( array( self::bot( 'bytespider', 5 ), self::bot( 'gptbot', 9 ), self::bot( 'claudebot', 5 ) ) );
		$this->assertSame( array( 'openai', 'anthropic', 'bytedance' ), array_keys( $rows ) );
	}

	public function test_empty_index() {
		$rows = Ratio::rows( array( self::bot( 'gptbot', 5 ) ), array(), array(), array(), 'working' );
		$this->assertSame( 'openai', $rows[0]['name'] );
		$this->assertSame( 'not_measurable', $rows[0]['state'] );
	}
}
