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

	/** Longest stored path, in characters (events.path is varchar(512)). */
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
	 * Path without query string, except WordPress content parameters; at most 512 valid UTF-8 characters.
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
		return self::cut( self::valid_utf8( $path ), self::MAX_PATH_LENGTH );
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
	 * Replaces invalid UTF-8 bytes so a strict-mode insert cannot fail.
	 *
	 * @param string $s Input.
	 * @return string
	 */
	private static function valid_utf8( $s ) {
		if ( 1 === preg_match( '//u', $s ) ) {
			return $s;
		}
		if ( function_exists( 'mb_convert_encoding' ) ) {
			$fixed = mb_convert_encoding( $s, 'UTF-8', 'UTF-8' );
			if ( is_string( $fixed ) && 1 === preg_match( '//u', $fixed ) ) {
				return $fixed;
			}
		}
		return (string) preg_replace( '/[\x80-\xff]/', '?', $s );
	}

	/**
	 * First $max characters of a valid UTF-8 string.
	 *
	 * @param string $s   Valid UTF-8.
	 * @param int    $max Characters.
	 * @return string
	 */
	private static function cut( $s, $max ) {
		if ( strlen( $s ) <= $max ) {
			return $s;
		}
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $s, 0, $max, 'UTF-8' );
		}
		return preg_match( '/^.{0,' . $max . '}/us', $s, $m ) ? $m[0] : substr( $s, 0, $max );
	}
}
