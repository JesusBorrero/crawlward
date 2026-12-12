<?php
/**
 * Raw event retention.
 *
 * @package Crawlward
 */

namespace Crawlward\Data;

defined( 'ABSPATH' ) || exit;

/**
 * Retention setting and purge.
 */
class Retention {

	const MIN_DAYS     = 7;
	const MAX_DAYS     = 90;
	const DEFAULT_DAYS = 30;

	/**
	 * `retention_days` clamped to 7–90; anything non-numeric gives 30.
	 *
	 * @param mixed $settings Settings array.
	 * @return int
	 */
	public static function days( $settings ) {
		if ( ! is_array( $settings ) || ! isset( $settings['retention_days'] ) || ! is_numeric( $settings['retention_days'] ) ) {
			return self::DEFAULT_DAYS;
		}
		return max( self::MIN_DAYS, min( self::MAX_DAYS, (int) $settings['retention_days'] ) );
	}
}
