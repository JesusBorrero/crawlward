<?php
/**
 * What the weekly email remembers (option crawlward_email).
 *
 * @package Crawlward
 */

namespace Crawlward\Email;

use Crawlward\Data\Days;
use Crawlward\Data\Repository;
use Crawlward\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Parts:
 * - active_since: first local day of the current activation. Nothing was counted before it.
 * - week: first day of the last week handled.
 * - silence: see Silence.
 * - suggested: companies already suggested for blocking.
 * - last: time, result and reason of the last try.
 */
class State {

	/**
	 * Everything, with damaged parts as if they were never written.
	 *
	 * @return array{active_since: ?string, week: ?string, silence: ?string[], suggested: string[], last: ?array{time: int, ok: bool, error: ?string}}
	 */
	public static function get() {
		$stored = get_option( Options::EMAIL );
		$stored = is_array( $stored ) ? $stored : array();
		$part   = function ( $key ) use ( $stored ) {
			return isset( $stored[ $key ] ) ? $stored[ $key ] : null;
		};
		$last   = $part( 'last' );
		return array(
			'active_since' => self::day( $part( 'active_since' ) ),
			'week'         => self::day( $part( 'week' ) ),
			'silence'      => is_array( $part( 'silence' ) ) ? self::texts( $part( 'silence' ) ) : null,
			'suggested'    => self::texts( $part( 'suggested' ) ),
			'last'         => isset( $last['time'], $last['ok'] ) && null !== Options::time( $last['time'] ) ? array(
				'time'  => $last['time'],
				'ok'    => true === $last['ok'],
				'error' => isset( $last['error'] ) && is_string( $last['error'] ) ? $last['error'] : null,
			) : null,
		);
	}

	/**
	 * Changes some parts and checks that they were stored. Reads the rest afresh: sending takes long enough for another
	 * request to have changed it.
	 *
	 * @param array $changes Part => value.
	 * @return bool
	 */
	public static function update( array $changes ) {
		wp_cache_delete( Options::EMAIL, 'options' );
		$state = array_merge( self::get(), $changes );
		update_option( Options::EMAIL, $state, false );
		return self::get() === $state;
	}

	/**
	 * First local day the plugin was watching. Files copied by hand skip the activation: then it is the first day with
	 * data, or today.
	 *
	 * @param int $now Unix time.
	 * @return string Empty, which is before every day, when the data could not be read.
	 */
	public static function active_since( $now ) {
		$day = self::get()['active_since'];
		if ( null === $day ) {
			Repository::forget_failures();
			$first = Repository::days_with_data()['first'];
			if ( Repository::failed() ) {
				return '';
			}
			$day = null === $first ? Days::today( $now, wp_timezone() ) : $first;
			self::update( array( 'active_since' => $day ) );
		}
		return $day;
	}

	/**
	 * The plugin was switched on: whatever happened before today was not counted completely.
	 *
	 * @param int $now Unix time.
	 */
	public static function activated( $now ) {
		self::update( array( 'active_since' => Days::today( $now, wp_timezone() ) ) );
	}

	/**
	 * Forgets what was already said, for someone who switches the email on again.
	 */
	public static function reset_messages() {
		self::update(
			array(
				'silence'   => null,
				'suggested' => array(),
			)
		);
	}

	/**
	 * A real calendar day, or null.
	 *
	 * @param mixed $value Stored value.
	 * @return string|null
	 */
	private static function day( $value ) {
		return is_string( $value ) && 1 === preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ? $value : null;
	}

	/**
	 * The strings of a stored list.
	 *
	 * @param mixed $value Stored value.
	 * @return string[]
	 */
	private static function texts( $value ) {
		return is_array( $value ) ? array_values( array_filter( $value, 'is_string' ) ) : array();
	}
}
