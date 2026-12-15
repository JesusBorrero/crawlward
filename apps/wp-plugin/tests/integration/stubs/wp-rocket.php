<?php
/**
 * WP Rocket's configuration functions, reduced to what the adapter uses. get_rocket_cache_reject_ua() builds its
 * pattern exactly as WP Rocket 3.24.4 does.
 *
 * @package Crawlward
 */

define( 'WP_ROCKET_VERSION', '3.24.4' );

function get_rocket_option( $name, $fallback ) {
	return isset( $GLOBALS['stub_rocket'][ $name ] ) ? $GLOBALS['stub_rocket'][ $name ] : $fallback;
}

function get_rocket_cache_reject_ua() {
	$ua   = get_rocket_option( 'cache_reject_ua', array() );
	$ua[] = 'facebookexternalhit';
	$ua[] = 'WhatsApp';
	$ua   = array_filter( (array) apply_filters( 'rocket_cache_reject_ua', $ua ) );
	$ua   = array_flip( array_flip( $ua ) );
	return str_replace( array( ' ', '\\\\ ' ), '\\ ', implode( '|', $ua ) );
}

function get_rocket_config_file() {
	return array( array( $GLOBALS['stub_rocket']['file'] ), "<?php\n\$rocket_cache_reject_ua = '" . get_rocket_cache_reject_ua() . "';\n" );
}

function rocket_generate_config_file() {
	list( $files, $content ) = get_rocket_config_file();
	foreach ( $files as $file ) {
		@file_put_contents( $file, $content ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	}
}

function flush_rocket_htaccess() {
	++$GLOBALS['stub_rocket']['flushed'];
	return true;
}
