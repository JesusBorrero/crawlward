<?php
/**
 * Steps of the cache end-to-end check that need WordPress. Run by scripts/wp.mjs: wp eval-file cache-e2e.php <step>.
 * Prints one JSON line.
 *
 * @package Crawlward
 */

use Crawlward\Cache\Integration;
use Crawlward\Cache\SelfTest;
use Crawlward\Options;

// phpcs:disable WordPress.DB, WordPress.NamingConventions.PrefixAllGlobals
$step = isset( $args[0] ) ? $args[0] : '';
$flag = function ( $name, $on ) {
	update_option( Options::SETTINGS, array_merge( Options::settings(), array( $name => $on ) ) );
};
$out  = null;

switch ( $step ) {
	case 'setup':
		// "Simple" delivery, plus the response header that says a page came from the cache.
		wp_cache_enable();
		wp_super_cache_enable();
		wp_cache_setting( 'wp_cache_mod_rewrite', 0 );
		wp_cache_setting( 'wpsc_served_header', true );
		$out = array(
			'home'       => home_url( '/' ),
			'permalinks' => (string) get_option( 'permalink_structure' ),
		);
		update_option( 'permalink_structure', '/%postname%/' );
		flush_rewrite_rules();
		break;
	case 'on':
	case 'off':
		$flag( 'cache_autoconfig', 'on' === $step );
		$out = Integration::record( 'wp-super-cache' );
		break;
	case 'llms':
		$flag( 'llms_txt', true );
		break;
	case 'config':
		$out = md5_file( WP_CONTENT_DIR . '/wp-cache-config.php' );
		break;
	case 'leftovers':
		$out = preg_match_all( '/crawlward|wpsc-addon/i', file_get_contents( WP_CONTENT_DIR . '/wp-cache-config.php' ) );
		break;
	case 'events':
		$out = (int) $GLOBALS['wpdb']->get_var( "SELECT COUNT(*) FROM {$GLOBALS['wpdb']->prefix}crawlward_events" );
		break;
	case 'probe':
		$out = bin2hex( random_bytes( 16 ) );
		update_option(
			SelfTest::NONCE,
			array(
				'nonce'   => $out,
				'expires' => time() + 60,
			),
			false
		);
		break;
	case 'cleanup':
		$flag( 'cache_autoconfig', false );
		$flag( 'llms_txt', false );
		delete_option( SelfTest::NONCE );
		update_option( 'permalink_structure', isset( $args[1] ) ? $args[1] : '' );
		flush_rewrite_rules();
		break;
}
echo wp_json_encode( $out ), "\n";
