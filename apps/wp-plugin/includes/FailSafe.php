<?php
/**
 * "Never break a page": failures fall through to a safe default.
 *
 * @package Crawlward
 */

namespace Crawlward;

defined( 'ABSPATH' ) || exit;

/**
 * Runs code so that any Throwable becomes a fallback value instead of an error.
 */
class FailSafe {

	/**
	 * Returns `$callback()`, or `$fallback` if it throws. Nothing is re-thrown; with WP_DEBUG one line is logged.
	 *
	 * @param callable $callback Code to run.
	 * @param mixed    $fallback Value returned on failure.
	 * @return mixed
	 */
	public static function run( callable $callback, $fallback = null ) {
		try {
			return $callback();
		} catch ( \Throwable $e ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- debug-only diagnostics.
				error_log( '[crawlward] ' . get_class( $e ) . ': ' . $e->getMessage() );
			}
			return $fallback;
		}
	}
}
