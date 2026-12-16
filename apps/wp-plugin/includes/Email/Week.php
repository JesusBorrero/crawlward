<?php
/**
 * When the weekly email goes out and which days it covers.
 *
 * @package Crawlward
 */

namespace Crawlward\Email;

use Crawlward\Data\Days;

defined( 'ABSPATH' ) || exit;

/**
 * Pure. Weeks run from Monday to Sunday in the site's time zone.
 */
class Week {

	/** Hour of the day the email is planned for. */
	const HOUR = 8;

	/**
	 * The last week that is over.
	 *
	 * @param int           $now Unix time.
	 * @param \DateTimeZone $tz  Site time zone.
	 * @return array{from: string, to: string}
	 */
	public static function last( $now, \DateTimeZone $tz ) {
		$today  = Days::today( $now, $tz );
		$monday = Days::add( $today, 1 - (int) gmdate( 'N', strtotime( $today . ' UTC' ) ) );
		return array(
			'from' => Days::add( $monday, -7 ),
			'to'   => Days::add( $monday, -1 ),
		);
	}

	/**
	 * The next Monday morning after a moment.
	 *
	 * @param int           $now Unix time.
	 * @param \DateTimeZone $tz  Site time zone.
	 * @return int Unix time.
	 */
	public static function next_run( $now, \DateTimeZone $tz ) {
		$monday = Days::add( self::last( $now, $tz )['to'], 1 );
		foreach ( array( $monday, Days::add( $monday, 7 ) ) as $day ) {
			$run = ( new \DateTimeImmutable( sprintf( '%s %02d:00:00', $day, self::HOUR ), $tz ) )->getTimestamp();
			if ( $run > $now ) {
				break;
			}
		}
		return $run;
	}
}
