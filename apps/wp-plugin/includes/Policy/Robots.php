<?php
/**
 * Managed robots.txt block (SPEC §4.7, §4.3 enforcement step 1).
 *
 * @package Crawlward
 */

namespace Crawlward\Policy;

use Crawlward\FailSafe;
use Crawlward\Options;
use Crawlward\Registry\Validator;

defined( 'ABSPATH' ) || exit;

/**
 * block() and conflicts() are pure; filter() and status() read WordPress.
 */
class Robots {

	const BEGIN = '# BEGIN Crawlward';
	const END   = '# END Crawlward';
	const NOTE  = '# Managed by the Crawlward plugin; edit your rules in its settings.';

	/**
	 * The managed block: one group naming every robots token whose bots are all blocked. Empty when none.
	 *
	 * @param array $policy Valid policy.
	 * @param mixed $index  Registry index (crawlward_registry_index).
	 * @return string
	 */
	public static function block( array $policy, $index ) {
		$names = array();
		foreach ( self::tokens( $policy, $index ) as $token ) {
			if ( array() !== $token['blocked'] && array() === $token['allowed'] ) {
				$names[] = $token['name'];
			}
		}
		if ( array() === $names ) {
			return '';
		}
		usort( $names, 'strcasecmp' );
		$lines = array( '', self::BEGIN, self::NOTE );
		foreach ( $names as $name ) {
			$lines[] = 'User-agent: ' . $name;
		}
		$lines[] = 'Disallow: /';
		$lines[] = self::END;
		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * Tokens shared by a blocked and an allowed bot; left out of the block so robots.txt is never stricter than the 403.
	 *
	 * @param array $policy Valid policy.
	 * @param mixed $index  Registry index.
	 * @return array<string, array{blocked: string[], allowed: string[]}>
	 */
	public static function conflicts( array $policy, $index ) {
		$out = array();
		foreach ( self::tokens( $policy, $index ) as $token ) {
			if ( array() !== $token['blocked'] && array() !== $token['allowed'] ) {
				$out[ $token['name'] ] = array(
					'blocked' => $token['blocked'],
					'allowed' => $token['allowed'],
				);
			}
		}
		return $out;
	}

	/**
	 * robots_txt filter: appends the block while blocking is switched on.
	 *
	 * The second filter argument (whether the site is public) is ignored: the block is harmless either way.
	 *
	 * @param mixed $output robots.txt built so far.
	 * @return string
	 */
	public static function filter( $output ) {
		$output = (string) $output;
		return FailSafe::run(
			function () use ( $output ) {
				if ( ! Options::enforcing( Options::settings() ) ) {
					return $output;
				}
				return $output . self::block( Policy::effective( get_option( Options::POLICY ) ), get_option( Options::REGISTRY_INDEX ) );
			},
			$output
		);
	}

	/**
	 * Status for the Health screen; block and conflicts are computed even while blocking is off (preview).
	 *
	 * @return array{mode: string, block: string, conflicts: array}
	 */
	public static function status() {
		$policy = Policy::effective( get_option( Options::POLICY ) );
		$index  = get_option( Options::REGISTRY_INDEX );
		return array(
			'mode'      => self::mode(),
			'block'     => self::block( $policy, $index ),
			'conflicts' => self::conflicts( $policy, $index ),
		);
	}

	/**
	 * Physical file (WordPress cannot override it), home not at the domain root (WordPress serves no robots.txt), or virtual.
	 *
	 * @return string
	 */
	private static function mode() {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		if ( file_exists( get_home_path() . 'robots.txt' ) || file_exists( ABSPATH . 'robots.txt' ) ) {
			return 'physical';
		}
		if ( '' !== trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' ) ) {
			return 'not_root';
		}
		return 'virtual';
	}

	/**
	 * Every robots token (case-insensitive, first spelling kept) with the bots using it, split by decision.
	 *
	 * @param array $policy Valid policy.
	 * @param mixed $index  Registry index.
	 * @return array<string, array{name: string, blocked: string[], allowed: string[]}>
	 */
	private static function tokens( array $policy, $index ) {
		$tokens = array();
		$bots   = is_array( $index ) && isset( $index['bots'] ) && is_array( $index['bots'] ) ? $index['bots'] : array();
		foreach ( $bots as $bot_id => $bot ) {
			if ( ! is_array( $bot ) || ! isset( $bot['robots'] ) || ! is_array( $bot['robots'] ) ) {
				continue;
			}
			$category = isset( $bot['category'] ) && is_string( $bot['category'] ) ? $bot['category'] : 'ai_other';
			$side     = Evaluator::by_rule( $policy, (string) $bot_id, $category )['block'] ? 'blocked' : 'allowed';
			foreach ( $bot['robots'] as $name ) {
				if ( ! Validator::is_token( $name ) ) { // No line breaks or control characters may reach robots.txt.
					continue;
				}
				$key = strtolower( $name );
				if ( ! isset( $tokens[ $key ] ) ) {
					$tokens[ $key ] = array(
						'name'    => $name,
						'blocked' => array(),
						'allowed' => array(),
					);
				}
				if ( ! in_array( (string) $bot_id, $tokens[ $key ][ $side ], true ) ) {
					$tokens[ $key ][ $side ][] = (string) $bot_id;
				}
			}
		}
		return $tokens;
	}
}
