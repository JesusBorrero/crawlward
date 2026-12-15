<?php
/**
 * WP Super Cache add-on. WP Super Cache loads it before WordPress, from its $wpsc_plugins setting. Its own "Rejected
 * User Agents" list only stops pages from being stored: pages already stored are still served to those bots. This
 * stops both for the bots Crawlward put in wp-cache-config.php.
 *
 * @package Crawlward
 */

defined( 'ABSPATH' ) || exit;

call_user_func(
	function () {
		$tokens = isset( $GLOBALS['crawlward_uncached_user_agents'] ) ? $GLOBALS['crawlward_uncached_user_agents'] : null;
		$agent  = isset( $_SERVER['HTTP_USER_AGENT'] ) ? $_SERVER['HTTP_USER_AGENT'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- only compared; WordPress is not loaded yet.
		if ( ! is_array( $tokens ) || ! is_string( $agent ) || '' === $agent ) {
			return;
		}
		foreach ( $tokens as $token ) {
			if ( is_string( $token ) && '' !== $token && false !== stripos( $agent, $token ) ) {
				// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WP Super Cache's constants.
				if ( ! defined( 'WPSC_SERVE_DISABLED' ) ) {
					define( 'WPSC_SERVE_DISABLED', true );
				}
				if ( ! defined( 'DONOTCACHEPAGE' ) ) {
					define( 'DONOTCACHEPAGE', true );
				}
				// phpcs:enable
				return;
			}
		}
	}
);
