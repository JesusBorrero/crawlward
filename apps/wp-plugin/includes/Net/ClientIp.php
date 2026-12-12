<?php
/**
 * Resolves the client IP of a request (SPEC §4.2).
 *
 * @package Crawlward
 */

namespace Crawlward\Net;

defined( 'ABSPATH' ) || exit;

/**
 * Pure: works on a $_SERVER-shaped array. Client-controlled headers are trusted only when the
 * connection comes from Cloudflare (CF-Connecting-IP) or the site owner configured a proxy header.
 */
class ClientIp {

	const SOURCE_REMOTE_ADDR = 'remote_addr';
	const SOURCE_CLOUDFLARE  = 'cloudflare';
	const SOURCE_HEADER      = 'header';

	/**
	 * Trusted header names (lowercase) → $_SERVER keys.
	 */
	const HEADERS = array(
		'x-forwarded-for' => 'HTTP_X_FORWARDED_FOR',
		'x-real-ip'       => 'HTTP_X_REAL_IP',
	);

	/**
	 * Resolves the client IP.
	 *
	 * @param array       $server           $_SERVER-shaped array.
	 * @param string[]    $cloudflare_cidrs Cloudflare edge ranges.
	 * @param string|null $trusted_header   'X-Forwarded-For', 'X-Real-IP' (any case) or null.
	 * @return array{ip:?string,source:string,behind_proxy:bool}
	 */
	public static function resolve( array $server, array $cloudflare_cidrs, $trusted_header ) {
		$ip        = self::valid( isset( $server['REMOTE_ADDR'] ) ? $server['REMOTE_ADDR'] : null );
		$source    = self::SOURCE_REMOTE_ADDR;
		$cf_client = self::valid( isset( $server['HTTP_CF_CONNECTING_IP'] ) ? $server['HTTP_CF_CONNECTING_IP'] : null );

		if ( null !== $ip && null !== $cf_client && self::in_any( $ip, $cloudflare_cidrs ) ) {
			return self::result( $cf_client, self::SOURCE_CLOUDFLARE, $cloudflare_cidrs );
		}

		$from_header = self::from_header( $server, $trusted_header );
		if ( null !== $from_header ) {
			$ip     = $from_header;
			$source = self::SOURCE_HEADER;
		}

		// Cloudflare in front of the host's own load balancer: the header's last hop is a Cloudflare edge.
		if ( null !== $ip && null !== $cf_client && self::in_any( $ip, $cloudflare_cidrs ) ) {
			return self::result( $cf_client, self::SOURCE_CLOUDFLARE, $cloudflare_cidrs );
		}
		return self::result( $ip, $source, $cloudflare_cidrs );
	}

	/**
	 * IP from the configured trusted header, or null.
	 *
	 * @param array       $server         $_SERVER-shaped array.
	 * @param string|null $trusted_header Configured header name.
	 * @return string|null
	 */
	private static function from_header( array $server, $trusted_header ) {
		if ( ! is_string( $trusted_header ) ) {
			return null;
		}
		$name = strtolower( trim( $trusted_header ) );
		if ( ! isset( self::HEADERS[ $name ] ) ) {
			return null;
		}
		$value = isset( $server[ self::HEADERS[ $name ] ] ) ? $server[ self::HEADERS[ $name ] ] : null;
		if ( ! is_string( $value ) ) {
			return null;
		}
		if ( 'x-real-ip' === $name ) {
			return self::valid( trim( $value ) );
		}
		// X-Forwarded-For: the last valid entry is the one the site's own proxy appended.
		foreach ( array_reverse( explode( ',', $value ) ) as $entry ) {
			$ip = self::valid( trim( $entry ) );
			if ( null !== $ip ) {
				return $ip;
			}
		}
		return null;
	}

	/**
	 * Builds the result, flagging IPs that cannot be the bot's own (private, reserved, Cloudflare edge).
	 *
	 * @param string|null $ip     Final IP.
	 * @param string      $source Where it came from.
	 * @param string[]    $cloudflare_cidrs Cloudflare edge ranges.
	 * @return array{ip:?string,source:string,behind_proxy:bool}
	 */
	private static function result( $ip, $source, array $cloudflare_cidrs ) {
		$behind_proxy = null !== $ip && (
			false === filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE )
			|| self::in_any( $ip, $cloudflare_cidrs )
		);
		return array(
			'ip'           => $ip,
			'source'       => $source,
			'behind_proxy' => $behind_proxy,
		);
	}

	/**
	 * A valid IP (IPv4-mapped IPv6 converted to dotted IPv4), or null.
	 *
	 * @param mixed $value Candidate.
	 * @return string|null
	 */
	private static function valid( $value ) {
		if ( ! is_string( $value ) || false === filter_var( $value, FILTER_VALIDATE_IP ) ) {
			return null;
		}
		if ( 0 === stripos( $value, '::ffff:' ) && false !== filter_var( substr( $value, 7 ), FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			return substr( $value, 7 );
		}
		return $value;
	}

	/**
	 * Whether the IP is inside any of the ranges.
	 *
	 * @param string   $ip    IP.
	 * @param string[] $cidrs Ranges.
	 * @return bool
	 */
	private static function in_any( $ip, array $cidrs ) {
		foreach ( $cidrs as $cidr ) {
			if ( Cidr::contains( $ip, $cidr ) ) {
				return true;
			}
		}
		return false;
	}
}
