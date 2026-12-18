<?php
/**
 * What needs the site owner's attention.
 *
 * @package Crawlward
 */

namespace Crawlward\Health;

defined( 'ABSPATH' ) || exit;

/**
 * Codes and numbers only; the screens and the weekly email word them. Codes are WARNING_CODES in
 * packages/shared/src/admin.ts.
 */
class Warnings {

	/** Visits needed before a share or a lack of verified visits means anything. */
	const MIN_VISITS = 10;

	/** Seconds since the last successful registry sync. */
	const REGISTRY_STALE = 604800;

	/** Seconds the hourly job may be overdue. */
	const CRON_LATE = 86400;

	/**
	 * The current warnings.
	 *
	 * @param int   $now    Unix time.
	 * @param array $server $_SERVER-shaped array.
	 * @return array[] code, data.
	 */
	public static function current( $now, array $server ) {
		return self::from( Status::get( $now, $server ), $now );
	}

	/**
	 * Pure: warnings for a status, in a fixed order. Parts that could not be read are null and only give `database`.
	 *
	 * @param array $status Status::get().
	 * @param int   $now    Unix time.
	 * @return array[] code, data (an object, so that it stays one in JSON when empty).
	 */
	public static function from( array $status, $now ) {
		$facts    = $status['facts'];
		$plugins  = self::plugin_errors( $status['cache'] );
		$waiting  = self::pending_rules( $status['cache'] );
		$counting = null === $status['referrals'] ? '' : $status['referrals']['status'];
		$visits   = $status['ip']['visits'];
		$llms     = $status['llms'];
		$registry = $status['registry'];

		$found = array(
			'cache_cached'         => 'cached' === $status['cache']['selftest']['result'],
			'cache_error'          => 'error' === $status['cache']['selftest']['result'],
			'cache_plugin'         => array() !== $plugins || array() !== $waiting,
			'counting_broken'      => 'broken' === $counting,
			'counting_unconfirmed' => 'unconfirmed' === $counting,
			'proxy'                => null !== $visits && $visits['total'] >= self::MIN_VISITS && 2 * $visits['behind_proxy'] >= $visits['total'],
			'only_fakes'           => null !== $facts['fake_total'] && $facts['fake_total'] >= self::MIN_VISITS && 0 === $facts['verified_total'],
			'policy_invalid'       => $facts['policy_invalid'],
			'robots_file'          => $facts['enforcing'] && 'physical' === $status['robots']['mode'],
			'robots_not_root'      => $facts['enforcing'] && 'not_root' === $status['robots']['mode'],
			'llms'                 => $llms['enabled'] && ( 'virtual' !== $llms['mode'] || array() !== $llms['conflicts']
				|| ( null !== $llms['check'] && in_array( $llms['check']['result'], array( 'other', 'missing' ), true ) ) ),
			'registry_install'     => null !== $registry['install_error'],
			'registry_missing'     => $facts['registry_missing'],
			'registry_signature'   => $registry['sync'] && $registry['signature_failed'],
			'registry_stale'       => $registry['sync'] && $registry['signed_build'] && ! $registry['signature_failed']
				&& ( null === $registry['last_sync'] ? null !== $registry['last_error'] : $now - $registry['last_sync'] > self::REGISTRY_STALE ),
			'database'             => $facts['read_failed'] || $status['system']['db_installed'] !== $status['system']['db_expected'],
			'cron'                 => null === $facts['rollup_due'] || $now - $facts['rollup_due'] > self::CRON_LATE,
		);
		$data  = array(
			'cache_cached'     => array(
				'plugins' => $status['cache']['multisite_unsupported'] ? array() : self::configurable( $status['cache']['adapters'] ),
				'hosts'   => $status['cache']['hosts'],
			),
			'counting_broken'  => array( 'result' => null === $status['referrals'] ? null : $status['referrals']['result'] ),
			'cache_plugin'     => array(
				'plugins' => $plugins,
				'pending' => $waiting,
			),
			'proxy'            => (array) $visits + array( 'suggested_header' => $status['ip']['suggested_header'] ),
			'only_fakes'       => array( 'fake' => $facts['fake_total'] ),
			'llms'             => array(
				'mode'      => $llms['mode'],
				'conflicts' => $llms['conflicts'],
				'check'     => $llms['check'],
			),
			'registry_install' => array( 'error' => $registry['install_error'] ),
			'registry_stale'   => array( 'error' => $registry['last_error'] ),
		);

		$out = array();
		foreach ( array_keys( array_filter( $found ) ) as $code ) {
			$out[] = array(
				'code' => $code,
				'data' => (object) ( isset( $data[ $code ] ) ? $data[ $code ] : array() ),
			);
		}
		return $out;
	}

	/**
	 * Active cache plugins Crawlward failed to configure, or failed to undo. While the switch is off, a plugin that
	 * merely could not be configured is nobody's problem.
	 *
	 * @param array $cache Integration::status().
	 * @return array[] id, name, error.
	 */
	public static function plugin_errors( array $cache ) {
		$out = array();
		foreach ( $cache['adapters'] as $adapter ) {
			if ( $adapter['active'] && null !== $adapter['error'] && ( $cache['enabled'] || $adapter['pending_revert'] ) ) {
				$out[] = array(
					'id'    => $adapter['id'],
					'name'  => $adapter['name'],
					'error' => $adapter['error'],
				);
			}
		}
		return $out;
	}

	/**
	 * Active cache plugins whose server rules wait for an admin page (a WP-CLI change).
	 *
	 * @param array $cache Integration::status().
	 * @return array[] id, name.
	 */
	private static function pending_rules( array $cache ) {
		$out = array();
		foreach ( $cache['adapters'] as $adapter ) {
			if ( $adapter['active'] && ! empty( $adapter['pending_rules'] ) ) {
				$out[] = array(
					'id'   => $adapter['id'],
					'name' => $adapter['name'],
				);
			}
		}
		return $out;
	}

	/**
	 * Active cache plugins Crawlward can set up.
	 *
	 * @param array[] $adapters Adapters of Integration::status().
	 * @return array[] id, name.
	 */
	private static function configurable( array $adapters ) {
		$out = array();
		foreach ( $adapters as $adapter ) {
			if ( $adapter['active'] && $adapter['supported'] ) {
				$out[] = array(
					'id'   => $adapter['id'],
					'name' => $adapter['name'],
				);
			}
		}
		return $out;
	}
}
