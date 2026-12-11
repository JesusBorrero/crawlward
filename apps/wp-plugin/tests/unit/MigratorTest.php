<?php
/**
 * @package Crawlward
 */

namespace Crawlward\Tests\Unit;

use Crawlward\Db\Migrator;
use PHPUnit\Framework\TestCase;

class MigratorTest extends TestCase {

	public function test_pending() {
		$this->assertSame( array( 1 ), Migrator::pending( 0, 1 ) );
		$this->assertSame( array(), Migrator::pending( 1, 1 ) );
		$this->assertSame( array(), Migrator::pending( 2, 1 ) );
		$this->assertSame( array( 1, 2, 3 ), Migrator::pending( 0, 3 ) );
		$this->assertSame( array( 3 ), Migrator::pending( 2, 3 ) );
	}

	public function test_has_migration_for_every_version_up_to_db_version() {
		$main = file_get_contents( dirname( __DIR__, 2 ) . '/crawlward.php' );
		$this->assertSame( 1, preg_match( "/'CRAWLWARD_DB_VERSION',\s*(\d+)/", $main, $m ) );
		$migrations = Migrator::migrations();
		$this->assertSame( range( 1, (int) $m[1] ), array_keys( $migrations ) );
		foreach ( $migrations as $migration ) {
			$this->assertIsCallable( $migration );
		}
	}
}
