<?php
/**
 * Requests from the site to itself.
 *
 * @package Crawlward
 */

namespace Crawlward\Net;

defined( 'ABSPATH' ) || exit;

/**
 * Shared by the llms.txt check and the coverage self-test.
 */
class Loopback {

	const ARGS = array(
		'timeout'     => 5,
		'redirection' => 0,
		'sslverify'   => false, // Only ever this site's own home_url()/rest_url(): local certificates are often self-signed.
	);

	/**
	 * One GET. Redirects are not followed, and the certificate is not checked (the site talks to itself; many have self-signed ones).
	 *
	 * @param string      $url        URL on this site.
	 * @param array       $headers    Extra request headers.
	 * @param string|null $user_agent User agent; null = WordPress's own.
	 * @return array|\WP_Error
	 */
	public static function get( $url, array $headers = array(), $user_agent = null ) {
		$args = self::ARGS + array( 'headers' => $headers );
		if ( null !== $user_agent ) {
			$args['user-agent'] = $user_agent;
		}
		return wp_remote_get( $url, $args );
	}

	/**
	 * One form POST, under the same rules.
	 *
	 * @param string $url  URL on this site.
	 * @param array  $body Form fields.
	 * @return array|\WP_Error
	 */
	public static function post( $url, array $body ) {
		return wp_remote_post( $url, self::ARGS + array( 'body' => $body ) );
	}
}
