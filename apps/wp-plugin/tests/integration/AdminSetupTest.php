<?php
/**
 * Setup opens by itself after the first activation, once.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

use Crawlward\Admin\Page;
use Crawlward\Admin\Setup;
use Crawlward\Lifecycle\Activator;
use Crawlward\Options;
use WP_UnitTestCase;

class AdminSetupTest extends WP_UnitTestCase {

	use Tables;

	public function set_up() {
		parent::set_up();
		$this->tables_set_up();
		$this->forget();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down() {
		$this->forget();
		unset( $_GET['activate-multi'] );
		$this->tables_tear_down();
		parent::tear_down();
	}

	private function forget() {
		delete_option( Options::ONBOARDING );
		delete_option( Setup::MARKER );
	}

	public function test_first_activation_opens_setup_once() {
		Activator::activate( false );
		$this->assertSame( array( 'completed_at' => null ), get_option( Options::ONBOARDING ) );
		$this->assertSame( Page::url(), Setup::maybe_open() );
		$this->assertNull( Setup::maybe_open() );
	}

	public function test_never_a_second_time() {
		Setup::on_activation( false );
		Setup::maybe_open();
		Setup::on_activation( false );
		$this->assertNull( Setup::maybe_open() );
	}

	public function test_finished_setup_is_kept() {
		update_option( Options::ONBOARDING, array( 'completed_at' => 5 ) );
		Setup::on_activation( false );
		$this->assertSame( array( 'completed_at' => 5 ), get_option( Options::ONBOARDING ) );
		$this->assertNull( Setup::maybe_open() );
	}

	public function test_not_from_the_command_line() {
		Setup::on_activation( true );
		$this->assertSame( array( 'completed_at' => null ), get_option( Options::ONBOARDING ) );
		$this->assertNull( Setup::maybe_open() );
	}

	public function test_not_when_several_plugins_are_activated() {
		Setup::on_activation( false );
		$_GET['activate-multi'] = 'true';
		$this->assertNull( Setup::maybe_open() );
		unset( $_GET['activate-multi'] );
		$this->assertNull( Setup::maybe_open(), 'Not on the page after it either.' );
	}

	public function test_an_old_marker_is_not_followed() {
		Setup::on_activation( false );
		update_option( Setup::MARKER, time() - 61, true );
		$this->assertNull( Setup::maybe_open() );
		$this->assertFalse( get_option( Setup::MARKER ) );
	}

	public function test_other_admin_pages_cost_no_query() {
		global $wpdb;
		wp_load_alloptions();
		$before = $wpdb->num_queries;
		$this->assertNull( Setup::maybe_open() );
		$this->assertSame( $before, $wpdb->num_queries );
	}

	/** @dataProvider background */
	public function test_waits_for_a_real_page( $filter ) {
		Setup::on_activation( false );
		add_filter( $filter, '__return_true' );
		$this->assertNull( Setup::maybe_open() );
		remove_filter( $filter, '__return_true' );
		$this->assertSame( Page::url(), Setup::maybe_open() );
	}

	public static function background() {
		return array(
			'ajax' => array( 'wp_doing_ajax' ),
			'cron' => array( 'wp_doing_cron' ),
		);
	}

	public function test_a_form_being_sent_is_not_interrupted() {
		Setup::on_activation( false );
		$method                    = isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : 'GET';
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$this->assertNull( Setup::maybe_open() );
		$_SERVER['REQUEST_METHOD'] = $method;
		$this->assertSame( Page::url(), Setup::maybe_open() );
	}

	public function test_waits_for_an_administrator() {
		Setup::on_activation( false );
		$admin = get_current_user_id();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertNull( Setup::maybe_open() );
		wp_set_current_user( $admin );
		$this->assertSame( Page::url(), Setup::maybe_open() );
	}
}
