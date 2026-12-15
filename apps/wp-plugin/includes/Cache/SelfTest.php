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
