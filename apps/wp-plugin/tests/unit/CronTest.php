<?php
/**
 * @package Crawlward
 */

namespace Crawlward\Tests\Unit;

use Crawlward\Cron;
use PHPUnit\Framework\TestCase;

class CronTest extends TestCase {

	public function test_hooks() {
		$this->assertSame(
			array( 'crawlward_rollup', 'crawlward_retention', 'crawlward_registry_sync', 'crawlward_weekly_email', 'crawlward_selftest', 'crawlward_selftest_once', 'crawlward_llms_check', 'crawlward_usage_ping' ),
			Cron::HOOKS
		);
	}

	public function test_hooks_prefixed_and_unique() {
		$this->assertSame( Cron::HOOKS, array_values( array_unique( Cron::HOOKS ) ) );
		foreach ( Cron::HOOKS as $hook ) {
			$this->assertStringStartsWith( 'crawlward_', $hook );
		}
	}
}
