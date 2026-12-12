<?php
/**
 * Site-local day boundaries in UTC.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Unit;

use Crawlward\Data\Days;
use PHPUnit\Framework\TestCase;

class DaysTest extends TestCase {

	private static function la() {
		return new \DateTimeZone( 'America/Los_Angeles' );
	}

	public function test_normal_day() {
		$this->assertSame(
			array(
				'start' => '2026-12-12 08:00:00',
				'end'   => '2026-12-13 08:00:00',
			),
			Days::bounds( '2026-12-12', self::la() )
		);
	}

	public function test_dst_days() {
		$this->assertSame(
			array(
				'start' => '2026-03-08 08:00:00',
				'end'   => '2026-03-09 07:00:00',
			),
			Days::bounds( '2026-03-08', self::la() )
		);
		$fall = Days::bounds( '2026-11-01', self::la() );
		$this->assertSame( 25 * 3600, strtotime( $fall['end'] . ' UTC' ) - strtotime( $fall['start'] . ' UTC' ) );
	}

	public function test_fixed_offset() {
		$this->assertSame( '2026-12-11 18:30:00', Days::bounds( '2026-12-12', new \DateTimeZone( '+05:30' ) )['start'] );
	}

	public function test_utc_and_today() {
		$this->assertSame(
			array(
				'start' => '2026-12-12 00:00:00',
				'end'   => '2026-12-13 00:00:00',
			),
			Days::bounds( '2026-12-12', new \DateTimeZone( 'UTC' ) )
		);
		$this->assertSame( '2026-12-11', Days::today( strtotime( '2026-12-12 07:30:00 UTC' ), self::la() ) );
		$this->assertSame( '2026-02-28', Days::add( '2026-03-01', -1 ) );
		$this->assertSame( '2027-01-01', Days::add( '2026-12-31', 1 ) );
	}
}
