<?php
/**
 * Registry data in WordPress options. Runs on activation, plugin update and admin loads — never on a visitor's request.
 *
 * @package Crawlward
 */

namespace Crawlward\Registry;

use Crawlward\Options;
use Crawlward\Referrals\Tracking;

defined( 'ABSPATH' ) || exit;

/**
 * Writes crawlward_ranges_*, crawlward_registry_index and, last, the autoloaded crawlward_matcher,
 * so a half-finished install never activates.
 */
class Store {

	const FAILED_TRANSIENT = 'crawlward_registry_install_failed';

	/**
	 * Installs a registry document (T08 passes 'downloaded').
	 *
	 * @param array  $registry Registry document.
	 * @param string $source   'bundled' or 'downloaded'.
	 * @throws \InvalidArgumentException When the document cannot be compiled (nothing is written).
	 */
	public static function install( array $registry, $source = 'bundled' ) {
		$compiled = Compiler::compile( $registry, CRAWLWARD_VERSION );

		foreach ( $compiled['ranges'] as $bot_id => $cidrs ) {
			update_option( Options::RANGES_PREFIX . $bot_id, $cidrs, false );
		}
		foreach ( self::stored_range_options() as $name ) {
			if ( ! isset( $compiled['ranges'][ substr( $name, strlen( Options::RANGES_PREFIX ) ) ] ) ) {
				delete_option( $name );
			}
		}
		update_option( Options::REGISTRY_INDEX, $compiled['index'], false );
		Tracking::on_registry_change( get_option( Options::MATCHER ), $compiled['matcher'] );
		self::write_matcher( $compiled['matcher'] );

		$meta = get_option( Options::REGISTRY_META );
		$meta = is_array( $meta ) ? $meta : Options::defaults()[ Options::REGISTRY_META ]['value'];
		update_option(
			Options::REGISTRY_META,
			array_merge(
				$meta,
				array(
					'version' => $compiled['index']['version'],
					'source'  => (string) $source,
				)
			),
			false
		);

		/**
		 * Fires after registry data was installed.
		 *
		 * @param array $index The stored registry index.
		 */
		do_action( 'crawlward_registry_installed', $compiled['index'] );
	}

