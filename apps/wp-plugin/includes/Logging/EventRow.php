<?php
/**
 * Builds one `events` row from a classified request (pure).
 *
 * @package Crawlward
 */

namespace Crawlward\Logging;

use Crawlward\Detection\Classification;

defined( 'ABSPATH' ) || exit;

/**
 * Path rules, IP truncation and field mapping. No WordPress calls.
 */
class EventRow {

	/** WordPress content query parameters kept in the path, in this order (Plain permalinks). */
	const KEPT_PARAMS = array( 'p', 'page_id', 'cat', 'tag', 'author', 'm', 'year', 'monthnum', 'day', 'paged', 'page', 'post_type', 'attachment_id', 'name', 'pagename', 'feed' );

	/** Longest kept parameter value, in bytes. */
	const MAX_PARAM_LENGTH = 64;

	/** Longest stored path, in bytes; the path is ASCII, so also characters (events.path is varchar(512)). */
	const MAX_PATH_LENGTH = 512;

	/**
	 * Row for the events table.
	 *
	 * @param Classification $c      Classification of the request.
	 * @param int            $action 0 allowed, 1 blocked.
	 * @param array          $server $_SERVER-shaped array.
	 * @param mixed          $status Result of http_response_code(); non-int means unknown (0).
	 * @param int            $now    Unix time of the request.
	 * @return array
	 */
	public static function build( Classification $c, $action, array $server, $status, $now ) {
		return array(
			'ts'           => gmdate( 'Y-m-d H:i:s', (int) $now ),
			'bot_id'       => $c->bot_id,
			'operator_id'  => $c->operator_id,
			'category'     => $c->category,
			'verification' => (int) $c->verification,
			'action'       => (int) $action,
			'path'         => self::path( isset( $server['REQUEST_URI'] ) ? $server['REQUEST_URI'] : null ),
			'status'       => is_int( $status ) ? $status : 0,
			'ip_trunc'     => self::truncate_ip( $c->ip ),
			'behind_proxy' => $c->behind_proxy ? 1 : 0,
		);
	}

	/**
	 * Path without query string, except WordPress content parameters; ASCII (other bytes percent-encoded), at most 512 bytes.
	 *
	 * @param mixed $request_uri REQUEST_URI.
	 * @return string
	 */
	public static function path( $request_uri ) {
		$uri = is_string( $request_uri ) ? $request_uri : '';
		$uri = (string) preg_replace( '#^[a-z][a-z0-9+.-]*://[^/?\#]*#i', '', $uri );

		$hash = strpos( $uri, '#' );
		if ( false !== $hash ) {
			$uri = substr( $uri, 0, $hash );
		}
		$query = '';
		$mark  = strpos( $uri, '?' );
		if ( false !== $mark ) {
			$query = substr( $uri, $mark + 1 );
			$uri   = substr( $uri, 0, $mark );
		}
		$path = '' === $uri ? '/' : $uri;

		$kept = self::kept_params( $query );
		if ( $kept ) {
			$path .= '?' . implode( '&', $kept );
		}
		return self::cut( self::ascii( $path ), self::MAX_PATH_LENGTH );
	}

	/**
	 * Packed binary network address: IPv4 /24, IPv6 /48. Null for no or invalid IP.
	 *
	 * @param string|null $ip Client IP.
	 * @return string|null
	 */
	public static function truncate_ip( $ip ) {
		if ( ! is_string( $ip ) || false === filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return null;
		}
		$packed = inet_pton( $ip );
		if ( false === $packed ) {
			return null;
		}
		if ( 16 === strlen( $packed ) && str_repeat( "\0", 10 ) . "\xff\xff" === substr( $packed, 0, 12 ) ) {
			$packed = substr( $packed, 12 ); // IPv4-mapped IPv6 (::ffff:a.b.c.d) is the IPv4 address.
		}
		$keep = 4 === strlen( $packed ) ? 3 : 6;
		return substr( $packed, 0, $keep ) . str_repeat( "\0", strlen( $packed ) - $keep );
	}

	/**
	 * `key=value` pairs of kept parameters, in KEPT_PARAMS order.
	 *
	 * @param string $query Raw query string.
	 * @return string[]
	 */
	private static function kept_params( $query ) {
		if ( '' === $query ) {
			return array();
		}
		parse_str( $query, $params );
		$kept = array();
		foreach ( self::KEPT_PARAMS as $key ) {
			if ( ! isset( $params[ $key ] ) || ! is_string( $params[ $key ] ) ) {
				continue;
			}
			$value = $params[ $key ];
			if ( '' === $value || strlen( $value ) > self::MAX_PARAM_LENGTH ) {
				continue;
			}
			$kept[] = $key . '=' . rawurlencode( $value );
		}
		return $kept;
	}

	/**
	 * Percent-encodes every byte outside printable ASCII, so the stored path is plain ASCII (valid in any
	 * charset, and lets the insert skip wpdb's per-request column-charset lookup). Existing escapes get the same
	 * upper-case spelling: WordPress links to /%d0%bf/, browsers may send /%D0%BF/ for the same page.
	 *
	 * @param string $s Input.
	 * @return string
	 */
	private static function ascii( $s ) {
		return (string) preg_replace_callback(
			'/%[0-9a-f]{2}|[^\x21-\x7e]/i',
			function ( $m ) {
				return 3 === strlen( $m[0] ) ? strtoupper( $m[0] ) : '%' . strtoupper( bin2hex( $m[0] ) );
			},
			$s
		);
	}

	/**
	 * First $max bytes of an ASCII string, never ending inside a %XX escape.
	 *
	 * @param string $s   ASCII.
	 * @param int    $max Bytes.
	 * @return string
	 */
	private static function cut( $s, $max ) {
		if ( strlen( $s ) <= $max ) {
			return $s;
		}
		return (string) preg_replace( '/%[0-9A-Fa-f]?$/', '', substr( $s, 0, $max ) );
	}
}
