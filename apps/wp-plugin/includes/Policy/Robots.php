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
 * block(), training_signal() and conflicts() are pure; filter() and status() read WordPress.
 */
class Robots {

	const BEGIN = '# BEGIN Crawlward';
	const END   = '# END Crawlward';
	const NOTE  = '# Managed by the Crawlward plugin; edit your rules in its settings.';

	/** Announced by Google, Microsoft, OpenAI and Anthropic: "do not use my pages for AI training". */
	const TRAINING_SIGNAL = '__usage_ai-training';

	/** Google's name for both AI training and its Gemini app; it never visits under it. */
	const GOOGLE_EXTENDED = 'google-extended';

	/**
	 * The managed block: one group naming every robots token whose bots are all blocked, then the training signal.
	 * Empty when there is neither.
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
		usort( $names, 'strcasecmp' );
		$groups = array();
		if ( array() !== $names ) {
			$groups[] = self::group( $names, 'Disallow' );
		}
		if ( self::training_signal( $policy, $index ) ) {
			$groups[] = self::group( array( self::TRAINING_SIGNAL ), 'Disallow' );
			$bots     = self::bots( $index );
			if ( isset( $bots[ self::GOOGLE_EXTENDED ] ) && ! self::blocks( $policy, self::GOOGLE_EXTENDED, $bots[ self::GOOGLE_EXTENDED ] ) ) {
				// Without its own group the signal would speak for it too, against the owner's exception.
				$groups[] = self::group( array( 'Google-Extended' ), 'Allow' );
			}
		}
		return array() === $groups ? '' : "\n" . self::BEGIN . "\n" . self::NOTE . "\n" . implode( "\n", $groups ) . self::END . "\n";
	}

	/**
	 * Whether robots.txt asks every company not to train on these pages: training is blocked and no exception lets a
	 * training bot in. An exception for Google-Extended alone gets its own group instead.
	 *
	 * @param array $policy Valid policy.
	 * @param mixed $index  Registry index.
	 * @return bool
	 */
	public static function training_signal( array $policy, $index ) {
		if ( 'block' !== $policy['categories']['training'] ) {
			return false;
		}
		$bots = self::bots( $index );
		foreach ( $bots as $bot_id => $bot ) {
			if ( self::GOOGLE_EXTENDED !== $bot_id && 'training' === self::category( $bot ) && ! self::blocks( $policy, $bot_id, $bot ) ) {
				return false;
			}
		}
		return array() !== $bots; // Without a bot list, nobody knows whether an exception lets a training bot in.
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
	 * @return array{mode: string, block: string, training_signal: bool, conflicts: array}
	 */
	public static function status() {
		$policy = Policy::effective( get_option( Options::POLICY ) );
		$index  = get_option( Options::REGISTRY_INDEX );
		return array(
			'mode'            => self::mode(),
			'block'           => self::block( $policy, $index ),
			'training_signal' => self::training_signal( $policy, $index ),
			'conflicts'       => self::conflicts( $policy, $index ),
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
	 * One robots.txt group.
	 *
	 * @param string[] $names Names.
	 * @param string   $rule  Allow or Disallow.
	 * @return string
	 */
	private static function group( array $names, $rule ) {
		return 'User-agent: ' . implode( "\nUser-agent: ", $names ) . "\n{$rule}: /\n";
	}

	/**
	 * Bots of the index that can be read, by id.
	 *
	 * @param mixed $index Registry index.
	 * @return array<string, array>
	 */
	private static function bots( $index ) {
		return is_array( $index ) && isset( $index['bots'] ) && is_array( $index['bots'] ) ? array_filter( $index['bots'], 'is_array' ) : array();
	}

	/**
	 * Category of a bot of the index.
	 *
	 * @param array $bot Bot.
	 * @return string
	 */
	private static function category( array $bot ) {
		return isset( $bot['category'] ) && is_string( $bot['category'] ) ? $bot['category'] : 'ai_other';
	}

	/**
	 * Whether the rules block a bot of the index.
	 *
	 * @param array  $policy Valid policy.
	 * @param string $bot_id Bot id.
	 * @param array  $bot    Bot.
	 * @return bool
	 */
	private static function blocks( array $policy, $bot_id, array $bot ) {
		return Evaluator::by_rule( $policy, (string) $bot_id, self::category( $bot ) )['block'];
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
		foreach ( self::bots( $index ) as $bot_id => $bot ) {
			if ( ! isset( $bot['robots'] ) || ! is_array( $bot['robots'] ) ) {
				continue;
			}
			$side = self::blocks( $policy, $bot_id, $bot ) ? 'blocked' : 'allowed';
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
