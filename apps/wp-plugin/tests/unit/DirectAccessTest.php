<?php
/**
 * @package Crawlward
 */

namespace Crawlward\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Every shipped PHP file refuses to run when opened directly by its URL.
 */
class DirectAccessTest extends TestCase {

	private static function root() {
		return dirname( __DIR__, 2 ) . '/';
	}

	/** @return string[] includes/**.php, relative to the plugin. */
	private static function files() {
		$files = array();
		$it    = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( self::root() . 'includes', \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $it as $file ) {
			if ( 'php' === $file->getExtension() ) {
				$files[] = substr( str_replace( '\\', '/', $file->getPathname() ), strlen( self::root() ) );
			}
		}
		sort( $files );
		return $files;
	}

	/** The first statement after the opening tag, the namespace and the doc block. */
	private static function first_statement( $code ) {
		$statements = array();
		foreach ( token_get_all( $code ) as $token ) {
			$skip = is_array( $token ) && in_array( $token[0], array( T_OPEN_TAG, T_COMMENT, T_DOC_COMMENT, T_WHITESPACE ), true );
			if ( array() === $statements && $skip ) {
				continue; // Only what comes before the first statement.
			}
			if ( is_array( $token ) && in_array( $token[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ) {
				continue;
			}
			$statements[] = $token;
		}
		$text = '';
		foreach ( $statements as $token ) {
			$text .= is_array( $token ) ? $token[1] : $token;
		}
		$text = preg_replace( '/^namespace\s+[^;]+;\s*/', '', $text );
		$text = ltrim( $text );
		$text = preg_replace( '/^(use\s+[^;]+;\s*)+/', '', $text );
		return $text;
	}

	public function test_every_included_file_exits_without_wordpress() {
		$this->assertGreaterThan( 50, count( self::files() ) );
		foreach ( self::files() as $file ) {
			$this->assertStringStartsWith( "defined( 'ABSPATH' ) || exit;", self::first_statement( (string) file_get_contents( self::root() . $file ) ), $file );
		}
	}

	public function test_main_file_exits_without_wordpress() {
		$this->assertStringStartsWith( "defined( 'ABSPATH' ) || exit;", self::first_statement( (string) file_get_contents( self::root() . 'crawlward.php' ) ) );
	}

	public function test_uninstall_runs_only_for_wordpress_uninstalling() {
		$this->assertStringStartsWith( "defined( 'WP_UNINSTALL_PLUGIN' ) || exit;", self::first_statement( (string) file_get_contents( self::root() . 'uninstall.php' ) ) );
	}
}
