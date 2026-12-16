<?php
/**
 * @package Crawlward
 */

namespace Crawlward\Tests\Unit;

use Crawlward\Rest\Input;
use PHPUnit\Framework\TestCase;

class RestInputTest extends TestCase {

	public static function cases() {
		$cases = array();
		foreach ( json_decode( file_get_contents( dirname( __DIR__, 4 ) . '/packages/shared/test/fixtures/admin-request-cases.json' ), true ) as $row ) {
			$cases[ $row['schema'] . ': ' . $row['name'] ] = array( $row );
		}
		return $cases;
	}

	/** @dataProvider cases */
	public function test_same_verdict_as_the_shared_schema( array $row ) {
		$this->assertSame( $row['valid'] ? $row['body'] : null, Input::body( $row['schema'], $row['body'] ) );
	}

	/** @dataProvider schemas */
	public function test_other_types_are_refused( $schema ) {
		foreach ( array( null, 'x', 1, true, array( 'x' ) ) as $body ) {
			$this->assertNull( Input::body( $schema, $body ) );
		}
	}

	public static function schemas() {
		return array( array( 'rules-save' ), array( 'preset' ), array( 'bot-rule' ), array( 'enforcement' ), array( 'accept' ), array( 'settings-patch' ), array( 'onboarding' ) );
	}

	public function test_days() {
		$this->assertSame( 7, Input::days( null ) );
		foreach ( array( '7', 7 ) as $value ) {
			$this->assertSame( 7, Input::days( $value ) );
		}
		foreach ( array( '30', 30 ) as $value ) {
			$this->assertSame( 30, Input::days( $value ) );
		}
		foreach ( array( '14', '', array( 7 ), '7 ', "7\n", '07', 7.0, true, 0 ) as $value ) {
			$this->assertNull( Input::days( $value ) );
		}
	}

	public function test_day() {
		$this->assertSame( '2026-12-12', Input::day( '2026-12-12' ) );
		$this->assertSame( '2028-02-29', Input::day( '2028-02-29' ) );
		foreach ( array( '2026-02-30', "2026-12-12\n", '2026-1-1', '', null, array( '2026-12-12' ), '0000-00-00' ) as $value ) {
			$this->assertNull( Input::day( $value ) );
		}
	}
}
