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

	/**
	 * One GET. Redirects are not followed, and the certificate is not checked (the site talks to itself; many have self-signed ones).
	 *
	 * @param string      $url        URL on this site.
	 * @param array       $headers    Extra request headers.
	 * @param string|null $user_agent User agent; null = WordPress's own.
	 * @return array|\WP_Error
	 */
	public static function get( $url, array $headers = array(), $user_agent = null ) {
		$args = array(
			'timeout'     => 5,
			'redirection' => 0,
			'sslverify'   => false,
			'headers'     => $headers,
		);
		if ( null !== $user_agent ) {
			$args['user-agent'] = $user_agent;
		}
		return wp_remote_get( $url, $args );
	}
}
