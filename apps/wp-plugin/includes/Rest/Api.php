<?php
/**
 * Admin REST API: registration, permission and failures of every route.
 *
 * @package Crawlward
 */

namespace Crawlward\Rest;

use Crawlward\Data\Repository;
use Crawlward\FailSafe;
use Crawlward\Referrals\Endpoint;

defined( 'ABSPATH' ) || exit;

/**
 * Administrators only. WordPress checks the nonce of a cookie login; response shapes are the schemas in
 * packages/shared/src/admin.ts.
 */
class Api {

	/** Classes with a static register(). */
	const CONTROLLERS = array( Settings::class, Email::class, UsagePing::class, Rules::class, Health::class, Stats::class, Suggestions::class, Export::class );

	/**
	 * Unix time to use instead of the clock (tests).
	 *
	 * @var int|null
	 */
	public static $now = null;

	/**
	 * Whether the current request has already changed something.
	 *
	 * @var bool
	 */
	private static $saved = false;

	/**
	 * Registers all routes (rest_api_init). One failing group does not take down the others or other plugins' routes.
	 */
	public static function register() {
		foreach ( self::CONTROLLERS as $controller ) {
			FailSafe::run( array( $controller, 'register' ) );
		}
	}

	/**
	 * Registers one route with the permission check and the failure guard.
	 *
	 * @param string   $path       Path below the namespace.
	 * @param string   $methods    HTTP methods.
	 * @param callable $handler    Gets the WP_REST_Request; returns the body, a response or a WP_Error.
	 * @param bool     $needs_data Whether a failed read of our tables makes the answer meaningless.
	 */
	public static function route( $path, $methods, callable $handler, $needs_data = false ) {
		register_rest_route(
			Endpoint::REST_NAMESPACE,
			$path,
			array(
				'methods'             => $methods,
				'permission_callback' => array( __CLASS__, 'allowed' ),
				'callback'            => function ( $request ) use ( $handler, $needs_data ) {
					return self::guard( $handler, $request, $needs_data );
				},
			)
		);
	}

	/**
	 * Who may use the admin API.
	 *
	 * @return bool
	 */
	public static function allowed() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Current Unix time.
	 *
	 * @return int
	 */
	public static function now() {
		return null === self::$now ? time() : self::$now;
	}

	/**
	 * An error response.
	 *
	 * @param string $code    Stable code the screens act on.
	 * @param string $message Translated sentence.
	 * @param int    $status  HTTP status.
	 * @param array  $data    More data.
	 * @return \WP_Error
	 */
	public static function error( $code, $message, $status, array $data = array() ) {
		return new \WP_Error( $code, $message, array( 'status' => $status ) + $data );
	}

	/**
	 * The answer to input that does not have the expected form. Nothing was changed.
	 *
	 * @return \WP_Error
	 */
	public static function invalid_input() {
		return self::error( 'crawlward_invalid_input', __( 'The request was not valid. Nothing was changed.', 'crawlward' ), 400 );
	}

	/**
	 * Handlers call this once their change is stored: if the answer fails after that, it must not say "try again".
	 */
	public static function saved() {
		self::$saved = true;
	}

	/**
	 * Runs a handler; an exception or a failed read becomes an error without internal details.
	 *
	 * @param callable         $handler    Handler.
	 * @param \WP_REST_Request $request    Request.
	 * @param bool             $needs_data See route().
	 * @return mixed
	 */
	private static function guard( callable $handler, $request, $needs_data ) {
		Repository::forget_failures();
		self::$saved = false;
		$result      = FailSafe::run(
			function () use ( $handler, $request ) {
				return $handler( $request );
			}
		);
		$unread      = $needs_data && Repository::failed();
		if ( self::$saved && ( null === $result || $unread ) ) {
			return self::error( 'crawlward_saved', __( 'Your change was saved, but the new state could not be shown. Please reload the page.', 'crawlward' ), 500 );
		}
		if ( $unread ) { // Before any other error: "not found" may only mean "not read".
			return self::error( 'crawlward_database', __( 'The visit data could not be read from the database.', 'crawlward' ), 500 );
		}
		if ( null === $result ) {
			return self::error( 'crawlward_internal', __( 'Something went wrong in Crawlward. Please try again.', 'crawlward' ), 500 );
		}
		return $result;
	}
}
