<?php
/**
 * User agents that page caches must not serve: every registry bot except search engines.
 *
 * @package Crawlward
 */

namespace Crawlward\Cache;

defined( 'ABSPATH' ) || exit;

/**
 * Pure. Cache plugins match plain substrings and write the list into .htaccess and PHP files, so only plain tokens
 * that occur in no known browser or search engine user agent are used.
 */
class Tokens {

	const SAFE = '/^[A-Za-z0-9][A-Za-z0-9 ._\/-]+[A-Za-z0-9]$/D';

	/**
	 * Tokens to keep out of caches, in the registry's spelling, unique (ignoring case) and sorted.
	 *
	 * @param array $index Stored registry index.
	 * @return string[]
	 * @throws \RuntimeException When the list of known browser user agents cannot be read.
	 */
	public static function from_index( array $index ) {
		$known  = self::known_user_agents();
		$tokens = array();
		foreach ( isset( $index['bots'] ) && is_array( $index['bots'] ) ? $index['bots'] : array() as $bot ) {
			if ( ! is_array( $bot ) || ! isset( $bot['category'], $bot['ua_tokens'] ) || 'seo_search' === $bot['category'] || ! is_array( $bot['ua_tokens'] ) ) {
				continue;
			}
			foreach ( $bot['ua_tokens'] as $token ) {
				if ( ! is_string( $token ) || 1 !== preg_match( self::SAFE, $token ) || false !== stripos( $known, $token ) ) {
					continue;
				}
				$key = strtolower( $token );
				if ( ! isset( $tokens[ $key ] ) ) {
					$tokens[ $key ] = $token;
				}
			}
		}
		ksort( $tokens, SORT_STRING );
		return array_values( $tokens );
	}

	/**
	 * Every bundled browser and search engine user agent, one per line.
	 *
	 * @return string
	 * @throws \RuntimeException When the file cannot be read.
	 */
	private static function known_user_agents() {
		$path   = dirname( __DIR__, 2 ) . '/data/guard-user-agents.json';
		$probes = is_readable( $path ) ? json_decode( (string) file_get_contents( $path ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local bundled file.
		if ( ! is_array( $probes ) || array() === $probes ) {
			throw new \RuntimeException( 'Known user agent list is unreadable.' );
		}
		return implode( "\n", array_column( $probes, 'ua' ) );
	}
}
