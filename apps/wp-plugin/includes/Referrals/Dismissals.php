<?php
/**
 * Suggestions the owner answered with "Not now".
 *
 * @package Crawlward
 */

namespace Crawlward\Referrals;

use Crawlward\Options;

defined( 'ABSPATH' ) || exit;

/**
 * A company's suggestion stays hidden for DAYS days, then returns only if the numbers still justify it.
 */
class Dismissals {

	const DAYS = 90;

	/**
	 * Companies hidden now.
	 *
	 * @param int $now Unix time.
	 * @return string[]
	 */
	public static function active( $now ) {
		return array_map( 'strval', array_keys( self::times( $now ) ) );
	}

	/**
	 * Hides a company's suggestion from now on, and forgets expired ones.
	 *
	 * @param string $operator_id Company.
	 * @param int    $now         Unix time.
	 * @return bool Whether it was stored.
	 */
	public static function add( $operator_id, $now ) {
		$times = array( $operator_id => (int) $now ) + self::times( $now );
		ksort( $times );
		update_option( Options::DISMISSED, $times, false );
		return get_option( Options::DISMISSED ) === $times;
	}

	/**
	 * Unexpired entries of the stored list.
	 *
	 * @param int $now Unix time.
	 * @return array<string,int>
	 */
	private static function times( $now ) {
		$stored = get_option( Options::DISMISSED );
		return array_filter(
			is_array( $stored ) ? $stored : array(),
			function ( $time ) use ( $now ) {
				return is_int( $time ) && $now - $time < self::DAYS * DAY_IN_SECONDS;
			}
		);
	}
}
