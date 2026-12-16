<?php
/**
 * @package Crawlward
 */

namespace Crawlward\Tests\Unit;

use Crawlward\Email\Week;
use PHPUnit\Framework\TestCase;

class EmailWeekTest extends TestCase {

	private static function moment( $local, $zone = 'Europe/Madrid' ) {
		return ( new \DateTimeImmutable( $local, new \DateTimeZone( $zone ) ) )->getTimestamp();
	}

	public function test_last_complete_week() {
		$week = array(
			'from' => '2026-12-07',
			'to'   => '2026-12-13',
		);
		foreach ( array( '2026-12-14 00:00:00', '2026-12-14 08:00:00', '2026-12-20 23:59:59' ) as $moment ) {
			$this->assertSame( $week, Week::last( self::moment( $moment ), new \DateTimeZone( 'Europe/Madrid' ) ), $moment );
		}
		$this->assertSame( '2026-12-06', Week::last( self::moment( '2026-12-13 23:59:59' ), new \DateTimeZone( 'Europe/Madrid' ) )['to'] );
	}

	/** @dataProvider runs */
	public function test_next_run( $zone, $now, $expected ) {
		$next = Week::next_run( self::moment( $now, $zone ), new \DateTimeZone( $zone ) );
		$this->assertSame( $expected, ( new \DateTimeImmutable( '@' . $next ) )->setTimezone( new \DateTimeZone( $zone ) )->format( 'D Y-m-d H:i:s' ) );
	}

	public function runs() {
		return array(
			'before eight on Monday' => array( 'Europe/Madrid', '2026-12-14 07:59:59', 'Mon 2026-12-14 08:00:00' ),
			'at eight on Monday'     => array( 'Europe/Madrid', '2026-12-14 08:00:00', 'Mon 2026-12-21 08:00:00' ),
			'Sunday night'           => array( 'Europe/Madrid', '2026-12-20 23:59:59', 'Mon 2026-12-21 08:00:00' ),
			'clock change'           => array( 'Europe/Madrid', '2027-03-22 08:00:00', 'Mon 2027-03-29 08:00:00' ),
			'far east'               => array( 'Pacific/Kiritimati', '2026-12-13 23:00:00', 'Mon 2026-12-14 08:00:00' ),
			'plain offset'           => array( '+05:30', '2026-12-14 08:00:01', 'Mon 2026-12-21 08:00:00' ),
		);
	}
}
