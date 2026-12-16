<?php
/**
 * Every change to the rules goes through here.
 *
 * @package Crawlward
 */

namespace Crawlward\Policy;

use Crawlward\Options;
use Crawlward\Referrals\Suggestion;
use Crawlward\Registry\Index;

defined( 'ABSPATH' ) || exit;

/**
 * Works out what the browser must not decide (customized, the search engine flag), asks for a confirmation before a
 * search engine is blocked, and never leaves half a change behind a success. normalize(), new_search_blocks() and
 * present() are pure.
 */
class Writer {

	const SEARCH = 'seo_search';

	/**
	 * The policy to store: no reserved actions, `customized` and `allow_seo_block` derived from the rules.
	 *
	 * @param array $policy Valid policy.
	 * @param mixed $index  Registry index.
	 * @param array $old    Valid policy before. Without a bot list, a search engine block confirmed in it stays confirmed.
	 * @return array
	 */
	public static function normalize( array $policy, $index, array $old = array() ) {
		$policy     = self::without_charge( $policy );
		$seo        = 'block' === $policy['categories'][ self::SEARCH ];
		$categories = self::categories( $index );
		foreach ( $policy['overrides'] as $bot_id => $action ) {
			$seo = $seo || ( 'block' === $action && isset( $categories[ $bot_id ] ) && self::SEARCH === $categories[ $bot_id ] );
		}
		if ( array() === $categories && ! empty( $old['allow_seo_block'] ) ) {
			$seo = $seo || array() !== array_intersect( self::blocked( $policy ), self::blocked( $old ) );
		}
		$preset                    = Policy::preset( $policy['preset'] );
		$policy['allow_seo_block'] = $seo;
		$policy['customized']      = $seo || array() !== $policy['overrides'] || $policy['block_spoofed'] !== $preset['block_spoofed']
			|| $policy['categories'] != $preset['categories']; // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- key order does not matter.
		return $policy;
	}

	/**
	 * Search engine bots a change starts to block.
	 *
	 * @param array $old    Valid policy before.
	 * @param bool  $old_on Whether blocking was on.
	 * @param array $new    Normalized policy after.
	 * @param bool  $new_on Whether blocking will be on.
	 * @param mixed $index  Registry index.
	 * @return string[] Bot ids.
	 */
	public static function new_search_blocks( array $old, $old_on, array $new, $new_on, $index ) { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.newFound
		if ( ! $new_on ) {
			return array();
		}
		$bots = array_keys( self::categories( $index ), self::SEARCH, true );
		if ( array() === $bots ) { // No registry data now is no reason not to ask.
			$bots = array( 'googlebot' );
			if ( $new['allow_seo_block'] && 'block' !== $new['categories'][ self::SEARCH ] ) {
				$bots = array_unique( array_merge( $bots, self::blocked( $new ) ) ); // Any of them may be the search engine.
			}
		}
		$out = array();
		foreach ( $bots as $bot_id ) {
			$before = $old_on && Evaluator::by_rule( $old, $bot_id, self::SEARCH )['block'];
			if ( ! $before && Evaluator::by_rule( $new, $bot_id, self::SEARCH )['block'] ) {
				$out[] = (string) $bot_id;
			}
		}
		return $out;
	}

