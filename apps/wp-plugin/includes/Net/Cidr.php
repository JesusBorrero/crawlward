<?php
/**
 * IPv4/IPv6 CIDR parsing and matching.
 *
 * @package Crawlward
 */

namespace Crawlward\Net;

defined( 'ABSPATH' ) || exit;

/**
 * Pure helpers; invalid input yields null/false, never a warning.
 */
class Cidr {

	/**
	 * Canonical form of a CIDR with host bits masked ('10.1.2.3/8' → '10.0.0.0/8'). A bare IP is a /32 or /128.
	 *
	 * @param string $cidr CIDR or IP.
	 * @return string|null Null when invalid.
	 */
	public static function normalize( $cidr ) {
		$parsed = self::parse( $cidr );
		if ( null === $parsed ) {
			return null;
		}
		return inet_ntop( self::mask( $parsed[0], $parsed[1] ) ) . '/' . $parsed[1];
	}

	/**
	 * Whether an IP lies inside a CIDR. IPv4-mapped IPv6 addresses are compared as IPv4.
	 *
	 * @param string $ip   IP address.
	 * @param string $cidr CIDR (host bits allowed).
	 * @return bool
	 */
	public static function contains( $ip, $cidr ) {
		$addr   = self::packed_ip( $ip );
		$parsed = self::parse( $cidr );
		if ( null === $addr || null === $parsed || strlen( $addr ) !== strlen( $parsed[0] ) ) {
			return false;
		}
		return self::mask( $addr, $parsed[1] ) === self::mask( $parsed[0], $parsed[1] );
	}

	/**
	 * Packed address of a valid IP (IPv4-mapped IPv6 → 4 bytes), or null.
	 *
	 * @param mixed $ip Candidate.
	 * @return string|null
	 */
	private static function packed_ip( $ip ) {
		if ( ! is_string( $ip ) || false === filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return null;
		}
		$packed = inet_pton( $ip );
		if ( false === $packed ) {
			return null;
		}
		if ( 16 === strlen( $packed ) && str_repeat( "\0", 10 ) . "\xff\xff" === substr( $packed, 0, 12 ) ) {
			return substr( $packed, 12 );
		}
		return $packed;
	}

	/**
	 * Splits a CIDR into packed address and prefix length.
	 *
	 * @param mixed $cidr Candidate.
	 * @return array{0:string,1:int}|null
	 */
	private static function parse( $cidr ) {
		if ( ! is_string( $cidr ) ) {
			return null;
		}
		$parts = explode( '/', trim( $cidr ) );
		if ( count( $parts ) > 2 || ! is_string( $parts[0] ) || false === filter_var( $parts[0], FILTER_VALIDATE_IP ) ) {
			return null;
		}
		$packed = inet_pton( $parts[0] );
		if ( false === $packed ) {
			return null;
		}
		$max = strlen( $packed ) * 8;
		if ( 1 === count( $parts ) ) {
			return array( $packed, $max );
		}
		if ( ! ctype_digit( $parts[1] ) || (int) $parts[1] > $max ) {
			return null;
		}
		return array( $packed, (int) $parts[1] );
	}

	/**
	 * Whether a CIDR has no host bits set ('10.0.0.0/8' yes, '10.0.0.1/8' no).
	 *
	 * @param mixed $cidr Candidate.
	 * @return bool
	 */
	public static function is_network( $cidr ) {
		$parsed = self::parse( $cidr );
		return null !== $parsed && self::mask( $parsed[0], $parsed[1] ) === $parsed[0];
	}

	/**
	 * Clears every bit after the first $bits.
	 *
	 * @param string $packed Packed address.
	 * @param int    $bits   Prefix length.
	 * @return string
	 */
	private static function mask( $packed, $bits ) {
		$out = '';
		$len = strlen( $packed );
		for ( $i = 0; $i < $len; $i++ ) {
			$keep = max( 0, min( 8, $bits - 8 * $i ) );
			$out .= chr( ord( $packed[ $i ] ) & ( 0xff << ( 8 - $keep ) ) & 0xff );
		}
		return $out;
	}
}
