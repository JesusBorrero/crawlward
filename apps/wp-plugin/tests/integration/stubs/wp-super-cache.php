<?php
/**
 * WP Super Cache's settings file API, reduced to what the adapter uses. The end-to-end script runs the real plugin.
 *
 * @package Crawlward
 */

define( 'WPCACHEHOME', __DIR__ . '/' );

function wpsc_init() {}

function wp_cache_setting( $field, $value ) {
	$GLOBALS[ $field ] = $value;
	$text              = preg_replace( '/\s+/', ' ', var_export( $value, true ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
	return wp_cache_replace_line( '^ *\$' . $field, "\$$field = $text;", $GLOBALS['wp_cache_config_file'] );
}

function wp_cache_replace_line( $old, $line, $file ) {
	$lines = file( $file );
	$found = array_filter(
		$lines,
		function ( $existing ) use ( $old ) {
			return 1 === preg_match( "/$old/", $existing );
		}
	);
	foreach ( array_keys( $found ) as $key ) {
		$lines[ $key ] = '' === $line ? '' : "$line\n";
	}
	if ( array() === $found ) {
		array_splice( $lines, 1, 0, "$line\n" );
	}
	return false !== file_put_contents( $file, implode( '', $lines ) );
}
