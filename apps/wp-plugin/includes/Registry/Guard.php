<?php
/**
 * Safety checks a downloaded registry must pass before it is installed (on top of schema validation).
 *
 * @package Crawlward
 */

namespace Crawlward\Registry;

use Crawlward\Detection\Matcher;

defined( 'ABSPATH' ) || exit;

/**
 * Pure. Blocks the publishes that would hurt every site: ordinary visitors matched as bots, search engines no
 * longer recognised as search engines (by User-Agent or in robots.txt), and IP ranges so wide that spoof protection
 * is switched off.
 */
class Guard {

	const MIN_PREFIX_V4 = 8;
	const MIN_PREFIX_V6 = 16;

	/**
	 * Why a registry must not be installed, or null when it is safe.
	 *
	 * @param array    $registry   Schema-valid registry document.
	 * @param string[] $seo_ids    Bot ids that are seo_search in the bundled snapshot.
	 * @param array    $probes     List of array{ua: string, expect: null|string} (data/guard-user-agents.json).
	 * @param string[] $seo_robots Lowercased robots.txt names of the bundled snapshot's seo_search bots.
	 * @return string|null
	 */
	public static function check( array $registry, array $seo_ids, array $probes, array $seo_robots ) {
		$bots    = isset( $registry['bots'] ) && is_array( $registry['bots'] ) ? $registry['bots'] : array();
		$proxies = isset( $registry['trusted_proxies']['cloudflare'] ) && is_array( $registry['trusted_proxies']['cloudflare'] ) ? $registry['trusted_proxies']['cloudflare'] : array();

		foreach ( $proxies as $cidr ) {
			if ( self::too_wide( $cidr ) ) {
				return 'range too wide: ' . $cidr . ' (Cloudflare)';
			}
		}
		$category = array();
		foreach ( $bots as $bot ) {
			$category[ $bot['id'] ] = $bot['category'];
			foreach ( $bot['robots_tokens'] as $token ) {
				if ( false !== strpos( $token, '*' ) ) {
					return 'wildcard robots.txt name: ' . $token . ' (' . $bot['id'] . ')';
				}
				if ( 'seo_search' !== $bot['category'] && in_array( strtolower( $token ), $seo_robots, true ) ) {
					return 'search engine robots.txt name ' . $token . ' used by ' . $bot['category'] . ' bot ' . $bot['id'];
				}
			}
			foreach ( $bot['ip_ranges'] as $cidr ) {
				if ( self::too_wide( $cidr ) ) {
					return 'range too wide: ' . $cidr . ' (' . $bot['id'] . ')';
				}
			}
		}

		$compiled = Matcher::compile( $bots );
		foreach ( $probes as $probe ) {
			if ( ! is_array( $probe ) || ! isset( $probe['ua'] ) || ! is_string( $probe['ua'] ) ) {
				continue;
			}
			$bot_id = 1 === preg_match( $compiled['regex'], $probe['ua'] ) ? Matcher::match_bot( $probe['ua'], $compiled['tokens'] ) : null;
			$expect = isset( $probe['expect'] ) ? $probe['expect'] : null;
			if ( null === $expect && null !== $bot_id ) {
				return 'ordinary client matched as ' . $bot_id . ': ' . $probe['ua'];
			}
			if ( null !== $expect && ( null === $bot_id || $expect !== $category[ $bot_id ] ) ) {
				return 'search engine not recognised as ' . $expect . ': ' . $probe['ua'];
			}
		}

		foreach ( $seo_ids as $id ) {
			if ( isset( $category[ $id ] ) && 'seo_search' !== $category[ $id ] ) {
				return $id . ' is no longer seo_search';
			}
		}
		return null;
	}

	/**
	 * Sorted ids of the seo_search bots in a registry.
	 *
	 * @param array $registry Registry document.
	 * @return string[]
	 */
	public static function seo_ids( array $registry ) {
		$ids = array();
		foreach ( isset( $registry['bots'] ) && is_array( $registry['bots'] ) ? $registry['bots'] : array() as $bot ) {
			if ( is_array( $bot ) && isset( $bot['id'], $bot['category'] ) && 'seo_search' === $bot['category'] && is_string( $bot['id'] ) ) {
				$ids[] = $bot['id'];
			}
		}
		sort( $ids );
		return $ids;
	}

	/**
	 * Sorted, lowercased, unique robots.txt names of the seo_search bots in a registry.
	 *
	 * @param array $registry Registry document.
	 * @return string[]
	 */
	public static function seo_robots_tokens( array $registry ) {
		$tokens = array();
		foreach ( isset( $registry['bots'] ) && is_array( $registry['bots'] ) ? $registry['bots'] : array() as $bot ) {
			if ( ! is_array( $bot ) || ! isset( $bot['category'] ) || 'seo_search' !== $bot['category'] || ! isset( $bot['robots_tokens'] ) || ! is_array( $bot['robots_tokens'] ) ) {
				continue;
			}
			foreach ( $bot['robots_tokens'] as $token ) {
				if ( is_string( $token ) ) {
					$tokens[ strtolower( $token ) ] = true;
				}
			}
		}
		$tokens = array_keys( $tokens );
		sort( $tokens );
		return $tokens;
	}

	/**
	 * Whether a CIDR is wider than the limits (a prefix shorter than /8 or /16).
	 *
	 * @param string $cidr Validated CIDR.
	 * @return bool
	 */
	private static function too_wide( $cidr ) {
		$bits = (int) substr( $cidr, strpos( $cidr, '/' ) + 1 );
		return false !== strpos( $cidr, ':' ) ? $bits < self::MIN_PREFIX_V6 : $bits < self::MIN_PREFIX_V4;
	}
}
