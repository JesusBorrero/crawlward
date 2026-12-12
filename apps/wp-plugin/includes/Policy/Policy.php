<?php
/**
 * Policy presets and validation, mirroring PolicySchema / PRESETS in @crawlward/shared.
 *
 * @package Crawlward
 */

namespace Crawlward\Policy;

defined( 'ABSPATH' ) || exit;

/**
 * Pure: no WordPress.
 */
class Policy {

	const NAMES      = array( 'open', 'balanced', 'strict' );
	const CATEGORIES = array( 'training', 'ai_search', 'user_fetch', 'seo_search', 'ai_other', 'scraper' );
	const ACTIONS    = array( 'allow', 'block', 'charge' );
	const KEYS       = array( 'schema_version', 'preset', 'customized', 'categories', 'overrides', 'block_spoofed', 'allow_seo_block' );

	/**
	 * The three built-in presets.
	 *
	 * @return array<string,array>
	 */
	public static function presets() {
		return array(
			'open'     => self::build( 'open', array( 'allow', 'allow', 'allow', 'allow', 'allow', 'allow' ), false ),
			'balanced' => self::build( 'balanced', array( 'block', 'allow', 'allow', 'allow', 'allow', 'block' ), true ),
			'strict'   => self::build( 'strict', array( 'block', 'block', 'block', 'allow', 'block', 'block' ), true ),
		);
	}

	/**
	 * A copy of one preset.
	 *
	 * @param string $name open, balanced or strict.
	 * @return array
	 * @throws \InvalidArgumentException For an unknown name.
	 */
	public static function preset( $name ) {
		$presets = self::presets();
		if ( ! is_string( $name ) || ! isset( $presets[ $name ] ) ) {
			throw new \InvalidArgumentException( 'Unknown preset.' );
		}
		return $presets[ $name ];
	}

	/**
	 * Whether a value is a policy PolicySchema would accept (an empty PHP array counts as the empty overrides object).
	 *
	 * @param mixed $value Candidate.
	 * @return bool
	 */
	public static function is_valid( $value ) {
		if ( ! is_array( $value ) || ! self::same_keys( $value, self::KEYS ) ) {
			return false;
		}
		if ( 1 !== $value['schema_version'] || ! in_array( $value['preset'], self::NAMES, true ) ) {
			return false;
		}
		if ( ! is_bool( $value['customized'] ) || ! is_bool( $value['block_spoofed'] ) || ! is_bool( $value['allow_seo_block'] ) ) {
			return false;
		}
		if ( ! is_array( $value['categories'] ) || ! self::same_keys( $value['categories'], self::CATEGORIES ) ) {
			return false;
		}
		foreach ( $value['categories'] as $action ) {
			if ( ! in_array( $action, self::ACTIONS, true ) ) {
				return false;
			}
		}
		if ( ! is_array( $value['overrides'] ) ) {
			return false;
		}
		foreach ( $value['overrides'] as $bot_id => $action ) {
			if ( ! is_string( $bot_id ) || ! preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $bot_id ) || ! in_array( $action, self::ACTIONS, true ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * The stored policy if valid, else Open (blocks nothing).
	 *
	 * @param mixed $stored Value read from the database.
	 * @return array
	 */
	public static function effective( $stored ) {
		return self::is_valid( $stored ) ? $stored : self::preset( 'open' );
	}

	/**
	 * Whether an array has exactly these string keys.
	 *
	 * @param array    $value Array.
	 * @param string[] $keys  Expected keys.
	 * @return bool
	 */
	private static function same_keys( array $value, array $keys ) {
		if ( count( $value ) !== count( $keys ) ) {
			return false;
		}
		foreach ( $keys as $key ) {
			if ( ! array_key_exists( $key, $value ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * One preset.
	 *
	 * @param string   $name          Preset name.
	 * @param string[] $actions       Actions in CATEGORIES order.
	 * @param bool     $block_spoofed Spoof switch.
	 * @return array
	 */
	private static function build( $name, array $actions, $block_spoofed ) {
		return array(
			'schema_version'  => 1,
			'preset'          => $name,
			'customized'      => false,
			'categories'      => array_combine( self::CATEGORIES, $actions ),
			'overrides'       => array(),
			'block_spoofed'   => $block_spoofed,
			'allow_seo_block' => false,
		);
	}
}
