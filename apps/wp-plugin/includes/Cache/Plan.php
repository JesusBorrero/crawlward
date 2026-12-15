<?php
/**
 * List arithmetic: what a cache plugin's "never cache these user agents" list should become.
 *
 * @package Crawlward
 */

namespace Crawlward\Cache;

defined( 'ABSPATH' ) || exit;

/**
 * Pure. The user's own entries are never changed, claimed or removed.
 */
class Plan {

	/**
	 * Plans an update of the list.
	 *
	 * @param string[] $current  List as it is now.
	 * @param string[] $wanted   Tokens Crawlward wants in it.
	 * @param string[] $recorded Tokens Crawlward added earlier.
	 * @param string[] $declined Tokens Crawlward added earlier and the user removed.
	 * @return array{write: string[], added: string[], declined: string[]} New list, our part of it, and what stays out.
	 */
	public static function apply( array $current, array $wanted, array $recorded, array $declined = array() ) {
		$present  = self::lower( $current );
		$mine     = array_values( array_intersect( $recorded, $current ) );
		$obsolete = array_udiff( $mine, $wanted, 'strcasecmp' );
		$out      = array_merge( $declined, array_diff( $recorded, $mine ) );
		$refused  = self::lower( $out );
		$new      = array();
		$kept_out = array();
		foreach ( $wanted as $token ) {
			$key = strtolower( $token );
			if ( in_array( $key, $present, true ) ) {
				continue;
			}
			if ( in_array( $key, $refused, true ) ) {
				$kept_out[] = $token;
			} else {
				$new[] = $token;
			}
		}
		return array(
			'write'    => array_merge( self::revert( $current, $obsolete ), $new ),
			'added'    => array_merge( array_values( array_diff( $mine, $obsolete ) ), $new ),
			'declined' => $kept_out,
		);
	}

	/**
	 * The list without the tokens Crawlward added.
	 *
	 * @param string[] $current  List as it is now.
	 * @param string[] $recorded Tokens Crawlward added.
	 * @return string[]
	 */
	public static function revert( array $current, array $recorded ) {
		return array_values( array_diff( $current, $recorded ) );
	}

	/**
	 * Lowercase copies.
	 *
	 * @param string[] $tokens Tokens.
	 * @return string[]
	 */
	private static function lower( array $tokens ) {
		return array_map( 'strtolower', $tokens );
	}
}
