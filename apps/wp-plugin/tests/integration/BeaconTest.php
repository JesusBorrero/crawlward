<?php
/**
 * The in-page script that reports visitors from AI assistants (its behaviour is tested in tests/js).
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

use Crawlward\Options;
use Crawlward\Referrals\Beacon;
use Crawlward\Referrals\Sources;
use Crawlward\Registry\Store;
use WP_UnitTestCase;

class BeaconTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		Store::install( Store::bundled( CRAWLWARD_DIR . 'data/registry.snapshot.json' ) );
		add_option( Options::SETTINGS, Options::settings() );
		$this->set_permalink_structure( '/%postname%/' );
	}

	public function test_size() {
		$html = Beacon::html();
		$this->assertStringContainsString( '"chatgpt.com"', $html );
		$this->assertLessThan( 1024, strlen( $html ), $html );
	}

	public function test_attributes() {
		$html = Beacon::html();
		foreach ( array( 'id="crawlward-beacon"', 'nowprocket', 'data-no-optimize="1"', 'data-no-defer="1"', 'data-cfasync="false"' ) as $attribute ) {
			$this->assertStringContainsString( $attribute, $html );
		}
		$this->assertStringNotContainsString( '__', $html );
	}

	public function test_printed_in_footer() {
		remove_action( 'wp_footer', 'the_block_template_skip_link' ); // Deprecated core callback; would fail the test.
		wp_styles(); // Exists on every real page; WordPress 6.4 reads it in the footer.
		ob_start();
		do_action( 'wp_footer' );
		$this->assertSame( 1, substr_count( ob_get_clean(), Beacon::ID ) );
	}

	public function test_absent_when_off() {
		update_option( Options::SETTINGS, array_merge( Options::settings(), array( 'referral_tracking' => false ) ) );
		$this->assertSame( '', Beacon::html() );
	}

	public function test_absent_without_sources() {
		delete_option( Options::MATCHER );
		$this->assertSame( '', Beacon::html() );
	}

	public function test_absent_in_customizer_preview() {
		require_once ABSPATH . WPINC . '/class-wp-customize-manager.php';
		$GLOBALS['wp_customize'] = new \WP_Customize_Manager(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		$GLOBALS['wp_customize']->start_previewing_theme();
		$this->assertTrue( is_customize_preview() );
		$html = Beacon::html();
		$GLOBALS['wp_customize']->stop_previewing_theme();
		unset( $GLOBALS['wp_customize'] );
		$this->assertSame( '', $html );
	}

	public function test_absent_on_amp_pages() {
		if ( ! function_exists( 'amp_is_request' ) ) {
			eval( 'function amp_is_request() { return ! empty( $GLOBALS["crawlward_test_amp"] ); }' ); // phpcs:ignore Squiz.PHP.Eval -- stands in for the AMP plugin.
		}
		$this->assertNotSame( '', Beacon::html() );
		$GLOBALS['crawlward_test_amp'] = true;
		$html                          = Beacon::html();
		unset( $GLOBALS['crawlward_test_amp'] );
		$this->assertSame( '', $html );
	}

	public function test_no_queries() {
		global $wpdb;
		wp_cache_flush();
		wp_load_alloptions();
		$before = $wpdb->num_queries;
		$this->assertNotSame( '', Beacon::html() );
		$this->assertSame( 0, $wpdb->num_queries - $before );
	}

	public function test_endpoint_url_is_relative() {
		$this->assertSame( '/wp-json/crawlward/v1/referral', Beacon::url() );
		$this->assertStringContainsString( '"/wp-json/crawlward/v1/referral"', Beacon::html() );
		$this->set_permalink_structure( '' );
		$this->assertStringStartsWith( '/', Beacon::url() );
		$this->assertStringContainsString( 'rest_route=/crawlward/v1/referral', Beacon::url() );
		$this->set_permalink_structure( '/%postname%/' );
		$subdirectory = function () {
			return 'https://x.test/blog';
		};
		add_filter( 'option_home', $subdirectory, 99 ); // Filtered: wp-env fixes the option with WP_HOME.
		$this->assertSame( '/blog/wp-json/crawlward/v1/referral', Beacon::url() );
		remove_filter( 'option_home', $subdirectory, 99 );
	}

	public function test_hostile_source_cannot_break_out() {
		$matcher            = get_option( Options::MATCHER );
		$matcher['sources'] = array(
			'</script><b>' => 'openai',
			'chatgpt.com'  => 'openai',
		);
		update_option( Options::MATCHER, $matcher );
		$this->assertCount( 2, Sources::all() );
		$html = Beacon::html();
		$this->assertStringNotContainsString( '<b>', $html );
		$this->assertStringContainsString( '["chatgpt.com"]', $html );
	}
}