	/**
	 * Reads and checks a bundled snapshot.
	 *
	 * @param string $path Snapshot path; its checksum is in "$path.sha256".
	 * @return array
	 * @throws \RuntimeException When unreadable, tampered with or not JSON.
	 */
	public static function bundled( $path ) {
		if ( ! is_readable( $path ) || ! is_readable( $path . '.sha256' ) ) {
			throw new \RuntimeException( 'Bundled registry file is missing or unreadable.' );
		}
		$sidecar  = file_get_contents( $path . '.sha256' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin file.
		$expected = strtolower( (string) strtok( (string) $sidecar, " \t\r\n" ) );
		if ( ! hash_equals( $expected, (string) hash_file( 'sha256', $path ) ) ) {
			throw new \RuntimeException( 'Bundled registry file does not match its checksum.' );
		}
		$registry = json_decode( (string) file_get_contents( $path ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin file.
		if ( ! is_array( $registry ) ) {
			throw new \RuntimeException( 'Bundled registry file is not valid JSON.' );
		}
		return $registry;
	}

	/**
	 * Installs the bundled snapshot when nothing is installed, the stored data is damaged or has an older format, or the
	 * bundle is newer. Never throws.
	 *
	 * @param string|null $path Snapshot path (defaults to the bundled one; the parameter exists for tests).
	 * @return bool Whether it installed.
	 */
	public static function install_bundled_if_newer( $path = null ) {
		$path = null === $path ? CRAWLWARD_DIR . 'data/registry.snapshot.json' : $path;
		try {
			$registry = self::bundled( $path );
			$matcher  = get_option( Options::MATCHER );
			$version  = isset( $registry['version'] ) && is_string( $registry['version'] ) ? $registry['version'] : '';
			if ( is_array( $matcher ) && self::intact( $matcher ) && ! Compiler::is_newer( $version, isset( $matcher['registry_version'] ) ? $matcher['registry_version'] : null ) ) {
				delete_transient( self::FAILED_TRANSIENT );
				return false;
			}
			self::install( $registry, 'bundled' );
			delete_transient( self::FAILED_TRANSIENT );
			return true;
		} catch ( \Throwable $e ) {
			set_transient( self::FAILED_TRANSIENT, $e->getMessage(), HOUR_IN_SECONDS );
			if ( false === get_option( Options::MATCHER ) ) {
				// Autoloaded stand-in that matches nothing, so visitor requests do not query for the missing option.
				add_option( Options::MATCHER, array( 'regex' => null ), '', true );
			}
			return false;
		}
	}

	/**
	 * Admin-load check: install when missing or damaged, refresh after a plugin update (FTP/upload updates included).
	 */
	public static function ensure_current() {
		if ( false !== get_transient( self::FAILED_TRANSIENT ) ) {
			return;
		}
		$matcher = get_option( Options::MATCHER );
		if ( ! is_array( $matcher ) ) {
			self::install_bundled_if_newer();
			return;
		}
		if ( isset( $matcher['plugin_version'] ) && CRAWLWARD_VERSION === $matcher['plugin_version'] && self::intact( $matcher ) ) {
			return;
		}
		self::install_bundled_if_newer();
		if ( false !== get_transient( self::FAILED_TRANSIENT ) ) {
			return; // Retry once the transient expires.
		}
		$matcher = get_option( Options::MATCHER );
		if ( is_array( $matcher ) && ( ! isset( $matcher['plugin_version'] ) || CRAWLWARD_VERSION !== $matcher['plugin_version'] ) ) {
			$matcher['plugin_version'] = CRAWLWARD_VERSION;
			self::write_matcher( $matcher );
		}
	}

	/**
	 * Handler for upgrader_process_complete: refresh when this plugin was updated.
	 *
	 * @param mixed $upgrader Upgrader instance (unused).
	 * @param mixed $extra    Hook data: type, plugins.
	 */
	public static function on_upgrade( $upgrader, $extra ) {
		if ( ! is_array( $extra ) || ! isset( $extra['type'] ) || 'plugin' !== $extra['type'] || empty( $extra['plugins'] ) ) {
			return;
		}
		if ( in_array( plugin_basename( CRAWLWARD_FILE ), (array) $extra['plugins'], true ) ) {
			self::install_bundled_if_newer();
		}
	}

	/**
	 * Whether the stored list is complete and usable: current format, a pattern that compiles, an undamaged index,
	 * and the IP ranges of every bot that has them.
	 *
	 * @param array $matcher Stored matcher.
	 * @return bool
	 */
	private static function intact( array $matcher ) {
		return self::current_format( $matcher )
			&& isset( $matcher['regex'] ) && is_string( $matcher['regex'] )
			&& false !== @preg_match( $matcher['regex'], '' ) // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a damaged pattern is the thing being checked.
			&& Index::intact()
			&& self::ranges_intact();
	}

	/**
	 * Whether every bot marked has_ranges has a stored list of CIDR strings. One query for all range options.
	 *
	 * @return bool
	 */
	private static function ranges_intact() {
		global $wpdb;
		$index = get_option( Options::REGISTRY_INDEX );
		$like  = $wpdb->esc_like( Options::RANGES_PREFIX ) . '%';
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s", $like ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- all range options in one read.
		$have  = array();
		foreach ( (array) $rows as $row ) {
			$have[ $row['option_name'] ] = maybe_unserialize( $row['option_value'] );
		}
		foreach ( $index['bots'] as $bot_id => $bot ) {
			if ( empty( $bot['has_ranges'] ) ) {
				continue;
			}
			$cidrs = isset( $have[ Options::RANGES_PREFIX . $bot_id ] ) ? $have[ Options::RANGES_PREFIX . $bot_id ] : null;
			if ( ! is_array( $cidrs ) || array() === $cidrs || count( array_filter( $cidrs, 'is_string' ) ) !== count( $cidrs ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Whether a stored matcher was written in the current option format (absent = format 1).
	 *
	 * @param array $matcher Stored matcher.
	 * @return bool
	 */
	private static function current_format( array $matcher ) {
		return ( isset( $matcher['format'] ) ? (int) $matcher['format'] : 1 ) === Compiler::FORMAT;
	}

	/**
	 * Writes the matcher as an autoloaded option (it is the only option the human request path reads).
	 *
	 * @param array $matcher Matcher value.
	 */
	private static function write_matcher( array $matcher ) {
		if ( false === get_option( Options::MATCHER ) ) {
			add_option( Options::MATCHER, $matcher, '', true );
			return;
		}
		update_option( Options::MATCHER, $matcher, true );
	}

	/**
	 * Names of every stored crawlward_ranges_* option.
	 *
	 * @return string[]
	 */
	public static function stored_range_options() {
		global $wpdb;
		$like = $wpdb->esc_like( Options::RANGES_PREFIX ) . '%';
		return $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- option names by prefix; no API for that.
	}
}
