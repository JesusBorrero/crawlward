<?php
/**
 * The usage ping: exactly what would be sent, and what happened last.
 *
 * @package Crawlward
 */

namespace Crawlward\Rest;

use Crawlward\Options;
use Crawlward\Ping\Payload;
use Crawlward\Ping\State;
use Crawlward\Ping\Weekly;

defined( 'ABSPATH' ) || exit;

/**
 * Switching it on and off belongs to the settings.
 */
class UsagePing {

	/**
	 * Registers the route.
	 */
	public static function register() {
		Api::route( '/usage-ping', \WP_REST_Server::READABLE, array( __CLASS__, 'status' ) );
	}

	/**
	 * While on: the report the site would send next, with its real ID. While off: the same report with an example ID that
	 * is not stored, so it can be seen before deciding.
	 *
	 * @return array{on: bool, payload: ?array, example: bool, error: ?string, last: ?array, next: ?int}
	 */
	public static function status() {
		$on   = Weekly::enabled( Options::settings() );
		$id   = $on ? State::renew() : null;
		$next = $on ? wp_next_scheduled( Weekly::HOOK ) : false;
		return array(
			'on'      => $on,
			'payload' => Payload::collect( Api::now(), null === $id ? wp_generate_uuid4() : $id ),
			'example' => null === $id,
			'error'   => $on && null === $id ? 'id_not_stored' : null, // On, yet the site's number could not be saved.
			'last'    => $on ? State::get()['last'] : null,
			'next'    => false === $next ? null : $next,
		);
	}
}
