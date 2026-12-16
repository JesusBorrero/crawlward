<?php
/**
 * The admin page: who sees it, and that nothing of it is loaded anywhere else.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

use Crawlward\Admin\Page;
use Crawlward\Options;
use WP_UnitTestCase;

class AdminPageTest extends WP_UnitTestCase {

	const HOOK = 'toplevel_page_crawlward';

	/** @var string */
	private $build;

	public function set_up() {
		parent::set_up();
		$this->build = get_temp_dir() . 'crawlward-build-' . wp_generate_password( 8, false ) . '/';
		mkdir( $this->build );
		file_put_contents( $this->build . 'index.asset.php', "<?php return array( 'dependencies' => array( 'wp-element', 'wp-i18n' ), 'version' => 'abc' );" );
		file_put_contents( $this->build . 'index.js', '' );
		file_put_contents( $this->build . 'index.css', '' );
		Page::$build = $this->build;
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$GLOBALS['wp_scripts'] = null;
		$GLOBALS['wp_styles']  = null;
	}

	public function tear_down() {
		array_map( 'unlink', glob( $this->build . '*' ) );
		rmdir( $this->build );
		Page::$build = null;
		delete_option( Options::ONBOARDING );
		$GLOBALS['menu']       = null;
		$GLOBALS['submenu']    = null;
		$GLOBALS['wp_scripts'] = null;
		$GLOBALS['wp_styles']  = null;
		parent::tear_down();
	}

	private static function loaded() {
		return array( wp_script_is( 'crawlward-admin', 'enqueued' ), wp_style_is( 'crawlward-admin', 'enqueued' ) );
	}

	private static function start() {
		$data = implode( "\n", (array) wp_scripts()->get_data( 'crawlward-admin', 'before' ) );
		return preg_match( '/window\.crawlwardAdmin = (\{.*\});/', $data, $m ) ? json_decode( $m[1], true ) : null;
	}

	private static function rendered() {
		ob_start();
		Page::render();
		return ob_get_clean();
	}

	public function test_menu_needs_an_administrator() {
		$GLOBALS['menu'] = array();
		Page::menu();
		$item = array_values( $GLOBALS['menu'] )[0];
		$this->assertSame( array( 'Crawlward', 'manage_options', 'crawlward' ), array( $item[0], $item[1], $item[2] ) );
		$this->assertSame( self::HOOK, get_plugin_page_hookname( Page::SLUG, '' ) );
	}

	public function test_loaded_only_on_our_page() {
		foreach ( array( 'index.php', 'plugins.php', 'settings_page_crawlward-other' ) as $hook ) {
			Page::enqueue( $hook );
			$this->assertSame( array( false, false ), self::loaded(), $hook );
		}
		Page::enqueue( self::HOOK );
		$this->assertSame( array( true, true ), self::loaded() );
		$script = wp_scripts()->registered['crawlward-admin'];
		$this->assertSame( 'abc', $script->ver );
		$this->assertSame( 'crawlward', $script->textdomain );
		$this->assertContains( 'wp-components', wp_styles()->registered['crawlward-admin']->deps );
		$this->assertSame( 'replace', wp_styles()->get_data( 'crawlward-admin', 'rtl' ) );
	}

	public function test_start_object() {
		Page::enqueue( self::HOOK );
		$start = self::start();
		$this->assertSame( array( 'setupDone', 'enforcement', 'restUrl', 'readingUrl', 'permalinkUrl', 'generalUrl', 'locale' ), array_keys( $start ) );
		$this->assertFalse( $start['setupDone'] );
		$this->assertSame(
			array(
				'on'            => false,
				'dormant_rules' => false,
				'allows_all'    => false,
			),
			$start['enforcement']
		);
		$this->assertSame( rest_url( 'crawlward/v1' ), $start['restUrl'] );
		$this->assertSame( 'en-US', $start['locale'] );
	}

	public function test_start_object_knows_setup_is_finished() {
		update_option( Options::ONBOARDING, array( 'completed_at' => 1765512000 ) );
		Page::enqueue( self::HOOK );
		$this->assertTrue( self::start()['setupDone'] );
	}

	public function test_page_has_a_place_for_the_screens() {
		$html = self::rendered();
		$this->assertStringContainsString( 'id="crawlward-admin"', $html );
		$this->assertStringContainsString( '<hr class="wp-header-end"><div id="crawlward-admin">', $html, 'WordPress moves notices behind this line, or else into our title' );
		$this->assertStringContainsString( '<noscript>', $html );
	}

	public function test_missing_files_are_named() {
		Page::$build = $this->build . 'nothing/';
		Page::enqueue( self::HOOK );
		$this->assertSame( array( false, false ), self::loaded() );
		$html = self::rendered();
		$this->assertStringContainsString( 'Crawlward is incomplete. Please install it again.', $html );
		$this->assertStringNotContainsString( 'id="crawlward-admin"', $html );
	}

	public function test_link_on_the_plugins_page() {
		$links = Page::links( array( 'deactivate' => 'x' ) );
		$this->assertStringContainsString( 'admin.php?page=crawlward', reset( $links ) );
		$this->assertCount( 2, $links );
	}

	public function test_nothing_on_public_pages() {
		Page::register( CRAWLWARD_FILE );
		$this->go_to( home_url( '/' ) );
		do_action( 'wp_enqueue_scripts' );
		$this->assertSame( array( false, false ), self::loaded() );
		$this->assertNotFalse( has_action( 'admin_menu', array( Page::class, 'menu' ) ) );
		$this->assertNotFalse( has_action( 'admin_enqueue_scripts', array( Page::class, 'enqueue' ) ) );
	}
}
