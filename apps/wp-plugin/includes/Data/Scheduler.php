<?php
/**
 * Schedules the rollup, retention, registry sync and coverage self-test jobs, and the weekly email.
 *
 * @package Crawlward
 */

namespace Crawlward\Data;

use Crawlward\Email\Weekly;
use Crawlward\Ping\Weekly as UsagePing;

defined( 'ABSPATH' ) || exit;

/**
 * Called on activation and admin page loads; never on a visitor request.
 */
class Scheduler {

	const SCHEDULES = array(
		'crawlward_rollup'        => 'hourly',
		'crawlward_retention'     => 'daily',
		'crawlward_registry_sync' => 'daily',
		'crawlward_selftest'      => 'weekly',
	);

	/** Seconds over which a job's first run is spread at random, so sites don't all fetch at once. */
	const JITTER = array(
		'crawlward_registry_sync' => 86400,
		'crawlward_selftest'      => 604800,
	);

	/**
	 * Schedules each job that is not scheduled yet, and the weekly email if it is switched on.
	 */
	public static function ensure() {
		foreach ( self::SCHEDULES as $hook => $recurrence ) {
			if ( false === wp_next_scheduled( $hook ) ) {
				$jitter = isset( self::JITTER[ $hook ] ) ? wp_rand( 0, self::JITTER[ $hook ] ) : 0;
				wp_schedule_event( time() + $jitter, $recurrence, $hook );
			}
		}
		Weekly::ensure( time() );
		UsagePing::ensure( time() );
	}
}
