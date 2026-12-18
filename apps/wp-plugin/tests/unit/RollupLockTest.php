<?php
/**
 * Name of the MySQL lock that keeps two rollup runs apart.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Unit;

use Crawlward\Data\Rollup;
use PHPUnit\Framework\TestCase;

class RollupLockTest extends TestCase {

	public function test_lock_name_is_per_database_and_prefix() {
		$this->assertSame( 'crawlward_rollup_' . md5( 'db_onewp_' ), Rollup::lock_name( 'db_one', 'wp_' ) );
		$this->assertNotSame( Rollup::lock_name( 'db_one', 'wp_' ), Rollup::lock_name( 'db_two', 'wp_' ) );
	}

	public function test_lock_name_fits_mysql_limit_for_long_prefixes() {
		$this->assertLessThanOrEqual( 64, strlen( Rollup::lock_name( str_repeat( 'd', 64 ), str_repeat( 'p', 120 ) ) ) );
	}
}
