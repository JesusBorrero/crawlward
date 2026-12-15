<?php
/**
 * Coverage self-test: do bot visits reach WordPress, or does a page cache answer them?
 *
 * @package Crawlward
 */

namespace Crawlward\Cache;

defined( 'ABSPATH' ) || exit;

/**
 * The site requests its own pages as a bot with a fresh random value that only a live response can echo.
 */
class SelfTest {

	const BOT_ID       = 'crawlward-selftest';
	const OPTION       = 'crawlward_selftest';
	const NONCE        = 'crawlward_selftest_nonce';
	const HOOK         = 'crawlward_selftest';
	const ONCE_HOOK    = 'crawlward_selftest_once';
	const LOCK         = 'crawlward_selftest_lock';
	const PROBE_HEADER = 'X-Crawlward-Probe';

	/**
	 * Tests only: receives the X-Crawlward value instead of header().
	 *
	 * @var callable|null
	 */
	public static $sender = null;

	/**
	 * Answers a self-test request: echoes its probe when it belongs to the running test.
	 *
	 * @param array $server $_SERVER-shaped array.
	 */
	public static function respond( array $server ) {
		$value = self::echo_value( $server );
		if ( null === $value ) {
			return;
		}
		if ( null !== self::$sender ) {
			call_user_func( self::$sender, $value );
		} elseif ( ! headers_sent() ) {
			header( 'X-Crawlward: ' . $value );
		}
	}

	/**
	 * The header value for a request whose probe equals the stored, unexpired nonce; anything else gets nothing.
	 *
	 * @param array $server $_SERVER-shaped array.
	 * @return string|null
	 */
	public static function echo_value( array $server ) {
		$probe = isset( $server['HTTP_X_CRAWLWARD_PROBE'] ) ? $server['HTTP_X_CRAWLWARD_PROBE'] : null;
		if ( ! is_string( $probe ) || 1 !== preg_match( '/^[0-9a-f]{32}$/D', $probe ) ) {
			return null;
		}
		$stored = get_option( self::NONCE );
		if ( ! is_array( $stored ) || ! isset( $stored['nonce'], $stored['expires'] ) || ! is_string( $stored['nonce'] ) || $stored['expires'] < time() || ! hash_equals( $stored['nonce'], $probe ) ) {
			return null;
		}
		return 'selftest ' . $probe;
	}

	/**
	 * Pure: verdict for one response.
	 *
	 * @param int         $http   Status code.
	 * @param string|null $header X-Crawlward response header.
	 * @param string      $nonce  Value sent with this request.
	 * @param bool        $failed Whether the request itself failed.
	 * @return array{result: string, reason: ?string}
	 */
	public static function judge( $http, $header, $nonce, $failed ) {
		if ( $failed ) {
			return self::verdict( 'error', 'unreachable' );
		}
		if ( $http >= 300 && $http < 400 ) {
			return self::verdict( 'error', 'redirect' );
		}
		if ( $http < 200 || $http >= 300 ) {
			return self::verdict( 'error', 'http_' . $http );
		}
		return self::verdict( 'selftest ' . $nonce === $header ? 'ok' : 'cached' );
	}

	/**
	 * Pure: overall result. One cached answer is enough for "cached"; errors count only when nothing else is known.
	 *
	 * @param string[] $results Result of every request.
	 * @return string ok, cached, error or unknown.
	 */
	public static function reduce( array $results ) {
		foreach ( array( 'cached', 'ok', 'error' ) as $result ) {
			if ( in_array( $result, $results, true ) ) {
				return $result;
			}
		}
		return 'unknown';
	}

	/**
	 * Shape of one verdict.
	 *
	 * @param string      $result Result.
	 * @param string|null $reason Error reason.
	 * @return array{result: string, reason: ?string}
	 */
	private static function verdict( $result, $reason = null ) {
		return array(
			'result' => $result,
			'reason' => $reason,
		);
	}
}
