<?php
/**
 * @package Crawlward
 */

namespace Crawlward\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The plugin header, readme.txt and package.json tell WordPress.org the same things.
 */
class HeaderTest extends TestCase {

	private static function root() {
		return dirname( __DIR__, 2 ) . '/';
	}

	/** "Name: value" lines of a file's header, as WordPress reads them. */
	private static function fields( $file ) {
		$text = (string) file_get_contents( self::root() . $file );
		preg_match_all( '/^[ \t\/*#@]*([A-Za-z][A-Za-z ]+):[ \t]*(.+)$/m', $text, $m, PREG_SET_ORDER );
		$fields = array();
		foreach ( $m as $line ) {
			$key = trim( $line[1] );
			if ( ! isset( $fields[ $key ] ) ) {
				$fields[ $key ] = trim( $line[2] );
			}
		}
		return $fields;
	}

	private static function readme() {
		return (string) file_get_contents( self::root() . 'readme.txt' );
	}

	public function test_name_matches_the_readme_title() {
		$this->assertSame( 1, preg_match( '/^=== (.+) ===$/m', self::readme(), $m ) );
		$this->assertSame( 'Crawlward – AI Bot Analytics, Blocker & llms.txt', $m[1] );
		$this->assertSame( $m[1], self::fields( 'crawlward.php' )['Plugin Name'] );
	}

	public function test_plugin_uri_and_no_author_uri() {
		$header = self::fields( 'crawlward.php' );
		$this->assertSame( 'https://crawlward.com', $header['Plugin URI'] );
		$this->assertArrayNotHasKey( 'Author URI', $header );
	}

	public function test_one_version_everywhere() {
		$header  = self::fields( 'crawlward.php' );
		$readme  = self::fields( 'readme.txt' );
		$package = json_decode( (string) file_get_contents( self::root() . 'package.json' ), true );
		$this->assertSame( 1, preg_match( "/define\\( 'CRAWLWARD_VERSION', '([^']+)' \\);/", (string) file_get_contents( self::root() . 'crawlward.php' ), $m ) );
		$this->assertSame( '0.1.0', $header['Version'] );
		$this->assertSame( $header['Version'], $m[1] );
		$this->assertSame( $header['Version'], $readme['Stable tag'] );
		$this->assertSame( $header['Version'], $package['version'] );
	}

	public function test_requirements_agree() {
		$header = self::fields( 'crawlward.php' );
		$readme = self::fields( 'readme.txt' );
		$this->assertSame( '6.4', $readme['Requires at least'] );
		$this->assertSame( '7.2', $readme['Tested up to'] );
		$this->assertSame( '7.4', $readme['Requires PHP'] );
		$this->assertSame( $readme['Requires at least'], $header['Requires at least'] );
		$this->assertSame( $readme['Requires PHP'], $header['Requires PHP'] );
		$this->assertSame( 'GPLv2 or later', $readme['License'] );
	}

	public function test_readme_names_every_outside_address() {
		foreach ( array(
			'https://crawlward.com/privacy',
			'https://crawlward.com/terms',
			'https://registry.crawlward.com/registry.json',
			'https://ping.crawlward.com/v1/ping',
			'security@crawlward.com',
			'https://wordpress.org/support/plugin/crawlward/',
		) as $needle ) {
			$this->assertStringContainsString( $needle, self::readme() );
		}
	}

	public function test_readme_has_the_wordpress_org_sections() {
		foreach ( array( 'Description', 'Installation', 'Frequently Asked Questions', 'Screenshots', 'Changelog' ) as $section ) {
			$this->assertStringContainsString( "== {$section} ==", self::readme() );
		}
		$this->assertLessThanOrEqual( 5, count( explode( ',', self::fields( 'readme.txt' )['Tags'] ) ) );
	}
}
