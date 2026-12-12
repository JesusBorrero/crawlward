<?php
/**
 * Site-local calendar days and their UTC bounds (pure).
 *
 * @package Crawlward
 */

namespace Crawlward\Data;

defined( 'ABSPATH' ) || exit;

/**
 * Days are `Y-m-d` strings in the site's timezone; events.ts is UTC.
 */
class Days {

	/**
	 * Local day containing a moment.
	 *
	 * @param int           $now Unix time.
	 * @param \DateTimeZone $tz  Site timezone.
	 * @return string
	 */
	public static function today( $now, \DateTimeZone $tz ) {
		return ( new \DateTimeImmutable( '@' . (int) $now ) )->setTimezone( $tz )->format( 'Y-m-d' );
	}

	/**
	 * Calendar arithmetic on a day string.
	 *
	 * @param string $day Day `Y-m-d`.
	 * @param int    $n   Days to add (may be negative).
	 * @return string
	 */
	public static function add( $day, $n ) {
		$utc = new \DateTimeZone( 'UTC' );
		return ( new \DateTimeImmutable( $day . ' 00:00:00', $utc ) )->modify( sprintf( '%+d day', (int) $n ) )->format( 'Y-m-d' );
	}

	/**
	 * UTC start (inclusive) and end (exclusive) of a local day; correct across DST changes.
	 *
	 * @param string        $day Day `Y-m-d`.
	 * @param \DateTimeZone $tz  Site timezone.
	 * @return array{start: string, end: string}
	 */
	public static function bounds( $day, \DateTimeZone $tz ) {
		$utc   = new \DateTimeZone( 'UTC' );
		$start = new \DateTimeImmutable( $day . ' 00:00:00', $tz );
		$end   = new \DateTimeImmutable( self::add( $day, 1 ) . ' 00:00:00', $tz );
		return array(
			'start' => $start->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
			'end'   => $end->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
		);
	}
}
