<?php
/**
 * The weekly usage report (spec §4.11): exactly the fields of the shared PingPayload schema.
 *
 * @package Crawlward
 */

namespace Crawlward\Ping;

use Crawlward\Policy\Policy;

defined( 'ABSPATH' ) || exit;

/**
 * build() is pure. Never a domain, URL, IP address or email.
 */
class Payload {

	/** The schema's fields, in its order. */
	const KEYS = array( 'install_id', 'plugin_version', 'wp_version', 'php_version', 'preset', 'policy_customized', 'blocking', 'coverage', 'bot_hits_bucket', 'registry_version' );

	const COVERAGE = array( 'ok', 'cached', 'error', 'unknown' );

	/** Longest version string the schema accepts. */
	const MAX_VERSION = 64;

	/**
	 * The report, or null when a fact does not fit the schema: better nothing than something wrong.
	 *
	 * @param array $facts install_id, plugin_version, wp_version, php_version, preset, customized, enforce, coverage,
	 *                     bot_hits (null when unreadable), registry_version (null when unknown).
	 * @return array|null
	 */
	public static function build( array $facts ) {
		$registry = isset( $facts['registry_version'] ) ? $facts['registry_version'] : 'unknown';
		$hits     = isset( $facts['bot_hits'] ) ? $facts['bot_hits'] : null;
		$payload  = array(
			'install_id'        => isset( $facts['install_id'] ) ? $facts['install_id'] : null,
			'plugin_version'    => isset( $facts['plugin_version'] ) ? $facts['plugin_version'] : null,
			'wp_version'        => isset( $facts['wp_version'] ) ? $facts['wp_version'] : null,
			'php_version'       => isset( $facts['php_version'] ) ? $facts['php_version'] : null,
			'preset'            => isset( $facts['preset'] ) ? $facts['preset'] : null,
			'policy_customized' => isset( $facts['customized'] ) && true === $facts['customized'],
			'blocking'          => isset( $facts['enforce'] ) && true === $facts['enforce'],
			'coverage'          => isset( $facts['coverage'] ) ? $facts['coverage'] : null,
			'bot_hits_bucket'   => is_int( $hits ) && $hits >= 0 ? self::bucket( $hits ) : null,
			'registry_version'  => $registry,
		);
		$fits     = is_string( $payload['install_id'] ) && 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $payload['install_id'] )
			&& self::version( $payload['plugin_version'] ) && self::version( $payload['wp_version'] )
			&& self::version( $payload['php_version'] ) && self::version( $payload['registry_version'] )
			&& in_array( $payload['preset'], Policy::NAMES, true )
			&& in_array( $payload['coverage'], self::COVERAGE, true )
			&& null !== $payload['bot_hits_bucket'];
		return $fits ? $payload : null;
	}

	/**
	 * The range a number of bot visits falls in.
	 *
	 * @param int $hits Bot visits.
	 * @return string
	 */
	public static function bucket( $hits ) {
		if ( $hits <= 0 ) {
			return '0';
		}
		if ( $hits <= 100 ) {
			return '1-100';
		}
		if ( $hits <= 1000 ) {
			return '100-1k';
		}
		return $hits <= 10000 ? '1k-10k' : '10k+';
	}

	/**
	 * The PHP version without what distributions add to it (`8.3.12-1ubuntu…`), which would help to single a site out.
	 *
	 * @param int $major   PHP_MAJOR_VERSION.
	 * @param int $minor   PHP_MINOR_VERSION.
	 * @param int $release PHP_RELEASE_VERSION.
	 * @return string
	 */
	public static function php_version( $major, $minor, $release ) {
		return sprintf( '%d.%d.%d', $major, $minor, $release );
	}

	/**
	 * Whether a value is a version the schema accepts.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	private static function version( $value ) {
		return is_string( $value ) && '' !== $value && strlen( $value ) <= self::MAX_VERSION;
	}
}
