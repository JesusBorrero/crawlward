<?php
/**
 * Schedules the rollup and retention jobs.
 *
 * @package Crawlward
 */

namespace Crawlward\Data;

defined( 'ABSPATH' ) || exit;

/**
 * Called on activation and admin page loads; never on a visitor request.
 */
class Scheduler {

	const SCHEDULES = array(
		'crawlward_rollup'    => 'hourly',
		'crawlward_retention' => 'daily',
	);

	/**
	 * Schedules each job that is not scheduled yet.
	 */
	public static function ensure() {
		foreach ( self::SCHEDULES as $hook => $recurrence ) {
			if ( false === wp_next_scheduled( $hook ) ) {
				wp_schedule_event( time(), $recurrence, $hook );
			}
		}
	}
}
