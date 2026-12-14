<?php
/**
 * Whether Yoast SEO or Rank Math marks a post noindex.
 *
 * @package Crawlward
 */

namespace Crawlward\Llms;

defined( 'ABSPATH' ) || exit;

/**
 * The decision rules are pure; is_noindex() reads WordPress.
 */
class Noindex {

	const META_KEYS = array( '_yoast_wpseo_meta-robots-noindex', 'rank_math_robots' );

	/**
	 * Yoast: '1' noindex, '2' index, otherwise the post type default while Yoast is active.
	 *
	 * @param mixed $meta         Post meta value.
	 * @param bool  $active       Yoast active.
	 * @param bool  $type_noindex Post type default is noindex.
	 * @return bool
	 */
	public static function yoast( $meta, $active, $type_noindex ) {
		if ( '1' === (string) $meta ) {
			return true;
		}
		if ( '2' === (string) $meta ) {
			return false;
		}
		return $active && $type_noindex;
	}

	/**
	 * Rank Math: a non-empty robots list decides; otherwise the post type default while Rank Math is active.
	 *
	 * @param mixed $meta         Post meta value (array of robots directives).
	 * @param bool  $active       Rank Math active.
	 * @param bool  $type_noindex Post type default is noindex.
	 * @return bool
	 */
	public static function rank_math( $meta, $active, $type_noindex ) {
		if ( is_array( $meta ) && array() !== $meta ) {
			return in_array( 'noindex', $meta, true );
		}
		return $active && $type_noindex;
	}
}
