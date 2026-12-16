<?php
/**
 * Steps of the admin API check over HTTP that need WordPress. Run by scripts/wp.mjs: wp eval-file admin-e2e.php <step>.
 * Prints one JSON line.
 *
 * @package Crawlward
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
$step  = isset( $args[0] ) ? $args[0] : '';
$name  = 'crawlward-e2e';
$admin = get_users(
	array(
		'role'   => 'administrator',
		'number' => 1,
	)
)[0];
$out   = null;

// A login for this run only, on the local development site.
foreach ( WP_Application_Passwords::get_user_application_passwords( $admin->ID ) as $item ) {
	if ( $name === $item['name'] ) {
		WP_Application_Passwords::delete_application_password( $admin->ID, $item['uuid'] );
	}
}
if ( 'setup' === $step ) {
	$created = WP_Application_Passwords::create_new_application_password( $admin->ID, array( 'name' => $name ) );
	$out     = array(
		'api'      => rest_url( 'crawlward/v1' ),
		'user'     => $admin->user_login,
		'password' => $created[0],
	);
}
echo wp_json_encode( $out ), "\n";
