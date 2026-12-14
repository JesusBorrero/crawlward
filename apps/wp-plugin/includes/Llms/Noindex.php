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

	/**
	 * Whether Yoast SEO or Rank Math marks the post noindex (per-post setting, else the post type default).
	 *
	 * @param \WP_Post $post Post.
	 * @return bool
	 */
	public static function is_noindex( \WP_Post $post ) {
		$type   = $post->post_type;
		$titles = get_option( 'wpseo_titles' );
		$yoast  = self::yoast(
			get_post_meta( $post->ID, '_yoast_wpseo_meta-robots-noindex', true ),
			defined( 'WPSEO_VERSION' ),
			is_array( $titles ) && ! empty( $titles[ 'noindex-' . $type ] )
		);
		if ( $yoast ) {
			return true;
		}
		$rm      = get_option( 'rank-math-options-titles' );
		$custom  = is_array( $rm ) && isset( $rm[ 'pt_' . $type . '_custom_robots' ] ) ? $rm[ 'pt_' . $type . '_custom_robots' ] : false;
		$robots  = is_array( $rm ) && isset( $rm[ 'pt_' . $type . '_robots' ] ) ? $rm[ 'pt_' . $type . '_robots' ] : array();
		$default = $custom && 'off' !== $custom && is_array( $robots ) && in_array( 'noindex', $robots, true );
		return self::rank_math( get_post_meta( $post->ID, 'rank_math_robots', true ), class_exists( 'RankMath' ), $default );
	}
}
