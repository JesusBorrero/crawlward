<?php
/**
 * Rules for calls to Crawlward's own services (bot list, usage ping).
 *
 * @package Crawlward
 */

namespace Crawlward\Net;

defined( 'ABSPATH' ) || exit;

/**
 * Outside calls go over HTTPS only, verify the certificate, send no cookies and never follow a redirect: a redirect
 * could hand the request to a host the site owner never chose. Pure: no WordPress functions.
 */
class Outbound {

	/** Arguments merged into every outside call. The user agent is added by the caller (it needs the version). */
	const ARGS = array(
		'redirection' => 0,
		'sslverify'   => true,
		'cookies'     => array(),
	);

	/**
	 * Whether a URL uses https and names a host.
	 *
	 * @param mixed $url URL.
	 * @return bool
	 */
	public static function https_url( $url ) {
		if ( ! is_string( $url ) || 1 === preg_match( '/\s/', $url ) ) {
			return false;
		}
		$parts = parse_url( $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- pure class, also used without WordPress.
		return is_array( $parts ) && isset( $parts['scheme'], $parts['host'] ) && 'https' === strtolower( $parts['scheme'] ) && '' !== $parts['host'];
	}

	/**
	 * The URL of a file next to the given one: the suffix goes on the path, before any query or fragment.
	 *
	 * @param string $url    URL.
	 * @param string $suffix Suffix, e.g. ".sha256".
	 * @return string
	 */
	public static function sibling( $url, $suffix ) {
		$cut = strcspn( $url, '?#' );
		return substr( $url, 0, $cut ) . $suffix . substr( $url, $cut );
	}

	/**
	 * Error for a redirect answer, else null.
	 *
	 * @param int $code HTTP status.
	 * @return string|null
	 */
	public static function redirect_error( $code ) {
		return $code >= 300 && $code < 400 ? 'Redirect refused: HTTP ' . (int) $code : null;
	}
}
