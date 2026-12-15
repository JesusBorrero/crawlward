<?php
/**
 * @package Crawlward
 */

namespace Crawlward\Tests\Unit;

use Crawlward\Referrals\Check;
use PHPUnit\Framework\TestCase;

class ReferralCheckTest extends TestCase {

	/** @dataProvider cases */
	public function test_decide( $expected, $enabled, $result, $recent_visit ) {
		$this->assertSame( $expected, Check::decide( $enabled, $result, $recent_visit ) );
	}

	public static function cases() {
		return array(
			'off beats everything'      => array( 'off', false, 'ok', true ),
			'ok without visits'         => array( 'working', true, 'ok', false ),
			'visit outweighs no script' => array( 'working', true, 'no_script', true ),
			'visit outweighs blocked'   => array( 'working', true, 'endpoint_blocked', true ),
			'visit outweighs no check'  => array( 'working', true, 'unknown', true ),
			'no script'                 => array( 'broken', true, 'no_script', false ),
			'endpoint blocked'          => array( 'broken', true, 'endpoint_blocked', false ),
			'check could not run'       => array( 'unconfirmed', true, 'error', false ),
			'never checked'             => array( 'unconfirmed', true, 'unknown', false ),
			'garbage'                   => array( 'unconfirmed', true, 'xyz', false ),
		);
	}
}
