<?php
/**
 * Option names and defaults (SPEC §7.5).
 *
 * @package Crawlward
 */

namespace Crawlward;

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
					'version'   => null,
					'etag'      => null,
					'last_sync' => null,
					'source'    => null,
				),
				'autoload' => false,
			),
			self::CACHE_INTEGRATION => array(
				'value'    => array(),
				'autoload' => false,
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
	 * Balanced preset, identical to PRESETS.balanced in @crawlward/shared (checked by OptionsTest).
	 *
	 * @return array
	 */
	private static function balanced_policy() {
		return array(
			'schema_version'  => 1,
			'preset'          => 'balanced',
			'customized'      => false,
			'categories'      => array(
				'training'   => 'block',
				'ai_search'  => 'allow',
				'user_fetch' => 'allow',
				'seo_search' => 'allow',
				'ai_other'   => 'allow',
				'scraper'    => 'block',
			),
			'overrides'       => array(),
			'block_spoofed'   => true,
			'allow_seo_block' => false,
		);
	}

	/**
	 * Settings defaults.
	 *
	 * @return array
	 */
	private static function default_settings() {
		return array(
			'retention_days' => 30,
			'email_enabled'  => false,
			'trusted_header' => null,
			'usage_ping'     => false,
			'llms_txt'       => false,
		);
	}
}
