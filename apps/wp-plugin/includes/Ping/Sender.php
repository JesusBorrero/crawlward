<?php
/**
 * Posts the usage report. Only ever from cron.
 *
 * @package Crawlward
 */

namespace Crawlward\Ping;

use Crawlward\Net\Outbound;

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
		$url = self::url();
		if ( ! Outbound::https_url( $url ) ) {
			return 'Ping URL must be https: ' . $url;
		}
		$response = wp_remote_post(
			$url,
			array_merge(
				Outbound::ARGS,
				array(
					'user-agent' => 'Crawlward/' . CRAWLWARD_VERSION,
					'timeout'    => self::TIMEOUT,
					'headers'    => array( 'Content-Type' => 'application/json' ),
					'body'       => wp_json_encode( $payload ),
				)
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response->get_error_message();
		}
		$code     = (int) wp_remote_retrieve_response_code( $response );
		$redirect = Outbound::redirect_error( $code );
		if ( null !== $redirect ) {
			return $redirect;
		}
		return $code >= 200 && $code < 300 ? null : 'HTTP ' . $code;
	}
}
