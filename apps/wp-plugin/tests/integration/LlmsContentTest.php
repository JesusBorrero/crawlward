<?php
/**
 * llms.txt content selection and cache.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

use Crawlward\Data\Days;
use Crawlward\Data\Repository;
use Crawlward\Llms\Content;
use WP_UnitTestCase;

class LlmsContentTest extends WP_UnitTestCase {

	use Tables;

	public function set_up() {
		parent::set_up();
		$this->tables_set_up();
		$this->start_transaction(); // The tables' DDL committed the suite's transaction; posts and options must still roll back.
		$this->set_permalink_structure( '/%postname%/' );
		update_option( 'blogname', 'Example Blog' );
		update_option( 'blogdescription', 'Notes on bread' );
		delete_transient( Content::CACHE );
	}

	public function tear_down() {
		remove_all_filters( 'crawlward_llms_txt_include' );
		global $wpdb;
		$wpdb->query( 'ROLLBACK' );
		$this->tables_tear_down();
		parent::tear_down();
	}

	/** A published post with a fixed slug, title and date. */
	private function post( $slug, array $args = array() ) {
		return self::factory()->post->create(
			array_merge(
				array(
					'post_name'    => $slug,
					'post_title'   => ucfirst( $slug ),
					'post_content' => 'Body of ' . $slug,
					'post_excerpt' => '',
					'post_status'  => 'publish',
					'post_date'    => '2026-01-01 10:00:00',
				),
				$args
			)
		);
	}

	/** Updates one field of a post. */
	private function set_post( $id, $field, $value ) {
		wp_update_post(
			array(
				'ID'   => $id,
				$field => $value,
			)
		);
	}

	/** A daily_page row $ago days before today (site timezone). */
	private function crawl( $path, $crawls, $ago = 0, $category = 'training' ) {
		global $wpdb;
		$wpdb->insert(
			$this->table( 'daily_page' ),
			array(
				'day'       => Days::add( Days::today( time(), wp_timezone() ), -$ago ),
				'path_hash' => md5( $path, true ),
				'path'      => $path,
				'category'  => $category,
				'crawls'    => $crawls,
			)
		);
	}

	/** Titles under a section heading of the built file, in order. */
	private static function titles( $text, $heading ) {
		$parts = explode( '## ' . $heading . "\n", $text, 2 );
		if ( ! isset( $parts[1] ) ) {
			return array();
		}
		$section = explode( "\n## ", $parts[1], 2 )[0];
		preg_match_all( '/^- \[([^\]]*)\]/m', $section, $m );
		return $m[1];
	}

	public function test_most_read_order() {
		foreach ( array( 'alpha', 'beta', 'gamma', 'delta', 'epsilon' ) as $i => $slug ) {
			$this->post( $slug, array( 'post_date' => '2025-0' . ( $i + 1 ) . '-01 10:00:00' ) );
		}
		$this->crawl( '/alpha/', 5 );
		$this->crawl( '/beta/', 9, 3, 'ai_search' );
		$this->crawl( '/gamma/', 2, 29 );
		$this->crawl( '/delta/', 50, 1, 'seo_search' );
		$this->crawl( '/epsilon/', 40, 30 );
		$text = Content::build( time() );
		$this->assertSame( array( 'Beta', 'Alpha', 'Gamma' ), self::titles( $text, 'Most read by AI' ) );
		$this->assertSame( array( 'Epsilon', 'Delta' ), self::titles( $text, 'Recent posts' ) );
		$this->assertStringStartsWith( "# Example Blog\n\n> Notes on bread\n", $text );
	}

	public function test_unmapped_paths_skipped() {
		$this->post( 'alpha' );
		$this->crawl( '/no-such-page/', 99 );
		$this->crawl( '/llms.txt', 98 );
		$this->crawl( '/alpha/', 1 );
		$this->assertSame( array( 'Alpha' ), self::titles( Content::build( time() ), 'Most read by AI' ) );
	}

	public function test_plain_permalink_path_maps() {
		$id = $this->post( 'alpha' );
		$this->crawl( '/?p=' . $id, 3 );
		$this->assertSame( array( 'Alpha' ), self::titles( Content::build( time() ), 'Most read by AI' ) );
	}

	public function test_most_read_rechecks_eligibility() {
		$ids = array();
		for ( $i = 1; $i <= 11; $i++ ) {
			$ids[ $i ] = $this->post( 'p' . $i );
			$this->crawl( '/p' . $i . '/', 100 - $i );
		}
		wp_trash_post( $ids[1] );
		wp_update_post(
			array(
				'ID'            => $ids[2],
				'post_password' => 'secret',
			)
		);
		$this->post( 'p12' );
		$this->crawl( '/p12/', 1 );
		$titles = self::titles( Content::build( time() ), 'Most read by AI' );
		$this->assertCount( 10, $titles );
		$this->assertSame( 'P3', $titles[0] );
		$this->assertSame( 'P12', $titles[9] );
	}

	public function test_exclusions() {
		register_post_type( 'secret', array( 'public' => false ) );
		$this->post( 'visible' );
		$this->post( 'private-one', array( 'post_status' => 'private' ) );
		$this->post( 'locked', array( 'post_password' => 'x' ) );
		$this->post( 'draft-one', array( 'post_status' => 'draft' ) );
		$this->post(
			'future-one',
			array(
				'post_status' => 'future',
				'post_date'   => '2099-01-01 10:00:00',
			)
		);
		$this->post( 'hidden-type', array( 'post_type' => 'secret' ) );
		$yoast = $this->post( 'yoast-noindex' );
		update_post_meta( $yoast, '_yoast_wpseo_meta-robots-noindex', '1' );
		$rank = $this->post( 'rank-noindex' );
		update_post_meta( $rank, 'rank_math_robots', array( 'noindex' ) );
		$this->post( 'filtered' );
		add_filter(
			'crawlward_llms_txt_include',
			function ( $keep, $post ) {
				return 'filtered' === $post->post_name ? false : $keep;
			},
			10,
			2
		);
		self::factory()->attachment->create( array( 'post_title' => 'Attachment' ) );
		foreach ( array( 'private-one', 'locked', 'yoast-noindex', 'hidden-type' ) as $slug ) {
			$this->crawl( '/' . $slug . '/', 5 );
		}
		$text = Content::build( time() );
		$this->assertSame( array(), self::titles( $text, 'Most read by AI' ) );
		$this->assertSame( array( 'Visible' ), self::titles( $text, 'Recent posts' ) );
		unregister_post_type( 'secret' );
	}

	public function test_post_type_defaults_when_plugins_active() {
		if ( ! defined( 'WPSEO_VERSION' ) ) {
			define( 'WPSEO_VERSION', 'test' );
		}
		if ( ! class_exists( 'RankMath' ) ) {
			eval( 'final class RankMath {}' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- test stand-in for an active Rank Math.
		}
		$this->post( 'a-post' );
		self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_title'  => 'A page',
				'post_status' => 'publish',
			)
		);
		update_option( 'wpseo_titles', array( 'noindex-page' => true ) );
		$this->assertSame( array( 'A-post' ), self::titles( Content::build( time() ), 'Recent posts' ) );
		update_option( 'wpseo_titles', array() );
		update_option(
			'rank-math-options-titles',
			array(
				'pt_post_custom_robots' => 'on',
				'pt_post_robots'        => array( 'noindex' ),
			)
		);
		$this->assertSame( array( 'A page' ), self::titles( Content::build( time() ), 'Recent posts' ) );
		delete_option( 'wpseo_titles' );
		delete_option( 'rank-math-options-titles' );
	}

	public function test_recent_excludes_most_read_and_limits() {
		for ( $i = 1; $i <= 25; $i++ ) {
			$this->post( 'r' . $i, array( 'post_date' => sprintf( '2026-01-%02d 10:00:00', $i ) ) );
		}
		$this->crawl( '/r25/', 3 );
		$this->crawl( '/r24/', 2 );
		$this->crawl( '/r3/', 1 );
		$text = Content::build( time() );
		$this->assertSame( array( 'R25', 'R24', 'R3' ), self::titles( $text, 'Most read by AI' ) );
		$this->assertSame( array( 'R23', 'R22', 'R21', 'R20', 'R19', 'R18', 'R17', 'R16', 'R15', 'R14' ), self::titles( $text, 'Recent posts' ) );
	}

	public function test_recent_follows_other_plugins_query_filters() {
		$this->post( 'shown', array( 'post_date' => '2026-01-02 10:00:00' ) );
		$hidden = $this->post( 'members only', array( 'post_date' => '2026-01-03 10:00:00' ) );
		$hide   = function ( $where ) use ( $hidden ) {
			global $wpdb;
			return $where . $wpdb->prepare( " AND {$wpdb->posts}.ID <> %d", $hidden ); // A membership plugin hiding a post.
		};
		add_filter( 'posts_where', $hide );
		$text = Content::build( time() );
		remove_filter( 'posts_where', $hide );
		$this->assertSame( array( 'Shown' ), self::titles( $text, 'Recent posts' ) );
	}

	public function test_pages_count() {
		self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_title'  => 'About',
				'post_status' => 'publish',
			)
		);
		$this->assertSame( array( 'About' ), self::titles( Content::build( time() ), 'Recent posts' ) );
	}

	public function test_description_from_excerpt_or_content() {
		$this->post( 'with-excerpt', array( 'post_excerpt' => 'Hand written <b>summary</b>.' ) );
		$words = implode( ' ', array_map( 'strval', range( 1, 30 ) ) );
		$this->post(
			'from-content',
			array(
				'post_date'    => '2026-02-01 10:00:00',
				'post_content' => "<!-- wp:paragraph --><p>[gallery ids=\"1\"]{$words}</p><!-- /wp:paragraph -->",
			)
		);
		$text = Content::build( time() );
		$this->assertStringContainsString( '- [With-excerpt](' . get_permalink( get_page_by_path( 'with-excerpt', OBJECT, 'post' ) ) . "): Hand written summary.\n", $text );
		$this->assertStringContainsString( '): ' . implode( ' ', range( 1, 25 ) ) . "…\n", $text );
	}

	public function test_description_empty_for_shortcode_only_post() {
		$id = $this->post( 'gallery-only', array( 'post_content' => '[gallery ids="1,2"]' ) );
		$this->assertStringContainsString( '- [Gallery-only](' . get_permalink( $id ) . ")\n", Content::build( time() ) );
	}

	public function test_cache_reused() {
		$this->post( 'alpha' );
		$first = Content::get();
		$this->assertNotSame( '', $first );
		$builds = 0;
		add_filter(
			'crawlward_llms_txt_include',
			function ( $keep ) use ( &$builds ) {
				++$builds;
				return $keep;
			}
		);
		$this->assertSame( $first, Content::get() );
		$this->assertSame( 0, $builds );
	}

	public function test_flush_hooks() {
		$id = $this->post( 'alpha' );
		Content::register_flush_hooks();
		$changes = array(
			function () {
				$this->post( 'beta' );
			},
			function () {
				update_option( 'blogname', 'Renamed' );
			},
			function () use ( $id ) {
				update_post_meta( $id, '_yoast_wpseo_meta-robots-noindex', '1' );
			},
			function () use ( $id ) {
				wp_trash_post( $id );
			},
		);
		foreach ( $changes as $i => $change ) {
			Content::get();
			$this->assertNotFalse( get_transient( Content::CACHE ), "primed $i" );
			$change();
			$this->assertFalse( get_transient( Content::CACHE ), "flushed $i" );
		}
		Content::get();
		update_post_meta( $this->post( 'gamma' ), 'unrelated', 1 );
		Content::get();
		update_post_meta( $id, 'unrelated', 2 );
		$this->assertNotFalse( get_transient( Content::CACHE ) );
	}

	public function test_unrelated_saves_keep_the_copy() {
		$id = $this->post( 'alpha' );
		Content::register_flush_hooks();
		Content::get();
		foreach ( array( 'nav_menu_item', 'oembed_cache' ) as $type ) {
			self::factory()->post->create( array( 'post_type' => $type ) );
		}
		wp_save_post_revision( $id );
		$draft = $this->post( 'draft-one', array( 'post_status' => 'draft' ) );
		$this->set_post( $draft, 'post_title', 'Still a draft' );
		$this->assertNotFalse( get_transient( Content::CACHE ) );
		wp_publish_post( $draft );
		$this->assertFalse( get_transient( Content::CACHE ), 'publishing a listed post flushes' );
		Content::get();
		$this->set_post( $draft, 'post_status', 'draft' );
		$this->assertFalse( get_transient( Content::CACHE ), 'unpublishing flushes' );
	}

	public function test_flush_handlers_never_throw() {
		$id = $this->post( 'alpha' );
		Content::get();
		$boom = function () {
			throw new \RuntimeException( 'other code failed' );
		};
		add_action( 'delete_transient_' . Content::CACHE, $boom );
		Content::flush();
		Content::flush_on_meta( 1, $id, '_yoast_wpseo_meta-robots-noindex' );
		remove_action( 'delete_transient_' . Content::CACHE, $boom );
		$this->assertTrue( true, 'no exception escaped' );
	}

	public function test_failed_build_is_remembered_for_a_few_minutes() {
		$this->post( 'alpha' );
		$builds = 0;
		add_filter(
			'crawlward_llms_txt_include',
			function () use ( &$builds ) {
				++$builds;
				throw new \RuntimeException( 'filter failed' );
			}
		);
		$this->assertSame( '', Content::get() );
		$this->assertSame( '', Content::get() );
		$this->assertSame( 1, $builds );
		$timeout = (int) get_option( '_transient_timeout_' . Content::CACHE );
		$this->assertLessThanOrEqual( time() + 5 * MINUTE_IN_SECONDS, $timeout );
	}

	public function test_copy_belongs_to_the_address_it_was_built_for() {
		$this->post( 'alpha' );
		$home = 'https://one.example';
		$swap = function ( $url, $path ) use ( &$home ) {
			return $home . '/' . ltrim( $path, '/' );
		};
		add_filter( 'home_url', $swap, 10, 2 );
		$this->assertStringContainsString( 'https://one.example/', Content::get() );
		$home = 'https://two.example';
		$text = Content::get();
		remove_filter( 'home_url', $swap, 10 );
		$this->assertStringContainsString( 'https://two.example/', $text );
		$this->assertStringNotContainsString( 'https://one.example/', $text );
	}

	public function test_trashed_post_with_its_slug_is_not_listed() {
		global $wpdb;
		$id = $this->post( 'kept-slug' );
		$this->crawl( '/kept-slug/', 50 );
		$wpdb->update( $wpdb->posts, array( 'post_status' => 'trash' ), array( 'ID' => $id ) ); // Slug unchanged.
		clean_post_cache( $id );
		$this->assertSame( array(), self::titles( Content::build( time() ), 'Most read by AI' ) );
	}

	public function test_administrator_build_skips_private_and_draft_posts() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->post( 'secret', array( 'post_status' => 'private' ) );
		$this->post( 'unfinished', array( 'post_status' => 'draft' ) );
		$this->post( 'public' );
		$this->crawl( '/secret/', 90 );
		$this->crawl( '/unfinished/', 80 );
		$this->crawl( '/?p=' . $this->post( 'pending-one', array( 'post_status' => 'pending' ) ), 70 );
		$this->crawl( '/public/', 10 );
		$this->assertSame( array( 'Public' ), self::titles( Content::build( time() ), 'Most read by AI' ) );
		wp_set_current_user( 0 );
	}

	public function test_seo_settings_and_plugin_changes_flush() {
		$this->post( 'alpha' );
		Content::register_flush_hooks();
		$changes = array(
			function () {
				update_option( 'wpseo_titles', array( 'noindex-post' => true ) );
			},
			function () {
				update_option( 'rank-math-options-titles', array( 'pt_post_custom_robots' => 'on' ) );
			},
			function () {
				do_action( 'activated_plugin', 'wordpress-seo/wp-seo.php', false );
			},
			function () {
				do_action( 'deactivated_plugin', 'wordpress-seo/wp-seo.php', false );
			},
		);
		foreach ( $changes as $i => $change ) {
			Content::get();
			$this->assertNotFalse( get_transient( Content::CACHE ), "primed $i" );
			$change();
			$this->assertFalse( get_transient( Content::CACHE ), "flushed $i" );
		}
	}

	public function test_empty_site_caches_empty_string() {
		$this->assertSame( '', Content::get() );
		$this->assertSame( '', get_transient( Content::CACHE )['text'] );
	}

	public function test_failed_read_is_not_stored() {
		$this->post( 'bread' );
		$repair = $this->break_table( 'daily_page' );
		Repository::forget_failures();
		Content::get();
		$this->assertTrue( Repository::failed() );
		$this->assertFalse( get_transient( Content::CACHE ) );
		$repair();
		Repository::forget_failures();
	}
}
