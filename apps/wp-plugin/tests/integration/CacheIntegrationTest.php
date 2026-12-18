<?php
/**
 * The "keep my cache plugin configured" switch.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

use Crawlward\Cache\Integration;
use Crawlward\Cache\SelfTest;
use Crawlward\Cache\Tokens;
use Crawlward\Lifecycle\Activator;
use Crawlward\Lifecycle\Deactivator;
use Crawlward\Lifecycle\Uninstaller;
use Crawlward\Logging\Logger;
use Crawlward\Options;
use Crawlward\Plugin;
use Crawlward\Policy\Enforcer;
use Crawlward\Registry\Store;
use Crawlward\Request;
use Crawlward\Tests\Integration\Stubs\FakeAdapter;
use WP_UnitTestCase;

require_once __DIR__ . '/stubs/FakeAdapter.php';

class CacheIntegrationTest extends WP_UnitTestCase {

	use Tables;

	/** @var FakeAdapter */
	private $one;

	/** @var FakeAdapter */
	private $two;

	public function set_up() {
		parent::set_up();
		$this->one             = new FakeAdapter( 'one', array( 'MyBot' ) );
		$this->two             = new FakeAdapter( 'two' );
		Integration::$adapters = array( $this->one, $this->two );
		$this->tables_set_up();
		foreach ( Options::defaults() as $name => $default ) {
			add_option( $name, $default['value'], '', $default['autoload'] ? 'yes' : 'no' );
		}
		Store::install( self::snapshot() );
		add_filter( 'pre_http_request', array( __CLASS__, 'no_http' ) );
		wp_clear_scheduled_hook( SelfTest::ONCE_HOOK );
	}

	public function tear_down() {
		Deactivator::deactivate();
		$this->tables_tear_down();
		Integration::$adapters = null;
		Integration::$cli      = null;
		parent::tear_down();
	}

	public static function no_http() {
		return new \WP_Error( 'http_request_failed', 'tests' );
	}

	private static function snapshot() {
		return Store::bundled( CRAWLWARD_DIR . 'data/registry.snapshot.json' );
	}

	private static function with_bot( $token, $category = 'training' ) {
		$registry           = self::snapshot();
		$bot                = $registry['bots'][0];
		$bot['id']          = 'brand-new';
		$bot['category']    = $category;
		$bot['ua_tokens']   = array( $token );
		$registry['bots'][] = $bot;
		return $registry;
	}

	private static function flip( $on ) {
		update_option( Options::SETTINGS, array_merge( Options::settings(), array( 'cache_autoconfig' => $on ) ) );
	}

	private static function tokens() {
		return Tokens::from_index( get_option( Options::REGISTRY_INDEX ) );
	}

	private static function record( $id ) {
		$stored = get_option( Options::CACHE_INTEGRATION );
		return isset( $stored['adapters'][ $id ] ) ? $stored['adapters'][ $id ] : null;
	}

	private function skip_on_multisite() {
		if ( is_multisite() ) {
			$this->markTestSkipped( 'Auto-configuration is off on multisite.' );
		}
	}

	public function test_switch_on_applies() {
		$this->skip_on_multisite();
		self::flip( true );
		$this->assertSame( array_merge( array( 'MyBot' ), self::tokens() ), $this->one->tokens );
		$this->assertSame( self::tokens(), $this->two->tokens );
		$this->assertContains( 'GPTBot', $this->one->tokens );
		$this->assertNotContains( 'Googlebot', $this->one->tokens );
		$record = self::record( 'one' );
		$this->assertSame( self::tokens(), $record['added'] );
		$this->assertNull( $record['error'] );
		$this->assertFalse( $record['pending_revert'] );
		$this->assertEqualsWithDelta( time(), $record['applied'], 5 );
		$this->assertSame( self::snapshot()['version'], get_option( Options::CACHE_INTEGRATION )['registry_version'] );
		$this->assertNotFalse( wp_next_scheduled( SelfTest::ONCE_HOOK ) );
	}

	public function test_switch_off_reverts_exactly() {
		$this->skip_on_multisite();
		self::flip( true );
		$this->one->tokens[] = 'AddedLater';
		wp_clear_scheduled_hook( SelfTest::ONCE_HOOK );
		self::flip( false );
		$this->assertSame( array( 'MyBot', 'AddedLater' ), $this->one->tokens );
		$this->assertSame( array(), $this->two->tokens );
		$this->assertNull( self::record( 'one' ) );
		$this->assertNotFalse( wp_next_scheduled( SelfTest::ONCE_HOOK ) );
	}

	public function test_switch_cycle() {
		$this->skip_on_multisite();
		self::flip( true );
		$this->one->tokens = array_values( array_diff( $this->one->tokens, array( 'GPTBot' ) ) );
		Integration::reconcile();
		$this->assertNotContains( 'GPTBot', $this->one->tokens, 'not re-added while on' );
		Integration::reconcile();
		$this->assertNotContains( 'GPTBot', $this->one->tokens, 'nor on a later run' );
		$this->assertSame( array( 'GPTBot' ), self::record( 'one' )['declined'] );
		self::flip( false );
		$this->assertSame( array( 'MyBot' ), $this->one->tokens );
		self::flip( true );
		$this->assertContains( 'GPTBot', $this->one->tokens, 'off and on re-adds everything' );
	}

	public function test_unrelated_settings_change_does_nothing() {
		self::flip( false );
		update_option( Options::SETTINGS, array_merge( Options::settings(), array( 'retention_days' => 12 ) ) );
		$this->assertSame( 0, $this->one->writes );
		$this->assertFalse( wp_next_scheduled( SelfTest::ONCE_HOOK ) );
	}

	public function test_nothing_rewritten_when_nothing_changed() {
		$this->skip_on_multisite();
		self::flip( true );
		Integration::reconcile();
		$this->assertSame( 1, $this->one->writes );
	}

	public function test_registry_installed_reapplies() {
		$this->skip_on_multisite();
		self::flip( true );
		Store::install( self::with_bot( 'BrandNewBot' ) );
		$this->assertContains( 'BrandNewBot', $this->one->tokens );
		Store::install( self::snapshot() );
		$this->assertNotContains( 'BrandNewBot', $this->one->tokens );
		$this->assertContains( 'MyBot', $this->one->tokens );
	}

	public function test_registry_installed_while_off() {
		Store::install( self::with_bot( 'BrandNewBot' ) );
		$this->assertSame( 0, $this->one->writes );
		$this->assertSame( array( 'MyBot' ), $this->one->tokens );
	}

	/** Broken registry data must not be read as "no bots wanted any more". */
	public function test_missing_registry_changes_nothing() {
		$this->skip_on_multisite();
		self::flip( true );
		$before = $this->one->tokens;
		delete_option( Options::REGISTRY_INDEX );
		Integration::reconcile();
		$this->assertSame( $before, $this->one->tokens );
	}

	public function test_one_adapter_failure_isolated() {
		$this->skip_on_multisite();
		$this->one->fails = 'config is not writable';
		self::flip( true );
		$this->assertSame( array( 'MyBot' ), $this->one->tokens );
		$this->assertSame( 'config is not writable', self::record( 'one' )['error'] );
		$this->assertContains( 'GPTBot', $this->two->tokens );
		$this->assertTrue( Options::flag( Options::settings(), 'cache_autoconfig' ) );
		// Once it works again everything goes in: a failed write is not a user removal.
		$this->one->fails = null;
		Integration::reconcile();
		$this->assertSame( array_merge( array( 'MyBot' ), self::tokens() ), $this->one->tokens );
		$this->assertNull( self::record( 'one' )['error'] );
	}

	/** Seeing the error, the user adds a bot by hand: that entry is theirs, not ours. */
	public function test_entries_the_user_adds_after_a_failed_write_survive() {
		$this->skip_on_multisite();
		$this->one->fails = '.htaccess is not writable';
		self::flip( true );
		$this->assertSame( array(), self::record( 'one' )['added'] );
		$this->one->tokens[] = 'GPTBot';
		$this->one->fails    = null;
		Integration::reconcile();
		$this->assertNotContains( 'GPTBot', self::record( 'one' )['added'] );
		self::flip( false );
		$this->assertSame( array( 'MyBot', 'GPTBot' ), $this->one->tokens );
	}

	/** The list changed but regenerating failed: the tokens are still known to be ours. */
	public function test_half_done_write_can_still_be_undone() {
		$this->skip_on_multisite();
		$this->one->fails             = 'rules not written';
		$this->one->fails_after_write = true;
		self::flip( true );
		$this->assertContains( 'GPTBot', $this->one->tokens );
		$this->one->fails = null;
		self::flip( false );
		$this->assertSame( array( 'MyBot' ), $this->one->tokens );
	}

	public function test_failed_revert_is_retried() {
		$this->skip_on_multisite();
		self::flip( true );
		$this->one->fails = 'config is not writable';
		self::flip( false );
		$this->assertSame( 'config is not writable', self::record( 'one' )['error'] );
		$this->assertTrue( self::record( 'one' )['pending_revert'] );
		$this->one->fails = null;
		Integration::reconcile();
		$this->assertSame( array( 'MyBot' ), $this->one->tokens );
		$this->assertNull( self::record( 'one' ) );
	}

	public function test_problem_is_reported_and_nothing_written() {
		$this->skip_on_multisite();
		$this->one->problem = 'Expert mode ignores user agents';
		self::flip( true );
		$this->assertSame( 0, $this->one->writes );
		$status = Integration::status()['adapters'][0];
		$this->assertFalse( $status['supported'] );
		$this->assertSame( 'Expert mode ignores user agents', $status['error'] );
		self::flip( false );
		$this->assertSame( array( 'MyBot' ), $this->one->tokens );
	}

	/** The plugin was switched to an unsupported mode after we configured it. */
	public function test_problem_does_not_stop_the_undo() {
		$this->skip_on_multisite();
		self::flip( true );
		$this->one->problem = 'Expert mode ignores user agents';
		Integration::reconcile();
		self::flip( false );
		$this->assertSame( array( 'MyBot' ), $this->one->tokens );
	}

	public function test_inactive_adapter_pending_revert() {
		$this->skip_on_multisite();
		self::flip( true );
		$this->one->active = false;
		self::flip( false );
		$this->assertTrue( self::record( 'one' )['pending_revert'] );
		$this->assertContains( 'GPTBot', $this->one->tokens );
		wp_clear_scheduled_hook( SelfTest::ONCE_HOOK );
		$this->one->active = true;
		do_action( 'activated_plugin', 'one/one.php', false );
		do_action( SelfTest::ONCE_HOOK );
		$this->assertSame( array( 'MyBot' ), $this->one->tokens );
		$this->assertNull( self::record( 'one' ) );
	}

	public function test_cache_plugin_activated_applies() {
		$this->skip_on_multisite();
		$this->one->active = false;
		self::flip( true );
		$this->assertNull( self::record( 'one' ) );
		wp_clear_scheduled_hook( SelfTest::ONCE_HOOK );
		$this->one->active = true;
		do_action( 'activated_plugin', 'one/one.php', false );
		$this->assertNotFalse( wp_next_scheduled( SelfTest::ONCE_HOOK ) );
		do_action( SelfTest::ONCE_HOOK );
		$this->assertContains( 'GPTBot', $this->one->tokens );
	}

	/** Reinstalled or "restore defaults": nothing of ours is left, which is not the user removing single entries. */
	public function test_reset_cache_plugin_is_configured_again() {
		$this->skip_on_multisite();
		self::flip( true );
		$this->one->tokens = array( 'MyBot' );
		Integration::reconcile();
		$this->assertSame( array_merge( array( 'MyBot' ), self::tokens() ), $this->one->tokens );
	}

	public function test_tokens_the_plugin_cannot_hold_are_left_out() {
		$this->skip_on_multisite();
		$this->one->refuses = array( 'GPTBot' );
		self::flip( true );
		$this->assertNotContains( 'GPTBot', $this->one->tokens );
		$this->assertContains( 'ClaudeBot', $this->one->tokens );
		$this->assertContains( 'GPTBot', $this->two->tokens );
	}

	public function test_plugin_changes_schedule_selftest() {
		$changes = array(
			array( 'activated_plugin', 'one/one.php', false ),
			array( 'deactivated_plugin', 'two/two.php', false ),
			array( 'update_option_wp_rocket_settings', array(), array() ),
			array( 'w3tc_config_save', null ),
		);
		foreach ( $changes as $change ) {
			wp_clear_scheduled_hook( SelfTest::ONCE_HOOK );
			do_action( ...$change );
			$this->assertNotFalse( wp_next_scheduled( SelfTest::ONCE_HOOK ), $change[0] );
		}
		wp_clear_scheduled_hook( SelfTest::ONCE_HOOK );
		do_action( 'activated_plugin', 'hello.php', false );
		// Called directly: the action also runs WordPress's own updaters, which are not loaded here.
		$this->assertNotFalse( has_action( 'upgrader_process_complete', array( Integration::class, 'on_upgrade' ) ) );
		Integration::on_upgrade( null, array( 'type' => 'theme' ) );
		Integration::on_upgrade( null, null );
		$this->assertFalse( wp_next_scheduled( SelfTest::ONCE_HOOK ) );
		Integration::on_upgrade(
			null,
			array(
				'type'    => 'plugin',
				'plugins' => array( 'x/x.php', 'one/one.php' ),
			)
		);
		$this->assertNotFalse( wp_next_scheduled( SelfTest::ONCE_HOOK ) );
	}

	public function test_deactivate_reverts_keeps_switch_and_activate_reapplies() {
		$this->skip_on_multisite();
		self::flip( true );
		Deactivator::deactivate();
		$this->assertSame( array( 'MyBot' ), $this->one->tokens );
		$this->assertTrue( Options::flag( Options::settings(), 'cache_autoconfig' ) );
		$this->assertFalse( wp_next_scheduled( SelfTest::ONCE_HOOK ) );
		Activator::activate( false );
		$this->assertContains( 'GPTBot', $this->one->tokens );
	}

	public function test_uninstall_task_reverts() {
		$this->skip_on_multisite();
		self::flip( true );
		Uninstaller::run();
		$this->assertSame( array( 'MyBot' ), $this->one->tokens );
		$this->assertFalse( get_option( Options::CACHE_INTEGRATION ) );
	}

	public function test_multisite_noop() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Runs in the multisite pass of test:php:wp.' );
		}
		self::flip( true );
		$this->assertSame( 0, $this->one->writes );
		$this->assertTrue( Integration::status()['multisite_unsupported'] );
	}

	public function test_status_shape() {
		$this->skip_on_multisite();
		self::flip( true );
		$this->two->active = false;
		$status            = Integration::status();
		$this->assertSame( array( 'enabled', 'adapters', 'hosts', 'search_engines_cached', 'multisite_unsupported', 'selftest' ), array_keys( $status ) );
		$this->assertTrue( $status['enabled'] );
		$this->assertTrue( $status['search_engines_cached'] );
		$this->assertFalse( $status['multisite_unsupported'] );
		$this->assertSame( 'unknown', $status['selftest']['result'] );
		$applied = self::record( 'one' )['applied'];
		$this->assertSame(
			array(
				'id'             => 'one',
				'name'           => 'Fake one',
				'active'         => true,
				'supported'      => true,
				'added_count'    => count( self::tokens() ),
				'applied'        => $applied,
				'error'          => null,
				'pending_revert' => false,
				'pending_rules'  => false,
			),
			$status['adapters'][0]
		);
		$this->assertFalse( $status['adapters'][1]['active'] );
	}

	public function test_cli_change_records_pending_server_rules() {
		$this->skip_on_multisite();
		$rocket                = new FakeAdapter( 'wp-rocket' );
		Integration::$adapters = array( $this->one, $rocket );
		Integration::$cli      = true;
		self::flip( true );
		$pending = array_column( Integration::status()['adapters'], 'pending_rules', 'id' );
		$this->assertSame(
			array(
				'one'       => false,
				'wp-rocket' => true,
			),
			$pending
		);
		$writes           = $rocket->writes;
		Integration::$cli = false;
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		Plugin::admin_init();
		$this->assertSame( $writes + 1, $rocket->writes, 'the next admin page rewrites the server rules' );
		$this->assertFalse( Integration::status()['adapters'][1]['pending_rules'] );
		$writes = $rocket->writes;
		Plugin::admin_init();
		$this->assertSame( $writes, $rocket->writes, 'once' );
	}

	public function test_anonymous_admin_requests_change_nothing() {
		$this->skip_on_multisite();
		$rocket                = new FakeAdapter( 'wp-rocket' );
		Integration::$adapters = array( $rocket );
		Integration::$cli      = true;
		self::flip( true );
		Integration::$cli = false;
		delete_option( Options::SPOOF_GATE );
		$writes = $rocket->writes;
		foreach ( array( 0, self::factory()->user->create( array( 'role' => 'editor' ) ) ) as $user ) {
			wp_set_current_user( $user ); // admin-ajax.php and admin-post.php fire admin_init for anyone.
			Plugin::admin_init();
			$this->assertSame( $writes, $rocket->writes, "user {$user}" );
			$this->assertTrue( Integration::status()['adapters'][0]['pending_rules'] );
			$this->assertFalse( get_option( Options::SPOOF_GATE ) );
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		Plugin::admin_init();
		$this->assertSame( $writes + 1, $rocket->writes );
		$this->assertNotFalse( get_option( Options::SPOOF_GATE ) );
	}

	public function test_cli_undo_records_pending_server_rules() {
		$this->skip_on_multisite();
		$rocket                = new FakeAdapter( 'wp-rocket' );
		Integration::$adapters = array( $rocket );
		self::flip( true );
		Integration::$cli = true;
		self::flip( false );
		Integration::$cli = false;
		$this->assertTrue( Integration::status()['adapters'][0]['pending_rules'] );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		Plugin::admin_init();
		$this->assertFalse( Integration::status()['adapters'][0]['pending_rules'] );
	}

	public function test_garbage_record_tolerated() {
		update_option( Options::CACHE_INTEGRATION, 'garbage' );
		$this->assertSame( 0, Integration::status()['adapters'][0]['added_count'] );
		update_option( Options::CACHE_INTEGRATION, array( 'adapters' => array( 'one' => array( 'added' => 'x' ) ) ) );
		Integration::reconcile();
		$this->assertSame( array( 'MyBot' ), $this->one->tokens );
	}

	public function test_human_request_no_queries() {
		self::flip( true );
		global $wpdb;
		Request::reset();
		Logger::reset();
		Enforcer::reset();
		get_option( Options::MATCHER );
		$before = $wpdb->num_queries;
		Plugin::detect(
			array(
				'HTTP_USER_AGENT' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/131.0.0.0 Safari/537.36',
				'REMOTE_ADDR'     => '9.9.9.9',
			),
			'fpm-fcgi'
		);
		Integration::register();
		$this->assertSame( 0, $wpdb->num_queries - $before );
	}
}
