<?php
/**
 * Answers /llms.txt when WordPress would otherwise return "not found".
 *
 * @package Crawlward
 */

namespace Crawlward\Llms;

use Crawlward\FailSafe;
use Crawlward\Options;
use Crawlward\Policy\Enforcer;

defined( 'ABSPATH' ) || exit;

/**
 * Registered only for the /llms.txt path.
 */
class Server {

	/**
	 * Late, so login walls and private-site plugins on template_redirect run first.
	 */
	const SERVE_PRIORITY = 1000;

	/**
	 * Sends the response: fn( int $status, array $headers, string $body ): bool (false = could not send). Null = default.
	 *
	 * @var callable|null
	 */
	public static $responder = null;

	/**
	 * Ends the request after the file was sent. Null = exit.
	 *
	 * @var callable|null
	 */
	public static $terminator = null;

	/**
	 * Hooks the fallback in, only for the /llms.txt path.
	 *
	 * @param array $server $_SERVER-shaped array.
	 */
	public static function register( array $server ) {
		if ( self::matches( $server ) ) {
			add_action( 'template_redirect', array( __CLASS__, 'prepare' ), 1 );
			add_action( 'template_redirect', array( __CLASS__, 'maybe_serve' ), self::SERVE_PRIORITY );
		}
	}

	/**
	 * With the switch on, stops redirect_canonical (priority 10) from redirecting /llms.txt to a similarly named post.
	 */
	public static function prepare() {
		FailSafe::run(
			function () {
				if ( Options::flag( Options::settings(), 'llms_txt' ) ) {
					remove_action( 'template_redirect', 'redirect_canonical' );
				}
			}
		);
	}

	/**
	 * Sends llms.txt when WordPress found nothing, the switch is on, we can serve and no other generator is active.
	 */
	public static function maybe_serve() {
		FailSafe::run( array( __CLASS__, 'serve' ) );
	}

	/**
	 * Body of maybe_serve(), outside the fail-safe.
	 */
	public static function serve() {
		if ( ! is_404() || ! Options::flag( Options::settings(), 'llms_txt' ) || 'virtual' !== Status::mode() || array() !== Status::conflicts() ) {
			return;
		}
		$body = Content::get();
		if ( '' === $body ) {
			return;
		}
		$headers = array(
			'Content-Type' => 'text/plain; charset=utf-8',
			'X-Crawlward'  => 'llms',
			'X-Robots-Tag' => 'noindex',
		);
		$send    = null === self::$responder ? array( Enforcer::class, 'respond' ) : self::$responder;
		if ( true !== call_user_func( $send, 200, $headers, $body ) ) {
			return;
		}
		if ( null === self::$terminator ) {
			exit;
		}
		call_user_func( self::$terminator );
	}

	/**
	 * Restores the default responder and terminator (tests).
	 */
	public static function reset() {
		self::$responder  = null;
		self::$terminator = null;
	}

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
