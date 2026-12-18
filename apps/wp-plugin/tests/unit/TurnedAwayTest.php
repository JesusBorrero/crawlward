<?php
/**
 * @package Crawlward
 */

namespace Crawlward\Tests\Unit;

use Crawlward\Data\TurnedAway;
use Crawlward\Referrals\Ratio;
use PHPUnit\Framework\TestCase;

class TurnedAwayTest extends TestCase {

	const INDEX = array(
		'operators' => array(
			'openai' => array( 'name' => 'OpenAI' ),
			'google' => array( 'name' => 'Google' ),
		),
	);

	/** A row of Repository::bot_totals(), with what matters here. */
	private static function bot( $operator, $real, $fake = 0 ) {
		return array(
			'operator_id'  => $operator,
			'blocked'      => $real + $fake,
			'fake_blocked' => $fake,
		);
	}

	/** @dataProvider cases */
	public function test_whom( $expected, array $bots ) {
		$whom = TurnedAway::whom( $bots, self::INDEX );
		$this->assertSame( $expected, null === $whom ? null : array( $whom['type'], $whom['share'], $whom['name'], $whom['count'] ) );
	}

	public static function cases() {
		return array(
			'nobody came'        => array( null, array() ),
			'nothing blocked'    => array( null, array( self::bot( 'openai', 0 ) ) ),
			'all from one'       => array( array( 'company', 'all', 'OpenAI', 9 ), array( self::bot( 'openai', 4 ), self::bot( 'openai', 5 ) ) ),
			'most from one'      => array( array( 'company', 'most', 'OpenAI', 6 ), array( self::bot( 'openai', 6 ), self::bot( 'google', 5 ) ) ),
			'fakes of one name'  => array( array( 'fakes_as', 'all', 'Google', 5 ), array( self::bot( 'google', 0, 5 ) ) ),
			'fakes of several'   => array( array( 'fakes', 'all', null, 6 ), array( self::bot( 'google', 0, 3 ), self::bot( 'openai', 0, 3 ) ) ),
			'ahead, not a half'  => array( array( 'top', null, 'OpenAI', 4 ), array( self::bot( 'openai', 4 ), self::bot( 'google', 3 ), self::bot( 'gone', 3 ) ) ),
			'two alike'          => array( null, array( self::bot( 'openai', 4 ), self::bot( 'google', 4 ) ) ),
			'nobody claims them' => array( null, array( self::bot( Ratio::UNGROUPED, 9 ), self::bot( 'openai', 1 ) ) ),
		);
	}

	public function test_company_that_left_the_list_keeps_its_id() {
		$this->assertSame( 'OpenAI', TurnedAway::company( 'openai', self::INDEX ) );
		$this->assertSame( 'gone', TurnedAway::company( 'gone', self::INDEX ) );
	}
}
