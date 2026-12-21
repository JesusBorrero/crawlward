<?php
/**
 * Sends the 403 at plugin load (SPEC §4.3 enforcement step 2).
 *
 * @package Crawlward
 */

namespace Crawlward\Policy;

use Crawlward\Cache\SelfTest;
use Crawlward\Detection\Verifier;
use Crawlward\Options;
use Crawlward\Request;

defined( 'ABSPATH' ) || exit;

/**
 * Reads only autoloaded options and the registry index the classifier already loaded: no query on a bot request.
 */
class Enforcer {

	/**
	 * Sends the response: fn( int $status, array $headers, string $body ): bool (false = could not send). Null = default.
	 *
	 * @var callable|null
	 */
	public static $responder = null;

	/**
	 * Ends the request after a 403. Null = exit.
	 *
	 * @var callable|null
	 */
	public static $terminator = null;

	/**
	 * Blocks the classified request when the policy says so and blocking is switched on.
	 *
	 * @param array $server $_SERVER-shaped array.
	 */
	public static function enforce( array $server ) {
		$c = Request::classification();
		if ( null === $c || SelfTest::BOT_ID === $c->bot_id || ! Options::enforcing( Options::settings() ) || self::is_robots_request( $server ) ) {
			return;
		}
		$now      = isset( $server['REQUEST_TIME'] ) && is_numeric( $server['REQUEST_TIME'] ) ? (int) $server['REQUEST_TIME'] : time();
		$decision = Evaluator::decide(
			Policy::effective( get_option( Options::POLICY ) ),
			$c->bot_id,
			$c->category,
			$c->operator_id,
			$c->verification,
			// Only a spoofed visit needs the gate: verified bots never read it (no query if the option is missing).
			Verifier::SPOOFED === $c->verification ? get_option( Options::SPOOF_GATE, array() ) : array(),
			$now
		);
		if ( ! $decision['block'] ) {
			return;
		}
		$home    = home_url( '/' );
		$body    = BlockPage::body( $decision['reason'], $c->category, self::bot_name( $c->bot_id ), BlockPage::site_name( (string) get_option( 'blogname' ), $home ), $home );
		$headers = array_merge(
			wp_get_nocache_headers(),
			array(
				// WordPress 6.4 leaves out no-store and private; no cache may keep a 403 and show it to people.
				'Cache-Control' => 'no-cache, must-revalidate, max-age=0, no-store, private',
				'Content-Type'  => 'text/plain; charset=utf-8',
				'X-Crawlward'   => 'blocked',
				'X-Robots-Tag'  => 'noindex',
			)
		);
		$send    = null === self::$responder ? array( __CLASS__, 'respond' ) : self::$responder;
		if ( true !== call_user_func( $send, 403, $headers, $body ) ) {
			return;
		}
		Request::set_action( Request::BLOCKED );
		if ( null === self::$terminator ) {
			exit;
		}
		call_user_func( self::$terminator );
	}

	/**
	 * Whether the request is for robots.txt (a blocked bot must be able to read its Disallow).
	 *
	 * @param array $server $_SERVER-shaped array.
	 * @return bool
	 */
	public static function is_robots_request( array $server ) {
		$uri   = isset( $server['REQUEST_URI'] ) && is_string( $server['REQUEST_URI'] ) ? $server['REQUEST_URI'] : '/';
		$uri   = (string) preg_replace( '#^[a-z][a-z0-9+.-]*://[^/]*#i', '', $uri );
		$parts = explode( '?', $uri, 2 );
		// WordPress also serves robots.txt for "/robots.txt/" and "/robots%2Etxt".
		if ( '/robots.txt' === rtrim( rawurldecode( $parts[0] ), '/' ) ) {
			return true;
		}
		// ?robots=1 is WordPress's own robots.txt query, honoured only by the front controller (REST answers first).
		if ( ! isset( $parts[1] ) || ! in_array( $parts[0], array( '/', '/index.php' ), true ) ) {
			return false;
		}
		parse_str( $parts[1], $query );
		return isset( $query['robots'] ) && '1' === $query['robots'] && ! isset( $query['rest_route'] );
	}

	/**
	 * Restores the default responder and terminator (tests).
	 */
	public static function reset() {
		self::$responder  = null;
		self::$terminator = null;
	}

	/**
	 * Default responder.
	 *
	 * @param int    $status  HTTP status.
	 * @param array  $headers Header name => value (false removes the header).
	 * @param string $body    Plain-text body.
	 * @return bool
	 */
	public static function respond( $status, array $headers, $body ) {
		if ( headers_sent() ) {
			return false;
		}
		status_header( $status );
		foreach ( $headers as $name => $value ) {
			if ( false === $value ) {
				header_remove( $name );
			} else {
				header( $name . ': ' . $value );
			}
		}
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- text/plain response, not HTML.
		return true;
	}

	/**
	 * Display name from the registry index (already loaded by the classifier), else the bot id.
	 *
	 * @param string $bot_id Registry bot id.
	 * @return string
	 */
	private static function bot_name( $bot_id ) {
		$index = get_option( Options::REGISTRY_INDEX );
		return isset( $index['bots'][ $bot_id ]['name'] ) && is_string( $index['bots'][ $bot_id ]['name'] ) ? $index['bots'][ $bot_id ]['name'] : $bot_id;
	}
}
