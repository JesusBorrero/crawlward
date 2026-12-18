<?php
/**
 * Coverage self-test: do bot visits reach WordPress, or does a page cache answer them?
 *
 * @package Crawlward
 */

namespace Crawlward\Cache;

use Crawlward\FailSafe;
use Crawlward\Net\Loopback;
use Crawlward\Options;
use Crawlward\Registry\Index;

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

	/** Seconds a run may hold the lock, and a nonce stays valid. */
	const LOCK_TTL  = 120;
	const NONCE_TTL = 60;

	/** Response headers worth keeping: they show which cache answered. */
	const CACHE_HEADERS = array( 'age', 'cf-apo-via', 'cf-cache-status', 'x-cache', 'x-cache-group', 'x-cacheable', 'x-kinsta-cache', 'x-litespeed-cache', 'x-proxy-cache', 'x-varnish', 'x-wp-super-cache', 'x-wpe-request-id', 'wp-super-cache' );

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
	 * Requests the home page and the newest post twice each and stores the outcome. Twice, because a cache may store
	 * the first answer and only serve it to the second visit. Does nothing while another run is in progress.
	 *
	 * @param int|null $now Unix time.
	 * @return array{result: string, time: ?int, pages: array[], hosts: string[]}
	 */
	public static function run( $now = null ) {
		if ( false !== get_transient( self::LOCK ) ) {
			return array( 'result' => 'busy' ) + self::result(); // An older result would pass for the answer to this test.
		}
		if ( array() === Index::read()['bots'] ) {
			// Without the bot list our own visit is not recognised, and every page would look cached.
			return array( 'result' => 'registry_missing' ) + self::result();
		}
		set_transient( self::LOCK, 1, self::LOCK_TTL );
		try {
			$pages    = array();
			$verdicts = array();
			$headers  = array();
			foreach ( self::urls() as $url ) {
				$page     = self::test_page( $url );
				$pages[]  = $page;
				$verdicts = array_merge( $verdicts, array_column( $page['results'], 'result' ) );
				$headers += $page['cache_headers'];
			}
			$run = array(
				'result' => self::reduce( $verdicts ),
				'time'   => null === $now ? time() : (int) $now,
				'pages'  => $pages,
				'hosts'  => Hosts::detect( Hosts::signals( $headers ) ),
			);
			update_option( self::OPTION, $run, false );
			return $run;
		} finally {
			delete_option( self::NONCE );
			delete_transient( self::LOCK );
		}
	}

	/**
	 * Last stored run; result "unknown" before the first one.
	 *
	 * @return array{result: string, time: ?int, pages: array[], hosts: string[]}
	 */
	public static function result() {
		$stored = get_option( self::OPTION );
		$list   = function ( $key ) use ( $stored ) {
			return isset( $stored[ $key ] ) && is_array( $stored[ $key ] ) ? $stored[ $key ] : array();
		};
		return array(
			'result' => isset( $stored['result'] ) && self::is_result( $stored['result'] ) ? $stored['result'] : 'unknown',
			'time'   => isset( $stored['time'] ) ? Options::time( $stored['time'] ) : null,
			'pages'  => array_values( array_filter( $list( 'pages' ), array( __CLASS__, 'is_page' ) ) ),
			'hosts'  => array_values( array_filter( $list( 'hosts' ), 'is_string' ) ),
		);
	}

	/**
	 * Whether a value is a result of reduce().
	 *
	 * @param mixed $value Stored value.
	 * @return bool
	 */
	private static function is_result( $value ) {
		return in_array( $value, array( 'ok', 'cached', 'error', 'unknown' ), true );
	}

	/**
	 * Whether a stored page has the shape test_page() gives it.
	 *
	 * @param mixed $page Stored value.
	 * @return bool
	 */
	private static function is_page( $page ) {
		if ( ! isset( $page['url'], $page['results'], $page['cache_headers'] ) || ! is_string( $page['url'] ) || ! is_array( $page['results'] ) || ! is_array( $page['cache_headers'] ) ) {
			return false;
		}
		foreach ( $page['results'] as $visit ) {
			if ( ! is_array( $visit ) || ! isset( $visit['result'], $visit['http'] ) || ! self::is_result( $visit['result'] ) || ! is_int( $visit['http'] )
				|| ! array_key_exists( 'reason', $visit ) || ! ( null === $visit['reason'] || is_string( $visit['reason'] ) ) ) {
				return false;
			}
		}
		return count( array_filter( $page['cache_headers'], 'is_string' ) ) === count( $page['cache_headers'] );
	}

	/**
	 * Cron callback.
	 */
	public static function hook() {
		FailSafe::run( array( __CLASS__, 'run' ) );
	}

	/**
	 * Schedules one run in the background shortly, unless one is already waiting.
	 */
	public static function schedule_soon() {
		if ( false === wp_next_scheduled( self::ONCE_HOOK ) ) {
			wp_schedule_single_event( time() + 30, self::ONCE_HOOK );
		}
	}

	/**
	 * Pages to test: the home page and the newest published post anyone can read.
	 *
	 * @return string[]
	 */
	private static function urls() {
		$urls  = array( home_url( '/' ) );
		$posts = get_posts(
			array(
				'post_type'        => 'post',
				'post_status'      => 'publish',
				'numberposts'      => 1,
				'orderby'          => 'date',
				'order'            => 'DESC',
				'has_password'     => false,
				'suppress_filters' => false,
			)
		);
		if ( array() !== $posts ) {
			$link = get_permalink( $posts[0] );
			// Filters can point a post elsewhere; the request skips certificate checks, so it goes to this site only.
			if ( is_string( $link ) && self::origin( $link ) === self::origin( $urls[0] ) && null !== self::origin( $link ) ) {
				$urls[] = $link;
			}
		}
		return $urls;
	}

	/**
	 * Scheme, host and port of a URL ("https://example.com:443"), or null for anything but http(s).
	 *
	 * @param string $url URL.
	 * @return string|null
	 */
	private static function origin( $url ) {
		$parts  = wp_parse_url( $url );
		$scheme = isset( $parts['scheme'] ) ? strtolower( $parts['scheme'] ) : '';
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) || empty( $parts['host'] ) ) {
			return null;
		}
		$port = isset( $parts['port'] ) ? (int) $parts['port'] : ( 'https' === $scheme ? 443 : 80 );
		return $scheme . '://' . strtolower( $parts['host'] ) . ':' . $port;
	}

	/**
	 * Two visits to one page, each with its own nonce.
	 *
	 * @param string $url URL.
	 * @return array{url: string, results: array[], cache_headers: array<string,string>}
	 */
	private static function test_page( $url ) {
		$results = array();
		$headers = array();
		for ( $i = 0; $i < 2; $i++ ) {
			$nonce = bin2hex( random_bytes( 16 ) );
			update_option(
				self::NONCE,
				array(
					'nonce'   => $nonce,
					'expires' => time() + self::NONCE_TTL,
				),
				false
			);
			$response  = Loopback::get( $url, array( self::PROBE_HEADER => $nonce ), 'Crawlward-SelfTest/' . CRAWLWARD_VERSION );
			$failed    = is_wp_error( $response );
			$http      = $failed ? 0 : (int) wp_remote_retrieve_response_code( $response );
			$echo      = $failed ? '' : wp_remote_retrieve_header( $response, 'x-crawlward' );
			$results[] = self::judge( $http, is_string( $echo ) && '' !== $echo ? $echo : null, $nonce, $failed ) + array( 'http' => $http );
			foreach ( $failed ? array() : self::CACHE_HEADERS as $name ) {
				$value = wp_remote_retrieve_header( $response, $name );
				if ( is_string( $value ) && '' !== $value ) {
					$headers[ $name ] = substr( $value, 0, 100 );
				}
			}
		}
		ksort( $headers );
		return array(
			'url'           => $url,
			'results'       => $results,
			'cache_headers' => $headers,
		);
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
