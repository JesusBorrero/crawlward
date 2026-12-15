<?php
/**
 * Recognises hosts and CDNs whose page cache Crawlward cannot configure.
 *
 * @package Crawlward
 */

namespace Crawlward\Cache;

defined( 'ABSPATH' ) || exit;

/**
 * Heuristics only: the result picks which instructions to show.
 */
class Hosts {

	const CONSTANTS = array(
		'WPE_APIKEY'                   => 'wp_engine',
		'KINSTAMU_VERSION'             => 'kinsta',
		'SiteGround_Optimizer\VERSION' => 'siteground',
	);

	const CLASSES = array( 'WpeCommon' => 'wp_engine' );

	const HEADERS = array(
		'x-wpe-request-id' => 'wp_engine',
		'x-kinsta-cache'   => 'kinsta',
		'x-proxy-cache'    => 'siteground',
		'cf-apo-via'       => 'cloudflare',
	);

	/** Values of cf-cache-status that mean Cloudflare does not cache pages (it sends the header for every proxied site). */
	const CLOUDFLARE_UNCACHED = array( 'dynamic', 'bypass', 'none' );

	/**
	 * Pure: host ids from signals.
	 *
	 * @param array $signals Optional keys: constants (string[]), classes (string[]), server (array), headers (lowercase name => value).
	 * @return string[] Sorted: cloudflare, cloudways, kinsta, siteground, wp_engine.
	 */
	public static function detect( array $signals ) {
		$signals += array(
			'constants' => array(),
			'classes'   => array(),
			'server'    => array(),
			'headers'   => array(),
		);
		$found    = array_merge(
			array_values( array_intersect_key( self::CONSTANTS, array_flip( $signals['constants'] ) ) ),
			array_values( array_intersect_key( self::CLASSES, array_flip( $signals['classes'] ) ) ),
			array_values( array_intersect_key( self::HEADERS, $signals['headers'] ) )
		);
		$status   = isset( $signals['headers']['cf-cache-status'] ) ? $signals['headers']['cf-cache-status'] : '';
		if ( is_string( $status ) && '' !== $status && ! in_array( strtolower( $status ), self::CLOUDFLARE_UNCACHED, true ) ) {
			$found[] = 'cloudflare';
		}
		$root = isset( $signals['server']['DOCUMENT_ROOT'] ) ? $signals['server']['DOCUMENT_ROOT'] : '';
		if ( is_string( $root ) && 1 === preg_match( '/cloudways(staging)?apps/', $root ) ) {
			$found[] = 'cloudways';
		}
		$found = array_values( array_unique( $found ) );
		sort( $found );
		return $found;
	}

	/**
	 * Signals of this site.
	 *
	 * @param array $headers Cache headers seen by the last self-test (lowercase name => value).
	 * @return array
	 */
	public static function signals( array $headers ) {
		return array(
			'constants' => array_values( array_filter( array_keys( self::CONSTANTS ), 'defined' ) ),
			'classes'   => array_values( array_filter( array_keys( self::CLASSES ), 'class_exists' ) ),
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- only searched for a fixed string.
			'server'    => array( 'DOCUMENT_ROOT' => isset( $_SERVER['DOCUMENT_ROOT'] ) ? $_SERVER['DOCUMENT_ROOT'] : '' ),
			'headers'   => $headers,
		);
	}
}
