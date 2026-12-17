<?php
/**
 * Posts the usage report. Only ever from cron.
 *
 * @package Crawlward
 */

namespace Crawlward\Ping;

defined( 'ABSPATH' ) || exit;

/**
 * Nothing but the report: no cookies, no redirects followed, a generic User-Agent.
 */
class Sender {

	const TIMEOUT = 10;

	/**
	 * Tests only: replaces CRAWLWARD_PING_URL.
	 *
	 * @var string|null
	 */
	public static $url_override = null;

	/**
	 * Where reports go.
	 *
	 * @return string
	 */
	public static function url() {
		return null !== self::$url_override ? self::$url_override : (string) CRAWLWARD_PING_URL;
	}

	/**
	 * Sends one report.
	 *
	 * @param array $payload Report (Payload::build).
	 * @return string|null Null when it was accepted, else a short reason.
	 */
	public static function send( array $payload ) {
		$response = wp_remote_post(
			self::url(),
			array(
				'user-agent'  => 'Crawlward/' . CRAWLWARD_VERSION,
				'timeout'     => self::TIMEOUT,
				'redirection' => 0,
				'cookies'     => array(),
				'headers'     => array( 'Content-Type' => 'application/json' ),
				'body'        => wp_json_encode( $payload ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response->get_error_message();
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		return $code >= 200 && $code < 300 ? null : 'HTTP ' . $code;
	}
}
