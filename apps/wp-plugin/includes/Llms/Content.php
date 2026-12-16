<?php
/**
 * What /llms.txt lists, and the stored copy.
 *
 * @package Crawlward
 */

namespace Crawlward\Llms;

use Crawlward\Data\Days;
use Crawlward\Data\Repository;
use Crawlward\FailSafe;

defined( 'ABSPATH' ) || exit;

/**
 * Built on demand, kept for a day, dropped whenever content changes.
 */
class Content {

	const CACHE = 'crawlward_llms_txt';

	const LIMIT = 10;

	/**
	 * The stored text, built when missing. '' = nothing to list (or the build failed).
	 *
	 * @param int|null $now Unix time.
	 * @return string
	 */
	public static function get( $now = null ) {
		$cached = get_transient( self::CACHE );
		if ( is_string( $cached ) ) {
			return $cached;
		}
		$now    = null === $now ? time() : (int) $now;
		$before = Repository::failed();
		Repository::forget_failures();
		$text   = FailSafe::run(
			function () use ( $now ) {
				return self::build( $now );
			}
		);
		$failed = Repository::failed();
		if ( $before ) {
			Repository::remember_failure(); // A caller's own failed read.
		}
		if ( ! is_string( $text ) ) {
			return '';
		}
		if ( $failed ) {
			return $text; // Without the crawl data: not worth keeping for a day.
		}
		set_transient( self::CACHE, $text, DAY_IN_SECONDS );
		return $text;
	}

	/**
	 * Builds the text from crawl data and posts.
	 *
	 * @param int $now Unix time.
	 * @return string
	 */
	public static function build( $now ) {
		$to        = Days::today( $now, wp_timezone() );
		$most_read = array();
		$ids       = array();
		foreach ( Repository::top_pages( Days::add( $to, -29 ), $to, 50, null, 'seo_search' ) as $row ) {
			if ( count( $most_read ) >= self::LIMIT ) {
				break;
			}
			$id   = url_to_postid( home_url( $row['path'] ) );
			$post = $id ? get_post( $id ) : null;
			if ( ! $post instanceof \WP_Post || isset( $ids[ $post->ID ] ) || ! self::eligible( $post ) ) {
				continue;
			}
			$ids[ $post->ID ] = true;
			$most_read[]      = self::entry( $post );
		}
		$recent = array();
		$query  = new \WP_Query(
			array(
				'post_type'           => self::post_types(),
				'post_status'         => 'publish',
				'has_password'        => false,
				'post__not_in'        => array_keys( $ids ),
				'orderby'             => 'date',
				'order'               => 'DESC',
				'posts_per_page'      => 30,
				'no_found_rows'       => true,
				'ignore_sticky_posts' => true,
				'suppress_filters'    => true,
			)
		);
		foreach ( $query->posts as $post ) {
			if ( count( $recent ) >= self::LIMIT ) {
				break;
			}
			if ( $post instanceof \WP_Post && self::eligible( $post ) ) {
				$recent[] = self::entry( $post );
			}
		}
		return Builder::render(
			Builder::site_name( get_bloginfo( 'name' ), home_url( '/' ) ),
			get_bloginfo( 'description' ),
			$most_read,
			$recent
		);
	}

	/**
	 * Whether a post may be listed: published, no password, viewable type, not noindex, not filtered out.
	 *
	 * @param \WP_Post $post Post.
	 * @return bool
	 */
	public static function eligible( \WP_Post $post ) {
		$ok = 'publish' === $post->post_status
			&& '' === (string) $post->post_password
			&& in_array( $post->post_type, self::post_types(), true )
			&& ! Noindex::is_noindex( $post );
		return $ok && (bool) apply_filters( 'crawlward_llms_txt_include', true, $post );
	}

	/**
	 * Drops the stored copy.
	 */
	public static function flush() {
		delete_transient( self::CACHE );
	}

	/**
	 * Drops the stored copy when a noindex setting of Yoast or Rank Math changes.
	 *
	 * @param mixed  $meta_id   Meta id(s).
	 * @param int    $object_id Post id.
	 * @param string $meta_key  Meta key.
	 */
	public static function flush_on_meta( $meta_id, $object_id, $meta_key ) {
		if ( in_array( $meta_key, Noindex::META_KEYS, true ) ) {
			self::flush();
		}
	}

	/**
	 * Hooks that change what the file would say. They do work only when something is written.
	 */
	public static function register_flush_hooks() {
		$hooks = array( 'transition_post_status', 'save_post', 'deleted_post', 'trashed_post', 'update_option_blogname', 'update_option_blogdescription', 'update_option_blog_public', 'update_option_permalink_structure', 'update_option_wpseo_titles', 'add_option_wpseo_titles', 'update_option_rank-math-options-titles', 'add_option_rank-math-options-titles', 'activated_plugin', 'deactivated_plugin' );
		foreach ( $hooks as $hook ) {
			add_action( $hook, array( __CLASS__, 'flush' ), 10, 0 );
		}
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'flush_on_meta' ), 10, 3 );
		}
	}

	/**
	 * Public, viewable post types except attachments.
	 *
	 * @return string[]
	 */
	private static function post_types() {
		$types = array();
		foreach ( get_post_types( array( 'public' => true ) ) as $type ) {
			if ( 'attachment' !== $type && is_post_type_viewable( $type ) ) {
				$types[] = $type;
			}
		}
		return $types;
	}

	/**
	 * One list entry.
	 *
	 * @param \WP_Post $post Post.
	 * @return array{title: string, url: string, description: string}
	 */
	private static function entry( \WP_Post $post ) {
		if ( has_excerpt( $post ) ) {
			$description = Builder::line_text( $post->post_excerpt );
		} else {
			$description = Builder::excerpt( Builder::line_text( wp_strip_all_tags( strip_shortcodes( excerpt_remove_blocks( $post->post_content ) ) ) ) );
		}
		return array(
			'title'       => get_the_title( $post ),
			'url'         => (string) get_permalink( $post ),
			'description' => $description,
		);
	}
}
