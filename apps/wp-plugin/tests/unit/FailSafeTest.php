<?php
/**
 * @package Crawlward
 */

namespace Crawlward\Tests\Unit;

use Crawlward\FailSafe;
use PHPUnit\Framework\TestCase;

class FailSafeTest extends TestCase {

	public function test_returns_value() {
		$this->assertSame(
			5,
			FailSafe::run(
				function () {
					return 5;
				}
			)
		);
	}

	public function test_returns_fallback_on_exception() {
		$this->assertSame(
			'allow',
			FailSafe::run(
				function () {
					throw new \RuntimeException( 'boom' );
				},
				'allow'
			)
		);
	}

	public function test_returns_fallback_on_error() {
		$this->assertSame(
			'allow',
			FailSafe::run(
				function () {
					throw new \TypeError( 'bad type' );
				},
				'allow'
			)
		);
	}

	public function test_default_fallback_is_null() {
		$this->assertNull(
			FailSafe::run(
				function () {
					throw new \LogicException( 'x' );
				}
			)
		);
	}
}
