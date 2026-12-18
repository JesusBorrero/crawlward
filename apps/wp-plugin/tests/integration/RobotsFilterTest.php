<?php
/**
 * robots.txt filter and status.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

use Crawlward\Lifecycle\Uninstaller;
use Crawlward\Options;
use Crawlward\Policy\Policy;
use Crawlward\Policy\Robots;
use Crawlward\Registry\Store;
use WP_UnitTestCase;

class RobotsFilterTest extends WP_UnitTestCase {

	const WP_OUTPUT = "User-agent: *\nDisallow: /wp-admin/\n";

	private $physical = null;

	public function set_up() {
		parent::set_up();
		Uninstaller::delete_options();
		Store::install_bundled_if_newer();
		update_option( Options::POLICY, Policy::preset( 'balanced' ) );
	}

	public function tear_down() {
		if ( null !== $this->physical && file_exists( $this->physical ) ) {
			unlink( $this->physical );
		}
		Uninstaller::delete_options();
		parent::tear_down();
	}

	private static function enforce( $on ) {
		update_option( Options::SETTINGS, array_merge( Options::settings(), array( 'enforce' => $on ) ) );
	}

	public function test_filter_registered() {
		$this->assertSame( 100, has_filter( 'robots_txt', array( Robots::class, 'filter' ) ) );
	}

	public function test_block_appended_when_enforcing() {
		self::enforce( true );
		$out = apply_filters( 'robots_txt', self::WP_OUTPUT, '1' );
		$this->assertStringStartsWith( self::WP_OUTPUT, $out );
		$this->assertStringEndsWith( "Disallow: /\n# END Crawlward\n", $out );
		$this->assertStringStartsWith( self::WP_OUTPUT . "\n# BEGIN Crawlward\n", Robots::filter( self::WP_OUTPUT, '1' ) );
		$this->assertStringContainsString( "User-agent: GPTBot\n", $out );
		$this->assertStringContainsString( "User-agent: Google-Extended\n", $out );
	}

	public function test_unchanged_when_not_enforcing() {
		self::enforce( false );
		$this->assertSame( self::WP_OUTPUT, Robots::filter( self::WP_OUTPUT, '1' ) );
		$this->assertStringNotContainsString( 'Crawlward', apply_filters( 'robots_txt', self::WP_OUTPUT, '1' ) );
	}

	public function test_added_even_when_site_not_public() {
		self::enforce( true );
		$this->assertStringContainsString( '# BEGIN Crawlward', apply_filters( 'robots_txt', "User-agent: *\nDisallow: /\n", '0' ) );
	}

	public function test_status_virtual_with_preview_block() {
		self::enforce( false );
		$status = Robots::status();
		$this->assertSame( 'virtual', $status['mode'] );
		$this->assertStringContainsString( 'User-agent: GPTBot', $status['block'] );
		$this->assertArrayHasKey( 'CloudVertexBot', $status['conflicts'] );
	}

	public function test_status_physical() {
		$this->physical = ABSPATH . 'robots.txt';
		if ( file_exists( $this->physical ) ) {
			$this->physical = null;
			$this->markTestSkipped( 'A robots.txt already exists in ABSPATH.' );
		}
		file_put_contents( $this->physical, "User-agent: *\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$status = Robots::status();
		$this->assertSame( 'physical', $status['mode'] );
		$this->assertTrue( $status['training_signal'] );
		$this->assertStringContainsString( "User-agent: __usage_ai-training\nDisallow: /\n", $status['block'], 'The lines to copy have the signal too.' );
	}

	public function test_status_not_root() {
		add_filter(
			'pre_option_home',
			function () {
				return 'http://example.org/blog';
			}
		);
		$this->assertSame( 'not_root', Robots::status()['mode'] );
	}
}
