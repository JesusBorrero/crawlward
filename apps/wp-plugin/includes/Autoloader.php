<?php
/**
 * PSR-4 style autoloader for the plugin's own classes (no Composer at runtime).
 *
 * @package Crawlward
 */

namespace Crawlward;

defined( 'ABSPATH' ) || exit;

/**
 * Maps `Prefix\A\B` to `{base_dir}/A/B.php`.
 */
class Autoloader {

	/**
	 * Registers a loader for one namespace prefix.
	 *
	 * @param string $base_dir Directory holding the namespace's classes.
	 * @param string $prefix   Namespace prefix, with trailing backslash.
	 */
	public static function register( $base_dir, $prefix = 'Crawlward\\' ) {
		$base_dir = rtrim( $base_dir, '/\\' ) . '/';
		spl_autoload_register(
			function ( $class_name ) use ( $base_dir, $prefix ) {
				if ( 0 !== strpos( $class_name, $prefix ) ) {
					return;
				}
				$file = $base_dir . str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) ) . '.php';
				if ( is_readable( $file ) ) {
					require $file;
				}
			}
		);
	}
}
