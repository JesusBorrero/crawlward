<?php
/**
 * Registry data installed into options.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

use Crawlward\Lifecycle\Uninstaller;
use Crawlward\Options;
use Crawlward\Referrals\Sources;
use Crawlward\Plugin;
use Crawlward\Registry\Store;
use WP_UnitTestCase;

class RegistryStoreTest extends WP_UnitTestCase {

	private $temp_files = array();

	public function set_up() {
		parent::set_up();
		Uninstaller::delete_options();
	}

	public function tear_down() {
		foreach ( $this->temp_files as $file ) {
			if ( file_exists( $file ) ) {
				unlink( $file );
			}
		}
		Uninstaller::delete_options();
		parent::tear_down();
	}

	private static function snapshot_path() {
		return CRAWLWARD_DIR . 'data/registry.snapshot.json';
	}

	private static function snapshot() {
		return Store::bundled( self::snapshot_path() );
	}

	private static function versioned( $version ) {
		$registry            = self::snapshot();
		$registry['version'] = $version;
		return $registry;
	}

	private static function autoload_of( $name ) {
		global $wpdb;
		return $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", $name ) );
	}

	private static function range_options() {
		global $wpdb;
		$names = $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'crawlward\\_ranges\\_%'" );
		sort( $names );
		return $names;
	}

	/** A temp copy of the snapshot whose sidecar holds the given hash (null = correct hash). */
	private function temp_snapshot( $hash = null ) {
		$path = get_temp_dir() . 'crawlward-test-' . wp_generate_password( 8, false ) . '.json';
		copy( self::snapshot_path(), $path );
		file_put_contents( $path . '.sha256', ( null === $hash ? hash_file( 'sha256', $path ) : $hash ) . '  registry.snapshot.json' . "\n" );
		$this->temp_files[] = $path;
		$this->temp_files[] = $path . '.sha256';
		return $path;
	}

	public function test_install_writes_three_option_kinds() {
		update_option(
			Options::REGISTRY_META,
			array(
				'version'   => null,
				'etag'      => 'abc',
				'last_sync' => 123,
				'source'    => null,
			),
			false
		);
		$snapshot = self::snapshot();
		Store::install( $snapshot );

		$matcher = get_option( Options::MATCHER );
		$this->assertSame( $snapshot['version'], $matcher['registry_version'] );
		$this->assertSame( CRAWLWARD_VERSION, $matcher['plugin_version'] );
		$this->assertIsString( $matcher['regex'] );
		$this->assertContains( self::autoload_of( Options::MATCHER ), array( 'yes', 'on', 'auto-on' ) );
		$this->assertContains( self::autoload_of( Options::REGISTRY_INDEX ), array( 'no', 'off', 'auto-off', 'auto' ) );
		$this->assertContains( self::autoload_of( Options::RANGES_PREFIX . 'googlebot' ), array( 'no', 'off', 'auto-off', 'auto' ) );

		$expected = array();
		foreach ( $snapshot['bots'] as $bot ) {
			if ( ! empty( $bot['ip_ranges'] ) ) {
				$expected[] = Options::RANGES_PREFIX . $bot['id'];
			}
		}
		sort( $expected );
		$this->assertSame( $expected, self::range_options() );

		$meta = get_option( Options::REGISTRY_META );
		$this->assertSame( $snapshot['version'], $meta['version'] );
		$this->assertSame( 'bundled', $meta['source'] );
		$this->assertSame( 'abc', $meta['etag'] );
		$this->assertSame( 123, $meta['last_sync'] );
	}

	public function test_install_removes_stale_ranges() {
		$registry           = self::snapshot();
		$registry['bots'][] = array(
			'id'        => 'zz-test',
			'operator'  => 'unknown',
			'category'  => 'scraper',
			'ua_tokens' => array( 'ZzTestBot' ),
			'ip_ranges' => array( '203.0.113.0/24' ),
		);
		Store::install( $registry );
		$this->assertSame( array( '203.0.113.0/24' ), get_option( 'crawlward_ranges_zz-test' ) );
		Store::install( self::snapshot() );
		$this->assertFalse( get_option( 'crawlward_ranges_zz-test' ) );
	}

	public function test_downloaded_source_recorded() {
		Store::install( self::snapshot(), 'downloaded' );
		$this->assertSame( 'downloaded', get_option( Options::REGISTRY_META )['source'] );
	}

	public function test_invalid_registry_changes_nothing() {
		Store::install( self::snapshot() );
		$before = get_option( Options::MATCHER );
		try {
			Store::install( array( 'version' => 'x' ) );
			$this->fail( 'expected InvalidArgumentException' );
		} catch ( \InvalidArgumentException $e ) {
			$this->assertSame( $before, get_option( Options::MATCHER ) );
		}
	}

	public function test_bundled_not_installed_over_newer() {
		Store::install( self::versioned( '2099.01.01-test' ) );
		$this->assertFalse( Store::install_bundled_if_newer() );
		$this->assertSame( '2099.01.01-test', get_option( Options::MATCHER )['registry_version'] );
	}

	public function test_bundled_installed_when_nothing_installed() {
		$this->assertTrue( Store::install_bundled_if_newer() );
		$this->assertSame( self::snapshot()['version'], get_option( Options::MATCHER )['registry_version'] );
	}

	public function test_failed_install_sets_transient_and_keeps_old_matcher() {
		Store::install( self::versioned( '2000.01.01-old' ) );
		$this->assertFalse( Store::install_bundled_if_newer( $this->temp_snapshot( str_repeat( '0', 64 ) ) ) );
		$this->assertNotEmpty( get_transient( Store::FAILED_TRANSIENT ) );
		$this->assertSame( '2000.01.01-old', get_option( Options::MATCHER )['registry_version'] );

		delete_transient( Store::FAILED_TRANSIENT );
		$this->assertFalse( Store::install_bundled_if_newer( '/nonexistent/registry.json' ) );
		$this->assertNotEmpty( get_transient( Store::FAILED_TRANSIENT ) );
		$this->assertSame( '2000.01.01-old', get_option( Options::MATCHER )['registry_version'] );
	}

	public function test_successful_install_clears_failure_transient() {
		set_transient( Store::FAILED_TRANSIENT, 'old failure', HOUR_IN_SECONDS );
		$this->assertTrue( Store::install_bundled_if_newer( $this->temp_snapshot() ) );
		$this->assertFalse( get_transient( Store::FAILED_TRANSIENT ) );
	}

	public function test_ensure_current_reinstalls_on_plugin_version_change() {
		Store::install( self::versioned( '2000.01.01-old' ) );
		$matcher                   = get_option( Options::MATCHER );
		$matcher['plugin_version'] = '0.0.9';
		update_option( Options::MATCHER, $matcher );
		Store::ensure_current();
		$matcher = get_option( Options::MATCHER );
		$this->assertSame( self::snapshot()['version'], $matcher['registry_version'] );
		$this->assertSame( CRAWLWARD_VERSION, $matcher['plugin_version'] );
	}

	public function test_ensure_current_same_date_only_updates_plugin_version() {
		Store::install( self::snapshot() );
		$matcher                   = get_option( Options::MATCHER );
		$matcher['plugin_version'] = '0.0.9';
		$matcher['regex']          = '/sentinel/';
		update_option( Options::MATCHER, $matcher );
		Store::ensure_current();
		$matcher = get_option( Options::MATCHER );
		$this->assertSame( '/sentinel/', $matcher['regex'] );
		$this->assertSame( CRAWLWARD_VERSION, $matcher['plugin_version'] );
		$this->assertContains( self::autoload_of( Options::MATCHER ), array( 'yes', 'on', 'auto-on' ) );
	}

	/** Simulates data installed by pre-T06 code: no matcher format, index without names/robots tokens. */
	private static function downgrade_to_format_1() {
		$matcher = get_option( Options::MATCHER );
		unset( $matcher['format'] );
		update_option( Options::MATCHER, $matcher, true );
		$index = get_option( Options::REGISTRY_INDEX );
		foreach ( $index['bots'] as $id => $bot ) {
			unset( $index['bots'][ $id ]['robots'], $index['bots'][ $id ]['name'] );
		}
		update_option( Options::REGISTRY_INDEX, $index, false );
	}

	public function test_ensure_current_reinstalls_old_format() {
		Store::install( self::snapshot() );
		self::downgrade_to_format_1();
		Store::ensure_current();
		$this->assertSame( 5, get_option( Options::MATCHER )['format'] );
		$this->assertSame( array( 'GPTBot' ), get_option( Options::REGISTRY_INDEX )['bots']['gptbot']['robots'] );
	}

	public function test_format_2_matcher_rebuilt() {
		Store::install( self::snapshot() );
		$matcher           = get_option( Options::MATCHER );
		$matcher['format'] = 2;
		update_option( Options::MATCHER, $matcher, true );
		$index = get_option( Options::REGISTRY_INDEX );
		unset( $index['bots']['gptbot']['ua_tokens'] );
		update_option( Options::REGISTRY_INDEX, $index, false );
		Store::ensure_current();
		$this->assertSame( array( 'GPTBot' ), get_option( Options::REGISTRY_INDEX )['bots']['gptbot']['ua_tokens'] );
	}

	public function test_format_3_matcher_rebuilt() {
		Store::install_bundled_if_newer();
		$matcher           = get_option( Options::MATCHER );
		$matcher['format'] = 3;
		unset( $matcher['sources'] );
		update_option( Options::MATCHER, $matcher );
		$this->assertSame( array(), Sources::all() );
		Store::ensure_current();
		$this->assertSame( 'openai', Sources::all()['chatgpt.com'] );
	}

	public function test_format_4_matcher_rebuilt() {
		Store::install( self::snapshot() );
		$matcher           = get_option( Options::MATCHER );
		$matcher['format'] = 4;
		update_option( Options::MATCHER, $matcher, true );
		$index = get_option( Options::REGISTRY_INDEX );
		unset( $index['bots']['gptbot']['docs_url'] );
		update_option( Options::REGISTRY_INDEX, $index, false );
		Store::ensure_current();
		$this->assertArrayHasKey( 'docs_url', get_option( Options::REGISTRY_INDEX )['bots']['gptbot'] );
	}

	public function test_install_fires_action() {
		$seen = array();
		add_action(
			'crawlward_registry_installed',
			function ( $index ) use ( &$seen ) {
				$seen[] = array( $index, get_option( Options::REGISTRY_META )['version'] );
			}
		);
		Store::install( self::snapshot() );
		$this->assertSame( array( array( get_option( Options::REGISTRY_INDEX ), self::snapshot()['version'] ) ), $seen );
	}

	public function test_ensure_current_keeps_current_format() {
		Store::install( self::snapshot() );
		$index = array( 'sentinel' => true ) + get_option( Options::REGISTRY_INDEX );
		update_option( Options::REGISTRY_INDEX, $index, false );
		Store::ensure_current();
		$this->assertSame( $index, get_option( Options::REGISTRY_INDEX ) );
	}

	public function test_failed_transient_still_blocks_format_reinstall() {
		Store::install( self::snapshot() );
		self::downgrade_to_format_1();
		set_transient( Store::FAILED_TRANSIENT, 'failed', HOUR_IN_SECONDS );
		Store::ensure_current();
		$this->assertArrayNotHasKey( 'format', get_option( Options::MATCHER ) );
	}

	public function test_on_upgrade_reinstalls_old_format() {
		Store::install( self::snapshot() );
		self::downgrade_to_format_1();
		Store::on_upgrade(
			null,
			array(
				'type'    => 'plugin',
				'plugins' => array( plugin_basename( CRAWLWARD_FILE ) ),
			)
		);
		$this->assertSame( 5, get_option( Options::MATCHER )['format'] );
	}

	public function test_ensure_current_installs_when_matcher_missing() {
		Store::ensure_current();
		$this->assertSame( self::snapshot()['version'], get_option( Options::MATCHER )['registry_version'] );
	}

	public function test_ensure_current_skips_while_failure_transient_set() {
		set_transient( Store::FAILED_TRANSIENT, 'failed', HOUR_IN_SECONDS );
		Store::ensure_current();
		$this->assertFalse( get_option( Options::MATCHER ) );
	}

	public function test_on_upgrade_only_for_this_plugin() {
		Store::install( self::versioned( '2000.01.01-old' ) );
		Store::on_upgrade(
			null,
			array(
				'type'    => 'plugin',
				'plugins' => array( 'other/other.php' ),
			)
		);
		$this->assertSame( '2000.01.01-old', get_option( Options::MATCHER )['registry_version'] );
		Store::on_upgrade(
			null,
			array(
				'type'    => 'theme',
				'plugins' => array( plugin_basename( CRAWLWARD_FILE ) ),
			)
		);
		$this->assertSame( '2000.01.01-old', get_option( Options::MATCHER )['registry_version'] );
		Store::on_upgrade(
			null,
			array(
				'type'    => 'plugin',
				'plugins' => array( plugin_basename( CRAWLWARD_FILE ) ),
			)
		);
		$this->assertSame( self::snapshot()['version'], get_option( Options::MATCHER )['registry_version'] );
	}

	public function test_upgrade_and_admin_hooks_registered() {
		$this->assertNotFalse( has_action( 'admin_init', array( Plugin::class, 'admin_init' ) ) );
		$this->assertNotFalse( has_action( 'upgrader_process_complete', array( Plugin::class, 'upgrader_process_complete' ) ) );
	}

	/** @dataProvider lost_lists */
	public function test_ensure_current_repairs_a_lost_bot_list( callable $damage ) {
		Store::install( self::snapshot() );
		$index = get_option( Options::REGISTRY_INDEX );
		$bad   = $damage( $index );
		if ( null === $bad ) {
			delete_option( Options::REGISTRY_INDEX );
		} else {
			update_option( Options::REGISTRY_INDEX, $bad, false );
		}
		Store::ensure_current();
		$this->assertSame( $index, get_option( Options::REGISTRY_INDEX ) );
	}

	public static function lost_lists() {
		return array(
			'deleted'          => array( '__return_null' ),
			'text'             => array( '__return_empty_string' ),
			'empty'            => array( '__return_empty_array' ),
			'one entry broken' => array(
				function ( $index ) {
					$index['bots']['gptbot'] = 'x';
					return $index;
				},
			),
		);
	}

	public function test_ensure_current_repairs_damaged_ranges() {
		Store::install( self::snapshot() );
		$ranges = get_option( Options::RANGES_PREFIX . 'gptbot' );
		$this->assertNotEmpty( $ranges );
		update_option( Options::RANGES_PREFIX . 'gptbot', 'garbage', false );
		Store::ensure_current();
		$this->assertSame( $ranges, get_option( Options::RANGES_PREFIX . 'gptbot' ) );
	}

	public function test_ensure_current_repairs_missing_ranges() {
		Store::install( self::snapshot() );
		$ranges = get_option( Options::RANGES_PREFIX . 'gptbot' );
		delete_option( Options::RANGES_PREFIX . 'gptbot' );
		Store::ensure_current();
		$this->assertSame( $ranges, get_option( Options::RANGES_PREFIX . 'gptbot' ) );
	}

	public function test_ensure_current_repairs_a_broken_regex() {
		Store::install( self::snapshot() );
		$matcher          = get_option( Options::MATCHER );
		$good             = $matcher['regex'];
		$matcher['regex'] = '/(unclosed/';
		update_option( Options::MATCHER, $matcher, true );
		Store::ensure_current();
		$this->assertSame( $good, get_option( Options::MATCHER )['regex'] );
	}

	public function test_failed_first_install_leaves_an_autoloaded_placeholder() {
		global $wpdb;
		delete_option( Options::MATCHER );
		$this->assertFalse( Store::install_bundled_if_newer( '/nonexistent/registry.json' ) );
		$matcher = get_option( Options::MATCHER );
		$this->assertIsArray( $matcher );
		$this->assertNull( $matcher['regex'] );
		$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", Options::MATCHER ) );
		$this->assertContains( $autoload, array( 'yes', 'on' ) );
		delete_transient( Store::FAILED_TRANSIENT );
		Store::ensure_current();
		$this->assertIsString( get_option( Options::MATCHER )['regex'] );
	}

	public function test_lost_list_is_repaired_from_an_older_bundle_too() {
		Store::install( self::versioned( '2099.01.01-aaaaaaaa' ), 'downloaded' );
		delete_option( Options::REGISTRY_INDEX );
		Store::ensure_current();
		$this->assertSame( self::snapshot()['version'], get_option( Options::REGISTRY_INDEX )['version'] );
		$this->assertSame( self::snapshot()['version'], get_option( Options::MATCHER )['registry_version'], 'Both come from the same list.' );
		$this->assertSame( 'bundled', get_option( Options::REGISTRY_META )['source'], 'So the next update downloads it again.' );
	}
}
