<?php
/**
 * Reads the installed bot list for the admin screens.
 *
 * @package Crawlward
 */

namespace Crawlward\Registry;

use Crawlward\Options;

defined( 'ABSPATH' ) || exit;

/**
 * A damaged entry is left out, so it cannot take a whole screen down. Not for visitor requests.
 */
class Index {

	/**
	 * The stored index without unusable entries; empty lists when there is none.
	 *
	 * @return array version, bots, operators, cloudflare and whatever else is stored.
	 */
	public static function read() {
		return self::clean( get_option( Options::REGISTRY_INDEX ) );
	}

	/**
	 * Whether the stored index has bots and no unusable entry.
	 *
	 * @return bool
	 */
	public static function intact() {
		$stored = get_option( Options::REGISTRY_INDEX );
		$clean  = self::clean( $stored );
		return array() !== $clean['bots'] && $clean === $stored;
	}

	/**
	 * Pure: see read().
	 *
	 * @param mixed $index Stored value.
	 * @return array
	 */
	public static function clean( $index ) {
		$index = is_array( $index ) ? $index : array();
		foreach ( array( 'bots', 'operators', 'cloudflare' ) as $part ) {
			$index[ $part ] = isset( $index[ $part ] ) && is_array( $index[ $part ] ) ? $index[ $part ] : array();
		}
		$index['bots']       = array_filter( $index['bots'], array( __CLASS__, 'is_bot' ) );
		$index['operators']  = array_filter(
			$index['operators'],
			function ( $operator ) {
				return is_array( $operator ) && isset( $operator['name'] ) && is_string( $operator['name'] );
			}
		);
		$index['cloudflare'] = array_filter( $index['cloudflare'], 'is_string' );
		return $index;
	}

	/**
	 * Whether an entry has what every screen needs.
	 *
	 * @param mixed $bot Entry.
	 * @return bool
	 */
	private static function is_bot( $bot ) {
		if ( ! is_array( $bot ) ) {
			return false;
		}
		foreach ( array( 'name', 'operator', 'category' ) as $key ) {
			if ( ! isset( $bot[ $key ] ) || ! is_string( $bot[ $key ] ) ) {
				return false;
			}
		}
		return ! isset( $bot['docs_url'] ) || is_string( $bot['docs_url'] );
	}
}
