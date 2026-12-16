<?php
/**
 * The "count visitors from AI assistants" switch, and the day reports may start from.
 *
 * @package Crawlward
 */

namespace Crawlward\Referrals;

use Crawlward\Cache\SelfTest;
use Crawlward\Data\Days;
use Crawlward\FailSafe;
use Crawlward\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Reports ignore days before since(): while nothing was counted, "0 visitors" would be false.
 */
class Tracking {

	/**
	 * Whether visitors are counted.
	 *
	 * @return bool
	 */
	public static function enabled() {
		return Options::flag( Options::settings(), 'referral_tracking' );
	}

	/**
	 * First site-local day counting can be trusted from; null = no limit.
	 *
	 * @return string|null
	 */
	public static function since() {
		$day = get_option( Options::REFERRALS_SINCE );
		return is_string( $day ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/D', $day ) ? $day : null;
	}

	/**
	 * Makes reports start on a day.
	 *
	 * @param string $day Site-local `Y-m-d`.
	 */
	public static function restart( $day ) {
		update_option( Options::REFERRALS_SINCE, (string) $day, false );
	}

	/**
	 * Operators a registry update made recognisable, with the local day that happened: before it, their visitors were
	 * not counted.
	 *
	 * @return array<string,string>
	 */
	public static function operators_since() {
		$days = get_option( Options::REFERRAL_OPERATORS_SINCE );
		return is_array( $days ) ? array_filter( $days, 'is_string' ) : array();
	}

	/**
	 * Registry data is being replaced: remembers today for operators that had no source until now.
	 *
	 * @param mixed $old_matcher Stored matcher; without sources (first install) nothing is remembered.
	 * @param array $new_matcher New matcher.
	 */
	public static function on_registry_change( $old_matcher, array $new_matcher ) {
		if ( ! isset( $old_matcher['sources'] ) || ! is_array( $old_matcher['sources'] ) ) {
			return;
		}
		$added = array_diff( $new_matcher['sources'], $old_matcher['sources'] );
		if ( array() !== $added ) {
			$today = Days::today( time(), wp_timezone() );
			update_option( Options::REFERRAL_OPERATORS_SINCE, array_merge( self::operators_since(), array_fill_keys( $added, $today ) ), false );
		}
	}

	/**
	 * Settings changed: when counting went from off to on, reports restart today and the check runs soon.
	 *
	 * @param mixed $old_value Previous settings.
	 * @param mixed $new_value New settings.
	 */
	public static function on_settings_update( $old_value, $new_value ) {
		FailSafe::run(
			function () use ( $old_value, $new_value ) {
				$was = Options::flag( Options::merge_settings( $old_value ), 'referral_tracking' );
				$now = Options::flag( Options::merge_settings( $new_value ), 'referral_tracking' );
				if ( ! $was && $now ) {
					self::restart( Days::today( time(), wp_timezone() ) );
					SelfTest::schedule_soon();
				}
			}
		);
	}
}
