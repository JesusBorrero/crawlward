<?php
/**
 * Spoof gate data (D1): per operator, the time of its latest verified visit in the last 7 days.
 *
 * @package Crawlward
 */

namespace Crawlward\Policy;

use Crawlward\Data\Repository;
use Crawlward\FailSafe;
use Crawlward\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Stored in an autoloaded option so a bot request reads it without a query; Evaluator checks each time against now,
 * so the gate closes by itself if cron stops.
 */
class SpoofGate {

	const DAYS = 7;

	/**
	 * Hourly hook (after the rollup on crawlward_rollup).
	 */
	public static function hook() {
		FailSafe::run(
			function () {
				self::refresh( time() );
			}
		);
	}

	/**
	 * Rewrites the option from events, only when it changed.
	 *
	 * @param int $now Unix time.
	 */
	public static function refresh( $now ) {
		$value = Repository::last_verified_by_operator( self::DAYS, $now );
		if ( get_option( Options::SPOOF_GATE, null ) === $value ) {
			return;
		}
		update_option( Options::SPOOF_GATE, $value, true );
	}

	/**
	 * Adds the empty, autoloaded option when missing (reading a missing option costs a query).
	 */
	public static function ensure_option() {
		if ( false === get_option( Options::SPOOF_GATE ) ) {
			add_option( Options::SPOOF_GATE, array(), '', 'yes' );
		}
	}
}
