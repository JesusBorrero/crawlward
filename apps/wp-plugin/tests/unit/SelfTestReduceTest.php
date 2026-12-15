<?php
/**
 * Self-test verdicts.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Unit;

use Crawlward\Cache\SelfTest;
use PHPUnit\Framework\TestCase;

class SelfTestReduceTest extends TestCase {

	const NONCE = '0123456789abcdef0123456789abcdef';

	/**
	 * @dataProvider responses
	 */
	public function test_judge( $http, $header, $failed, $result, $reason ) {
		$this->assertSame(
			array(
				'result' => $result,
				'reason' => $reason,
			),
			SelfTest::judge( $http, $header, self::NONCE, $failed )
		);
	}

	public function responses() {
		return array(
			'echoed'           => array( 200, 'selftest ' . self::NONCE, false, 'ok', null ),
			'missing'          => array( 200, null, false, 'cached', null ),
			'other value'      => array( 200, 'llms', false, 'cached', null ),
			'uppercase nonce'  => array( 200, 'selftest ' . strtoupper( self::NONCE ), false, 'cached', null ),
			'request failed'   => array( 0, null, true, 'error', 'unreachable' ),
			'redirect'         => array( 301, null, false, 'error', 'redirect' ),
			'redirect, echoed' => array( 302, 'selftest ' . self::NONCE, false, 'error', 'redirect' ),
			'forbidden'        => array( 403, null, false, 'error', 'http_403' ),
			'server error'     => array( 500, null, false, 'error', 'http_500' ),
		);
	}

	public function test_stale_nonce_is_cached() {
		$stale = 'selftest ' . str_repeat( 'f', 32 );
		$this->assertSame( 'cached', SelfTest::judge( 200, $stale, self::NONCE, false )['result'] );
	}

	public function test_reduce() {
		$this->assertSame( 'unknown', SelfTest::reduce( array() ) );
		$this->assertSame( 'error', SelfTest::reduce( array( 'error', 'error' ) ) );
		$this->assertSame( 'cached', SelfTest::reduce( array( 'ok', 'cached' ) ) );
		$this->assertSame( 'cached', SelfTest::reduce( array( 'error', 'cached' ) ) );
		$this->assertSame( 'ok', SelfTest::reduce( array( 'ok', 'error' ) ) );
		$this->assertSame( 'ok', SelfTest::reduce( array( 'ok', 'ok' ) ) );
	}
}
