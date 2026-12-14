<?php
/**
 * Answers /llms.txt when WordPress would otherwise return "not found".
 *
 * @package Crawlward
 */

namespace Crawlward\Llms;

defined( 'ABSPATH' ) || exit;

/**
 * Registered only for the /llms.txt path.
 */
class Server {

	/**
	 * Whether the request path is exactly /llms.txt (query string ignored, absolute form accepted).
	 *
	 * @param array $server $_SERVER-shaped array.
	 * @return bool
	 */
	public static function matches( array $server ) {
		if ( ! isset( $server['REQUEST_URI'] ) || ! is_string( $server['REQUEST_URI'] ) ) {
			return false;
		}
		$uri   = (string) preg_replace( '#^[a-z][a-z0-9+.-]*://[^/]*#i', '', $server['REQUEST_URI'] );
		$parts = explode( '?', $uri, 2 );
		return '/llms.txt' === $parts[0];
	}
}
