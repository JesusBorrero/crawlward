<?php
/**
 * Run locks kept in an option.
 *
 * @package Crawlward
 */

namespace Crawlward;

defined( 'ABSPATH' ) || exit;

/**
 * A lock is an option holding the time it was taken. add_option() claims a free one; a stale one is taken over by
 * compare-and-set, so two runs that both find it stale cannot both win.
 */
class Lock {

	/**
	 * Takes the lock; one older than $ttl seconds (or holding garbage) is taken over.
	 *
	 * @param string $name Option name.
	 * @param int    $now  Unix time.
	 * @param int    $ttl  Seconds after which a lock counts as abandoned.
	 * @return bool Whether this run holds the lock.
	 */
	public static function take( $name, $now, $ttl ) {
		if ( add_option( $name, (int) $now, '', false ) ) {
			return true;
		}
		$held = self::read( $name );
		if ( null === $held ) {
			return add_option( $name, (int) $now, '', false ); // Released in between.
		}
		if ( is_numeric( $held ) && (int) $held >= $now - $ttl ) {
			return false;
		}
		return self::take_over( $name, $held, $now );
	}

	/**
	 * Replaces the stored value with $now only if it still is $seen.
	 *
	 * @param string $name Option name.
	 * @param string $seen Stored value this run found.
	 * @param int    $now  Unix time.
	 * @return bool Whether this run won.
	 */
	public static function take_over( $name, $seen, $now ) {
		global $wpdb;
		$changed = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", (string) (int) $now, $name, (string) $seen ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- compare-and-set needs one statement.
		wp_cache_delete( $name, 'options' );
		return 1 === $changed;
	}

	/**
	 * Stored value straight from the table (a cached copy could be stale); null when there is none.
	 *
	 * @param string $name Option name.
	 * @return string|null
	 */
	private static function read( $name ) {
		global $wpdb;
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- must bypass the object cache.
		return null === $value ? null : (string) $value;
	}
}
