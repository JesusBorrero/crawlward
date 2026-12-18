<?php
/**
 * llms.txt status.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

use Crawlward\Llms\Status;
use Crawlward\Options;
use WP_UnitTestCase;

class LlmsStatusTest extends WP_UnitTestCase {

	/** @var string|null Temporary physical llms.txt. */
	private $physical = null;

	public function set_up() {
		parent::set_up();
		$this->set_permalink_structure( '/%postname%/' );
	}

	public function tear_down() {
		if ( null !== $this->physical && file_exists( $this->physical ) ) {
			unlink( $this->physical ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
		}
		parent::tear_down();
	}

	public function test_virtual() {
		$this->assertSame( 'virtual', Status::mode() );
	}

	public function test_discouraged_beats_physical() {
		$this->make_physical();
		$this->assertSame( 'physical', Status::mode() );
		update_option( 'blog_public', '0' );
		$this->assertSame( 'discouraged', Status::mode() );
	}

	public function test_private_site_values_are_discouraged() {
		foreach ( array( '-1', '-2', '' ) as $value ) {
			update_option( 'blog_public', $value );
			$this->assertSame( 'discouraged', Status::mode(), var_export( $value, true ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export
		}
		update_option( 'blog_public', '1' );
		$this->assertSame( 'virtual', Status::mode() );
	}

	public function test_not_root() {
		add_filter(
			'pre_option_home',
			function () {
				return 'http://example.org/blog';
			}
		);
		$this->assertSame( 'not_root', Status::mode() );
	}

	public function test_plain_permalinks() {
		$this->set_permalink_structure( '' );
		$this->assertSame( 'plain_permalinks', Status::mode() );
	}

	public function test_index_permalinks_count_as_not_routed() {
		$this->set_permalink_structure( '/index.php/%postname%/' );
		$this->assertSame( 'plain_permalinks', Status::mode() );
	}

	public function test_conflicts_from_active_plugins() {
		self::activate_stand_ins();
		$this->assertSame( array(), Status::conflicts() );
		update_option( 'rank_math_modules', array( 'llms-txt' ) );
		update_option( 'wpseo', array( 'enable_llms_txt' => true ) );
		$this->assertSame( array( 'yoast', 'rank_math' ), Status::conflicts() );
	}

	public function test_get_shape() {
		$status = Status::get();
		$this->assertSame( array( 'enabled', 'mode', 'conflicts', 'check' ), array_keys( $status ) );
		$this->assertFalse( $status['enabled'] );
		update_option( Options::SETTINGS, array_merge( Options::settings(), array( 'llms_txt' => 'true' ) ) );
		$this->assertTrue( Status::get()['enabled'] );
		$this->assertSame( 'virtual', Status::get()['mode'] );
	}

	/** Yoast and Rank Math look active for the rest of the run; inert without their options. */
	public static function activate_stand_ins() {
		if ( ! defined( 'WPSEO_VERSION' ) ) {
			define( 'WPSEO_VERSION', 'test' );
		}
		if ( ! class_exists( 'RankMath' ) ) {
			eval( 'final class RankMath {}' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- test stand-in for an active Rank Math.
		}
	}

	private function make_physical() {
		$this->physical = ABSPATH . 'llms.txt';
		if ( file_exists( $this->physical ) ) {
			$this->physical = null;
			$this->markTestSkipped( 'An llms.txt already exists in ABSPATH.' );
		}
		file_put_contents( $this->physical, "# Mine\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	}
}
