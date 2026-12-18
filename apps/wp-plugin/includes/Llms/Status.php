<?php
/**
 * Why /llms.txt is or is not Crawlward's, for the Rules and Health screens.
 *
 * @package Crawlward
 */

namespace Crawlward\Llms;

use Crawlward\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Computed whether or not the switch is on (preview).
 */
class Status {

	/**
	 * Full status.
	 *
	 * @return array{enabled: bool, mode: string, conflicts: string[], check: ?array}
	 */
	public static function get() {
		return array(
			'enabled'   => Options::flag( Options::settings(), 'llms_txt' ),
			'mode'      => self::mode(),
			'conflicts' => self::conflicts(),
			'check'     => self::check(),
		);
	}

	/**
	 * First that applies: discouraged (anything but a public site), physical, not_root, plain_permalinks, else virtual (we can serve).
	 *
	 * @return string
	 */
	public static function mode() {
		if ( '1' !== (string) get_option( 'blog_public' ) ) { // '0' Reading setting; negative values: private-site plugins.
			return 'discouraged';
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		if ( file_exists( get_home_path() . 'llms.txt' ) || file_exists( ABSPATH . 'llms.txt' ) ) {
			return 'physical';
		}
		if ( '' !== trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' ) ) {
			return 'not_root';
		}
		global $wp_rewrite;
		// /index.php/… permalinks: the web server never hands /llms.txt to WordPress either.
		if ( '' === (string) get_option( 'permalink_structure' ) || ( $wp_rewrite instanceof \WP_Rewrite && $wp_rewrite->using_index_permalinks() ) ) {
			return 'plain_permalinks';
		}
		return 'virtual';
	}

	/**
	 * Known llms.txt generators that are active and switched on.
	 *
	 * @return string[]
	 */
	public static function conflicts() {
		return self::detect(
			array(
				'yoast_active'     => defined( 'WPSEO_VERSION' ),
				'wpseo'            => get_option( 'wpseo' ),
				'rank_math_active' => class_exists( 'RankMath' ),
				'rank_math_mods'   => get_option( 'rank_math_modules' ),
				'aioseo_active'    => defined( 'AIOSEO_VERSION' ),
				'aioseo_options'   => get_option( 'aioseo_options' ),
				'website_llms_txt' => defined( 'WEBSITE_LLMS_TXT_VERSION' ),
			)
		);
	}

	/**
	 * Pure: generator ids from plugin signals (see conflicts()).
	 *
	 * @param array $s Signals.
	 * @return string[]
	 */
	public static function detect( array $s ) {
		$found = array();
		if ( $s['yoast_active'] && is_array( $s['wpseo'] ) && ! empty( $s['wpseo']['enable_llms_txt'] ) ) {
			$found[] = 'yoast';
		}
		if ( $s['rank_math_active'] && is_array( $s['rank_math_mods'] ) && in_array( 'llms-txt', $s['rank_math_mods'], true ) ) {
			$found[] = 'rank_math';
		}
		$aioseo = is_string( $s['aioseo_options'] ) ? json_decode( $s['aioseo_options'], true ) : $s['aioseo_options'];
		if ( $s['aioseo_active'] && ! empty( $aioseo['sitemap']['llms']['enable'] ) ) {
			$found[] = 'aioseo';
		}
		if ( $s['website_llms_txt'] ) {
			$found[] = 'website_llms_txt';
		}
		return $found;
	}

	/**
	 * Last stored live check, or null when there is none or it is damaged.
	 *
	 * @return array|null
	 */
	private static function check() {
		$check = get_option( Check::OPTION, null );
		$valid = isset( $check['result'], $check['http'], $check['time'] ) && in_array( $check['result'], array( 'ours', 'other', 'missing', 'error' ), true )
			&& is_int( $check['http'] ) && null !== Options::time( $check['time'] );
		return $valid ? $check : null;
	}
}
