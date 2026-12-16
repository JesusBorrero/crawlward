<?php
/**
 * Turns a registry document into the values stored in WordPress options.
 *
 * @package Crawlward
 */

namespace Crawlward\Registry;

use Crawlward\Detection\Matcher;
use Crawlward\Net\Cidr;
use Crawlward\Referrals\Sources;

defined( 'ABSPATH' ) || exit;

/**
 * Pure. Full schema validation happens before (T08); this only refuses documents it cannot compile.
 */
class Compiler {

	/** Layout of the stored options; a stored matcher with another (or no) format is rebuilt from the bundle. */
	const FORMAT = 5;

	/**
	 * Compiles a registry.
	 *
	 * @param array  $registry       Registry document (decoded JSON).
	 * @param string $plugin_version Plugin version recorded in the matcher.
	 * @return array{matcher:array,index:array,ranges:array<string,string[]>}
	 * @throws \InvalidArgumentException When the document is structurally invalid.
	 */
	public static function compile( array $registry, $plugin_version ) {
		if ( ! isset( $registry['version'] ) || ! is_string( $registry['version'] ) || ! preg_match( '/^\d{4}\.\d{2}\.\d{2}/', $registry['version'] ) ) {
			throw new \InvalidArgumentException( 'Registry has no valid version.' );
		}
		if ( ! isset( $registry['bots'] ) || ! is_array( $registry['bots'] ) ) {
			throw new \InvalidArgumentException( 'Registry has no bot list.' );
		}
		$bots   = array();
		$ranges = array();
		foreach ( $registry['bots'] as $bot ) {
			if ( ! is_array( $bot ) || ! isset( $bot['id'] ) || ! is_string( $bot['id'] ) || '' === $bot['id'] ) {
				throw new \InvalidArgumentException( 'Registry contains a bot without an id.' );
			}
			$cidrs = self::normalize_all( isset( $bot['ip_ranges'] ) ? $bot['ip_ranges'] : array() );
			if ( array() !== $cidrs ) {
				$ranges[ $bot['id'] ] = $cidrs;
			}
			$bots[ $bot['id'] ] = array(
				'name'       => isset( $bot['name'] ) && is_string( $bot['name'] ) && '' !== $bot['name'] ? $bot['name'] : $bot['id'],
				'operator'   => isset( $bot['operator'] ) ? (string) $bot['operator'] : 'unknown',
				'category'   => isset( $bot['category'] ) ? (string) $bot['category'] : 'ai_other',
				'has_ranges' => array() !== $cidrs,
				'robots'     => self::strings( isset( $bot['robots_tokens'] ) ? $bot['robots_tokens'] : array() ),
				'ua_tokens'  => self::strings( isset( $bot['ua_tokens'] ) ? $bot['ua_tokens'] : array() ), // Original spelling, for cache plugins (T09).
				'docs_url'   => isset( $bot['docs_url'] ) && is_string( $bot['docs_url'] ) && '' !== $bot['docs_url'] ? $bot['docs_url'] : null,
			);
		}
		$operators = isset( $registry['operators'] ) && is_array( $registry['operators'] ) ? $registry['operators'] : array();
		$names     = array();
		foreach ( $operators as $operator ) {
			if ( isset( $operator['id'], $operator['name'] ) && is_string( $operator['id'] ) && is_string( $operator['name'] ) ) {
				$names[ $operator['id'] ] = array( 'name' => $operator['name'] );
			}
		}
		$matcher = Matcher::compile( $registry['bots'] );
		$proxies = isset( $registry['trusted_proxies']['cloudflare'] ) ? $registry['trusted_proxies']['cloudflare'] : array();
		return array(
			'matcher' => array(
				'regex'            => $matcher['regex'],
				'registry_version' => $registry['version'],
				'plugin_version'   => (string) $plugin_version,
				'format'           => self::FORMAT,
				'sources'          => Sources::from_operators( $operators ), // Printed in the page beacon (T10).
			),
			'index'   => array(
				'version'    => $registry['version'],
				'tokens'     => $matcher['tokens'],
				'bots'       => $bots,
				'operators'  => $names,
				'cloudflare' => self::normalize_all( $proxies ),
			),
			'ranges'  => $ranges,
		);
	}

	/**
	 * The non-empty strings of a list.
	 *
	 * @param mixed $values Candidate list.
	 * @return string[]
	 */
	private static function strings( $values ) {
		$out = array();
		foreach ( is_array( $values ) ? $values : array() as $value ) {
			if ( is_string( $value ) && '' !== $value ) {
				$out[] = $value;
			}
		}
		return $out;
	}

	/**
	 * Whether $candidate's date (YYYY.MM.DD prefix) is later than $installed's. The suffix is a hash and does not order.
	 *
	 * @param string      $candidate Registry version.
	 * @param string|null $installed Installed registry version.
	 * @return bool
	 */
	public static function is_newer( $candidate, $installed ) {
		if ( ! is_string( $installed ) ) {
			return true;
		}
		return strcmp( substr( $candidate, 0, 10 ), substr( $installed, 0, 10 ) ) > 0;
	}

	/**
	 * Normalised, de-duplicated CIDRs; invalid entries dropped.
	 *
	 * @param mixed $cidrs Candidate list.
	 * @return string[]
	 */
	private static function normalize_all( $cidrs ) {
		$out = array();
		foreach ( is_array( $cidrs ) ? $cidrs : array() as $cidr ) {
			$norm = Cidr::normalize( $cidr );
			if ( null !== $norm ) {
				$out[ $norm ] = true;
			}
		}
		return array_keys( $out );
	}
}
