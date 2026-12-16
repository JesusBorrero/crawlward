<?php
/**
 * A stored page path for people.
 *
 * @package Crawlward
 */

namespace Crawlward\Data;

defined( 'ABSPATH' ) || exit;

/**
 * Bots choose the paths: escape them wherever they are shown.
 */
class PageAddress {

	/** Control characters, and those that change the reading direction and so can disguise an address. */
	const UNSAFE = '/[\x{00}-\x{1F}\x{7F}-\x{9F}\x{061C}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u';

	/**
	 * A page's stored path, a readable form of it and its link.
	 *
	 * @param string $path Stored path (ASCII, includes a subdirectory install's directory).
	 * @return array{path: string, label: string, url: string}
	 */
	public static function describe( $path ) {
		$label = rawurldecode( $path );
		$home  = wp_parse_url( home_url() );
		return array(
			'path'  => $path,
			'label' => 0 === preg_match( self::UNSAFE, $label ) ? $label : $path, // False for invalid UTF-8.
			'url'   => $home['scheme'] . '://' . $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' ) . $path,
		);
	}
}
