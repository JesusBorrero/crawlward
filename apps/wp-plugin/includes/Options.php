<?php
/**
 * Option names and defaults (SPEC §7.5).
 *
 * @package Crawlward
 */

namespace Crawlward;

use Crawlward\Policy\Policy;

defined( 'ABSPATH' ) || exit;

/**
 * Defaults are plain arrays; WordPress serializes them.
 */
class Options {

	const POLICY            = 'crawlward_policy';
	const SETTINGS          = 'crawlward_settings';
	const REGISTRY_META     = 'crawlward_registry_meta';
	const CACHE_INTEGRATION = 'crawlward_cache_integration';
	const DB_VERSION        = 'crawlward_db_version';
	const MATCHER           = 'crawlward_matcher';
	const REGISTRY_INDEX    = 'crawlward_registry_index';
	const RANGES_PREFIX     = 'crawlward_ranges_';
	const ROLLUP_LAST_DAY   = 'crawlward_rollup_last_day';
	const SPOOF_GATE        = 'crawlward_spoof_gate';
	const REFERRALS_SINCE   = 'crawlward_referrals_since';
	const REFERRAL_CHECK    = 'crawlward_referral_check';

	/** When the daily totals were last rebuilt, and last tried: finished, attempted (Unix times). */
	const ROLLUP_STATUS = 'crawlward_rollup_status';

	/** Operator => Unix time its suggestion was dismissed. */
	const DISMISSED = 'crawlward_dismissed_suggestions';

	/** completed_at: Unix time. */
	const ONBOARDING = 'crawlward_onboarding';

	/** What the weekly email remembers (Email\State). */
	const EMAIL = 'crawlward_email';

	/** Operator => first local day its visitors could be recognised, for those a registry update added. */
	const REFERRAL_OPERATORS_SINCE = 'crawlward_referral_operators_since';

	/**
	 * Every option this plugin adds on activation, with its default value and autoload flag.
	 *
	 * @return array<string,array{value:mixed,autoload:bool}>
	 */
	public static function defaults() {
		return array(
			self::POLICY            => array(
				'value'    => self::balanced_policy(),
				'autoload' => true,
			),
			self::SETTINGS          => array(
				'value'    => self::default_settings(),
				'autoload' => true,
			),
			self::REGISTRY_META     => array(
				'value'    => array(
					'version'          => null,
					'etag'             => null,
					'last_sync'        => null,
					'source'           => null,
					'last_attempt'     => null,
					'last_error'       => null,
					'signature_failed' => false,
				),
				'autoload' => false,
			),
			self::CACHE_INTEGRATION => array(
				'value'    => array(),
				'autoload' => false,
			),
			self::SPOOF_GATE        => array(
				'value'    => array(),
				'autoload' => true,
			),
		);
	}

	/**
	 * Stored settings overlaid on the defaults; anything that is not an array yields the defaults.
	 * Unknown keys are kept so settings added by newer code survive.
	 *
	 * @param mixed $stored Value read from the database.
	 * @return array
	 */
	public static function merge_settings( $stored ) {
		$defaults = self::default_settings();
		return is_array( $stored ) ? array_merge( $defaults, $stored ) : $defaults;
	}

	/**
	 * Current settings, always complete.
	 *
	 * @return array
	 */
	public static function settings() {
		return self::merge_settings( get_option( self::SETTINGS ) );
	}

	/**
	 * Changes some settings and checks that they were stored. Creates the option first when it is missing: what reacts
	 * to a settings change listens to updates only.
	 *
	 * @param array $changes Setting => value.
	 * @return bool
	 */
	public static function update_settings( array $changes ) {
		if ( false === get_option( self::SETTINGS ) ) {
			add_option( self::SETTINGS, self::default_settings(), '', true );
		}
		$settings = array_merge( self::settings(), $changes );
		update_option( self::SETTINGS, $settings );
		return get_option( self::SETTINGS ) === $settings;
	}

	/**
	 * Whether blocking is switched on. Accepts the strings WP-CLI writes ('true', '1', 'on', 'yes').
	 *
	 * @param array $settings Settings (see settings()).
	 * @return bool
	 */
	public static function enforcing( array $settings ) {
		return self::flag( $settings, 'enforce' );
	}

	/**
	 * Whether a boolean setting is on. Accepts the strings WP-CLI writes ('true', '1', 'on', 'yes').
	 *
	 * @param array  $settings Settings (see settings()).
	 * @param string $key      Setting name.
	 * @return bool
	 */
	public static function flag( array $settings, $key ) {
		$value = isset( $settings[ $key ] ) ? $settings[ $key ] : false;
		return is_scalar( $value ) && true === filter_var( $value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
	}

	/**
	 * Balanced preset, identical to PRESETS.balanced in @crawlward/shared (checked by OptionsTest).
	 *
	 * @return array
	 */
	private static function balanced_policy() {
		return Policy::preset( 'balanced' );
	}

	/**
	 * Settings defaults.
	 *
	 * @return array
	 */
	private static function default_settings() {
		return array(
			'retention_days'    => 30,
			'email_enabled'     => false,
			'trusted_header'    => null,
			'usage_ping'        => false,
			'llms_txt'          => false,
			'enforce'           => false,
			'registry_sync'     => true,
			'cache_autoconfig'  => false,
			'referral_tracking' => true,
			'rules_confirmed'   => false, // The owner chose rules at least once (Policy\Writer).
		);
	}

	/**
	 * A stored Unix time, or null when it is not one.
	 *
	 * @param mixed $value Stored value.
	 * @return int|null
	 */
	public static function time( $value ) {
		return is_int( $value ) && $value >= 0 ? $value : null;
	}
}
