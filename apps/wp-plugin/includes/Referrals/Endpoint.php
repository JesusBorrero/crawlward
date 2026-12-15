<?php
/**
 * Public REST endpoint the page beacon reports to.
 *
 * @package Crawlward
 */

namespace Crawlward\Referrals;

use Crawlward\FailSafe;
use Crawlward\Logging\EventRow;
use Crawlward\Logging\Logger;
use Crawlward\Request;

defined( 'ABSPATH' ) || exit;

/**
 * Anyone can call it, so it accepts only known sources and plausible paths, limits each address, and stores nothing but
 * a daily count.
 */
class Endpoint {

	const REST_NAMESPACE = 'crawlward/v1';
	const ROUTE          = '/referral';

	/** Longest path accepted, in bytes (stored paths are cut to 512). */
	const MAX_PATH = 2048;

	/**
	 * Unix time to use instead of the clock (tests).
	 *
	 * @var int|null
	 */
	public static $now = null;

	/**
	 * Registers the route (rest_api_init).
	 */
	public static function register() {
		FailSafe::run(
			function () {
				register_rest_route(
					self::REST_NAMESPACE,
					self::ROUTE,
					array(
						'methods'             => 'POST',
						'callback'            => array( __CLASS__, 'handle' ),
						'permission_callback' => '__return_true', // Visitors are not logged in; see the checks in count().
					)
				);
			}
		);
	}

	/**
	 * Counts one visit. A failure of ours is still a 204: the visitor can do nothing about it.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function handle( \WP_REST_Request $request ) {
		$error = FailSafe::run(
			function () use ( $request ) {
				return self::count( $request );
			}
		);
		return is_wp_error( $error ) ? $error : new \WP_REST_Response( null, 204 );
	}

	/**
	 * Checks the request and adds the visit.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_Error|null
	 */
	private static function count( \WP_REST_Request $request ) {
		if ( null !== Request::classification() ) {
			Logger::skip(); // Not a page: logging the 204 would count as a page the bot read.
			return null;
		}
		if ( ! Tracking::enabled() ) {
			return null; // Cached pages keep sending for a while.
		}
		if ( ! self::same_site( $request ) ) {
			return self::error( 'crawlward_bad_origin', 'Requests from other sites are not accepted.', 403 );
		}
		$source  = Sources::normalize( $request->get_param( 'source' ) );
		$sources = Sources::all();
		if ( '' === $source || ! isset( $sources[ $source ] ) ) {
			return self::error( 'crawlward_unknown_source', 'Unknown source.', 400 );
		}
		$path = $request->get_param( 'path' );
		if ( ! is_string( $path ) || strlen( $path ) > self::MAX_PATH || ! preg_match( '#^/(?!/)[^\x00-\x1F\x7F]*$#D', $path ) ) {
			return self::error( 'crawlward_bad_path', 'Invalid path.', 400 );
		}
		$now = null === self::$now ? time() : self::$now;
		if ( ! RateLimit::allow( $_SERVER, $now ) ) {
			return self::error( 'crawlward_rate_limited', 'Too many requests.', 429 );
		}
		Counter::add( $sources[ $source ], EventRow::path( $path ), $now );
		return null;
	}

	/**
	 * Whether the request comes from a page of this site, as far as the Origin header tells. Browsers leave it out or
	 * send "null" in some privacy setups; those pass.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return bool
	 */
	private static function same_site( \WP_REST_Request $request ) {
		$origin = $request->get_header( 'origin' );
		if ( ! is_string( $origin ) || '' === $origin || 'null' === $origin ) {
			return true;
		}
		$host = strtolower( (string) wp_parse_url( $origin, PHP_URL_HOST ) );
		$own  = array(
			strtolower( (string) wp_parse_url( 'http://' . $request->get_header( 'host' ), PHP_URL_HOST ) ),
			strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ),
		);
		return '' !== $host && in_array( $host, $own, true );
	}

	/**
	 * Error response. English only: no person reads it.
	 *
	 * @param string $code    Code.
	 * @param string $message Message.
	 * @param int    $status  HTTP status.
	 * @return \WP_Error
	 */
	private static function error( $code, $message, $status ) {
		return new \WP_Error( $code, $message, array( 'status' => $status ) );
	}
}
