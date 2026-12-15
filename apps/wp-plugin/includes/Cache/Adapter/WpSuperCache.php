<?php
/**
 * WP Super Cache (checked against 3.1.7).
 *
 * @package Crawlward
 */

namespace Crawlward\Cache\Adapter;

use Crawlward\Cache\Adapter;
use Crawlward\Cache\AdapterError;

defined( 'ABSPATH' ) || exit;

/**
 * Its "Rejected User Agents" setting does not stop stored pages from being served, so the tokens go into a setting of
 * our own in wp-cache-config.php, read by includes/Cache/wpsc-addon.php. The user's list is never touched.
 */
class WpSuperCache implements Adapter {

	const SETTING = 'crawlward_uncached_user_agents';

	const ADDON = 'includes/Cache/wpsc-addon.php';

	const NOT_WRITABLE = 'wp-cache-config.php is not writable';

	/** {@inheritDoc} */
	public function id() {
		return 'wp-super-cache';
	}

	/** {@inheritDoc} */
	public function name() {
		return 'WP Super Cache';
	}

	/** {@inheritDoc} */
	public function basename() {
		return 'wp-super-cache/wp-cache.php';
	}

	/** {@inheritDoc} */
	public function active() {
		return function_exists( 'wpsc_init' ) && function_exists( 'wp_cache_setting' ) && function_exists( 'wp_cache_replace_line' );
	}

	/** {@inheritDoc} */
	public function problem() {
		return ! empty( $GLOBALS['super_cache_enabled'] ) && ! empty( $GLOBALS['wp_cache_mod_rewrite'] )
			? 'WP Super Cache\'s "Expert" delivery ignores user agents; choose "Simple" in its Advanced settings'
			: null;
	}

	/**
	 * Every plain token works.
	 *
	 * @param string $token Token.
	 * @return bool
	 */
	public function accepts( $token ) {
		return true;
	}

	/**
	 * Read from the file, not from the variable: WP-CLI loads plugins inside a function, where it is not global.
	 *
	 * @return string[]
	 */
	public function current() {
		if ( 1 !== preg_match( '/^ *\$' . self::SETTING . ' = array \((.*)\);\s*$/m', self::read(), $line ) ) {
			return array();
		}
		preg_match_all( "/'([^']*)'/", $line[1], $tokens );
		return $tokens[1];
	}

	/**
	 * Saves the tokens and registers the add-on, or removes both lines again.
	 *
	 * @param string[] $tokens New list.
	 * @throws AdapterError When wp-cache-config.php cannot be changed.
	 */
	public function write( array $tokens ) {
		$file = self::file();
		if ( ! is_file( $file ) || ! is_writable( $file ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable
			throw new AdapterError( self::NOT_WRITABLE ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- recorded, never printed.
		}
		$addon   = self::addon( dirname( __DIR__, 3 ), ABSPATH ); // Not CRAWLWARD_DIR: uninstall.php runs without it.
		$plugins = isset( $GLOBALS['wpsc_plugins'] ) && is_array( $GLOBALS['wpsc_plugins'] ) ? $GLOBALS['wpsc_plugins'] : array();
		$others  = array_values( array_diff( $plugins, array( $addon ) ) );
		if ( array() !== $tokens && ! file_exists( ABSPATH . $addon ) ) {
			throw new AdapterError( 'the plugins folder is outside the WordPress folder' );
		}
		self::set( self::SETTING, array_values( $tokens ), $file );
		self::set( 'wpsc_plugins', array() === $tokens ? $others : array_merge( $others, array( $addon ) ), $file );

		if ( array_values( $tokens ) !== $this->current() ) {
			throw new AdapterError( self::NOT_WRITABLE ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- recorded, never printed.
		}
	}

	/**
	 * The add-on's path as WP Super Cache wants it: relative to the WordPress folder. Outside of it, the full path.
	 *
	 * @param string $plugin    Crawlward's folder.
	 * @param string $wordpress WordPress folder.
	 * @return string
	 */
	public static function addon( $plugin, $wordpress ) {
		$addon     = trailingslashit( wp_normalize_path( $plugin ) ) . self::ADDON;
		$wordpress = trailingslashit( wp_normalize_path( $wordpress ) );
		return 0 === strpos( $addon, $wordpress ) ? substr( $addon, strlen( $wordpress ) ) : $addon;
	}

	/**
	 * Path of wp-cache-config.php.
	 *
	 * @return string
	 */
	private static function file() {
		return isset( $GLOBALS['wp_cache_config_file'] ) && is_string( $GLOBALS['wp_cache_config_file'] ) ? $GLOBALS['wp_cache_config_file'] : '';
	}

	/**
	 * Contents of wp-cache-config.php.
	 *
	 * @return string
	 */
	private static function read() {
		return is_readable( self::file() ) ? (string) file_get_contents( self::file() ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
	}

	/**
	 * Writes one list setting; an empty list removes its line.
	 *
	 * @param string   $name  Variable name.
	 * @param string[] $value List.
	 * @param string   $file  Path of wp-cache-config.php.
	 * @throws AdapterError When WP Super Cache reports a failure.
	 */
	private static function set( $name, array $value, $file ) {
		if ( array() === $value ) {
			unset( $GLOBALS[ $name ] );
			$done = 1 !== preg_match( '/^ *\$' . $name . '\b/m', self::read() ) || wp_cache_replace_line( '^ *\$' . $name, '', $file );
		} else {
			$done = wp_cache_setting( $name, $value );
		}
		if ( ! $done ) {
			throw new AdapterError( self::NOT_WRITABLE ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- recorded, never printed.
		}
	}
}
