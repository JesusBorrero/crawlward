<?php
/**
 * Prints what an admin API route answers an administrator, after the refresh opening a screen starts. Run by
 * scripts/wp.mjs: wp eval-file rest-get.php <route>.
 *
 * @package Crawlward
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
wp_set_current_user( get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0] ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
Crawlward\Data\Rollup::run( time() );
$request = new WP_REST_Request( 'GET', '/crawlward/v1/' . $args[0] );
if ( 'health' !== $args[0] ) {
	$request->set_param( 'days', 30 );
}
echo wp_json_encode( rest_do_request( $request )->get_data() ), "\n";