	/**
	 * Saves rules and the blocking switch, and remembers that the owner chose them. Switching on writes the rules
	 * first, switching off writes the switch first, so a failure in between never blocks by rules nobody chose.
	 *
	 * @param array    $policy        Valid policy.
	 * @param bool     $on            Whether blocking is to be on.
	 * @param string[] $confirmed_seo Search engine bots the person was shown and confirmed. Any other one asks again: the
	 *                                rules may have changed in another tab since.
	 * @return true|\WP_Error
	 */
	public static function save( array $policy, $on, array $confirmed_seo ) {
		$index  = Index::read();
		$old    = Policy::effective( get_option( Options::POLICY ) );
		$policy = self::normalize( $policy, $index, $old );
		if ( ! Policy::is_valid( $policy ) ) { // Would block nothing at all once stored.
			return self::not_saved();
		}
		$asks = self::new_search_blocks( $old, Options::enforcing( Options::settings() ), $policy, $on, $index );
		if ( array() !== array_diff( $asks, $confirmed_seo ) ) {
			$bots = array();
			foreach ( $asks as $bot_id ) {
				$bots[] = array(
					'id'   => $bot_id,
					'name' => isset( $index['bots'][ $bot_id ]['name'] ) ? $index['bots'][ $bot_id ]['name'] : $bot_id,
				);
			}
			return new \WP_Error(
				'crawlward_confirm_seo_block',
				__( 'This can remove your site from search results. Please confirm that you want to block search engines.', 'crawlward' ),
				array(
					'status' => 409,
					'bots'   => $bots,
				)
			);
		}
		$steps = array(
			function () use ( $policy ) {
				update_option( Options::POLICY, $policy );
				return get_option( Options::POLICY ) === $policy;
			},
			function () use ( $on ) {
				return Options::update_settings(
					array(
						'enforce'         => (bool) $on,
						'rules_confirmed' => true,
					)
				);
			},
		);
		foreach ( $on ? $steps : array_reverse( $steps ) as $step ) {
			if ( ! $step() ) {
				return self::not_saved();
			}
		}
		return true;
	}

	/**
	 * Switches blocking off and leaves the stored rules exactly as they are, even damaged ones.
	 *
	 * @return true|\WP_Error
	 */
	public static function pause() {
		$saved = Options::update_settings(
			array(
				'enforce'         => false,
				'rules_confirmed' => true,
			)
		);
		return $saved ? true : self::not_saved();
	}

	/**
	 * A policy for the browser: no reserved actions, exceptions always a JSON object.
	 *
	 * @param array $policy Valid policy.
	 * @return array
	 */
	public static function present( array $policy ) {
		$policy              = self::without_charge( $policy );
		$policy['overrides'] = (object) $policy['overrides'];
		return $policy;
	}

	/**
	 * Whether blocking is on and, if not, whether blocking a single bot would bring back rules saved earlier.
	 *
	 * @return array{on: bool, dormant_rules: bool, allows_all: bool}
	 */
	public static function enforcement() {
		$settings = Options::settings();
		$on       = Options::enforcing( $settings );
		$base     = Suggestion::base( get_option( Options::POLICY ), $on, Options::flag( $settings, 'rules_confirmed' ) );
		$blocks   = $base['block_spoofed'] || in_array( 'block', $base['categories'], true ) || in_array( 'block', $base['overrides'], true );
		return array(
			'on'            => $on,
			'dormant_rules' => ! $on && $blocks,
			'allows_all'    => $on && ! $blocks,
		);
	}

	/**
	 * The answer when a value did not stick.
	 *
	 * @return \WP_Error
	 */
	public static function not_saved() {
		return new \WP_Error( 'crawlward_not_saved', __( 'WordPress could not save the change.', 'crawlward' ), array( 'status' => 500 ) );
	}

	/**
	 * Turns the reserved action into what it does today.
	 *
	 * @param array $policy Valid policy.
	 * @return array
	 */
	private static function without_charge( array $policy ) {
		foreach ( array( 'categories', 'overrides' ) as $part ) {
			foreach ( $policy[ $part ] as $key => $action ) {
				$policy[ $part ][ $key ] = 'block' === $action ? 'block' : 'allow';
			}
		}
		return $policy;
	}

	/**
	 * Bots a policy blocks by exception.
	 *
	 * @param array $policy Valid policy.
	 * @return string[]
	 */
	private static function blocked( array $policy ) {
		return array_map( 'strval', array_keys( $policy['overrides'], 'block', true ) );
	}

	/**
	 * Bot id => category.
	 *
	 * @param mixed $index Registry index.
	 * @return array<string,string>
	 */
	private static function categories( $index ) {
		return isset( $index['bots'] ) && is_array( $index['bots'] ) ? array_map(
			function ( $bot ) {
				return isset( $bot['category'] ) ? $bot['category'] : '';
			},
			$index['bots']
		) : array();
	}
}
