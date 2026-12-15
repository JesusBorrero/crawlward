<?php
/**
 * Where AI visitors come from: referrer hosts and utm_source values, mapped to operators.
 *
 * @package Crawlward
 */

namespace Crawlward\Referrals;

use Crawlward\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Built by the registry compiler and kept in the autoloaded matcher option, so a page view needs no query to read it.
 */
class Sources {

	/** Most entries kept: the list is printed on every page. */
	const MAX = 50;

	/**
	 * Canonical form of a host or utm_source value; '' when it cannot be a source.
	 *
	 * @param mixed $value Candidate.
	 * @return string
	 */
	public static function normalize( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = strtolower( $value );
		if ( 0 === strpos( $value, 'www.' ) ) {
			$value = substr( $value, 4 );
		}
		return preg_match( '/^[a-z0-9][a-z0-9.-]{0,99}$/D', $value ) ? $value : '';
	}

	/**
	 * Source => operator id. Domains win over utm values, then the first operator wins.
	 *
	 * @param mixed $operators Registry `operators` list.
	 * @return array<string,string>
	 */
	public static function from_operators( $operators ) {
		$out = array();
		foreach ( array( 'referral_domains', 'utm_sources' ) as $field ) {
			foreach ( is_array( $operators ) ? $operators : array() as $operator ) {
				if ( ! is_array( $operator ) || ! isset( $operator['id'], $operator[ $field ] ) || ! is_string( $operator['id'] ) || ! is_array( $operator[ $field ] ) ) {
					continue;
				}
				foreach ( $operator[ $field ] as $value ) {
					$source = self::normalize( $value );
					if ( '' !== $source && ! isset( $out[ $source ] ) && count( $out ) < self::MAX ) {
						$out[ $source ] = $operator['id'];
					}
				}
			}
		}
		return $out;
	}

	/**
	 * The installed registry's sources.
	 *
	 * @return array<string,string>
	 */
	public static function all() {
		$matcher = get_option( Options::MATCHER );
		return isset( $matcher['sources'] ) && is_array( $matcher['sources'] ) ? $matcher['sources'] : array();
	}
}
