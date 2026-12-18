<?php
/**
 * Weekly email: where it goes, what happened last, and a test.
 *
 * @package Crawlward
 */

namespace Crawlward\Rest;

use Crawlward\Email\State;
use Crawlward\Email\Weekly;

defined( 'ABSPATH' ) || exit;

/**
 * Switching it on and off belongs to the settings.
 */
class Email {

	/**
	 * Registers the routes.
	 */
	public static function register() {
		Api::route( '/email', \WP_REST_Server::READABLE, array( __CLASS__, 'status' ) );
		Api::route( '/email/test', \WP_REST_Server::EDITABLE, array( __CLASS__, 'test' ) );
	}

	/**
	 * Recipient, last result and the next one planned.
	 *
	 * @return array{to: string, last: ?array, next: ?int}
	 */
	public static function status() {
		$next = wp_next_scheduled( Weekly::HOOK );
		return array(
			'to'   => (string) get_option( 'admin_email' ),
			'last' => State::get()['last'],
			'next' => false === $next ? null : $next,
		);
	}

	/**
	 * Sends a test now. That WordPress refused it is an answer, not an error of this request.
	 *
	 * @return array
	 */
	public static function test() {
		$ok = Weekly::test( Api::now() );
		Api::saved(); // The email has gone: if the answer fails now, "try again" would send a second one.
		return self::status() + array( 'ok' => $ok );
	}
}
