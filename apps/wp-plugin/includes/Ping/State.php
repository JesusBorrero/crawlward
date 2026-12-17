<?php
/**
 * What the usage ping remembers (option crawlward_ping). It exists only while the ping is switched on.
 *
 * @package Crawlward
 */

namespace Crawlward\Ping;

use Crawlward\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Parts:
 * - install_id: random UUID v4 for this site, made locally, never derived from the address.
 * - site: fingerprint of the site's stored address keyed with the ID, never sent. A copied site has another address, so it
 *   gets its own ID.
 * - due: Unix time the next report is due.
 * - last: time, result and reason of the last try.
 */
class State {

	const OPTION = 'crawlward_ping';

	/**
	 * Everything, with damaged parts as if they were never written.
	 *
	 * @return array{install_id: ?string, site: ?string, due: ?int, last: ?array{time: int, ok: bool, error: ?string}}
	 */
	public static function get() {
		$stored = get_option( self::OPTION );
		$stored = is_array( $stored ) ? $stored : array();
		$id     = isset( $stored['install_id'] ) && is_string( $stored['install_id'] ) && 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $stored['install_id'] ) ? $stored['install_id'] : null;
		$last   = isset( $stored['last'] ) && is_array( $stored['last'] ) ? $stored['last'] : array();
		return array(
			'install_id' => $id,
			'site'       => isset( $stored['site'] ) && is_string( $stored['site'] ) ? $stored['site'] : null,
			'due'        => isset( $stored['due'] ) ? Options::time( $stored['due'] ) : null,
			'last'       => isset( $last['time'], $last['ok'] ) && null !== Options::time( $last['time'] ) && is_bool( $last['ok'] ) ? array(
				'time'  => (int) $last['time'],
				'ok'    => $last['ok'],
				'error' => isset( $last['error'] ) && is_string( $last['error'] ) ? $last['error'] : null,
			) : null,
		);
	}

	/**
	 * Changes some parts and checks that they were stored. Reads the rest afresh.
	 *
	 * @param array $changes Part => value.
	 * @return bool
	 */
	public static function update( array $changes ) {
		wp_cache_delete( self::OPTION, 'options' );
		$state = array_merge( self::get(), $changes );
		update_option( self::OPTION, $state, false );
		wp_cache_delete( self::OPTION, 'options' );
		return self::get() === $state;
	}

	/**
	 * A new ID, for a site that has just switched the ping on.
	 *
	 * @param int $due When the first report is due.
	 * @return bool Whether it was stored.
	 */
	public static function start( $due ) {
		delete_option( self::OPTION );
		$id = wp_generate_uuid4();
		return self::update(
			array(
				'install_id' => $id,
				'site'       => self::fingerprint( $id ),
				'due'        => (int) $due,
				'last'       => null,
			)
		);
	}

	/**
	 * The site's ID, made anew when there is none or the site's address changed. Keeps due and last.
	 *
	 * @return string|null Null when it could not be stored.
	 */
	public static function renew() {
		$state = self::get();
		if ( null !== $state['install_id'] && null !== $state['site'] && hash_equals( $state['site'], self::fingerprint( $state['install_id'] ) ) ) {
			return $state['install_id'];
		}
		$id = wp_generate_uuid4();
		return self::update(
			array(
				'install_id' => $id,
				'site'       => self::fingerprint( $id ),
			)
		) ? $id : null;
	}

	/**
	 * Forgets everything: the ping was switched off.
	 */
	public static function forget() {
		delete_option( self::OPTION );
	}

	/**
	 * The site's stored address, keyed with its ID: the stored value says nothing about the address by itself. Not
	 * home_url(): its scheme follows the request (HTTPS admin, HTTP cron) and language plugins filter it per request, so
	 * the same site would keep getting new IDs. Scheme, case and a final slash are left out for the same reason.
	 *
	 * @param string $id Install ID.
	 * @return string
	 */
	public static function fingerprint( $id ) {
		$home = strtolower( (string) preg_replace( '#^[a-z][a-z0-9+.-]*://#i', '', trim( (string) get_option( 'home' ) ) ) );
		return hash_hmac( 'sha256', rtrim( $home, '/' ), $id );
	}
}
