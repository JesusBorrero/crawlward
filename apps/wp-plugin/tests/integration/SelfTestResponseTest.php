<?php
/**
 * How the site answers its own self-test requests.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

use Crawlward\Cache\SelfTest;
use Crawlward\Logging\Logger;
use Crawlward\Options;
use Crawlward\Plugin;
use Crawlward\Policy\Enforcer;
use Crawlward\Policy\Policy;
use Crawlward\Registry\Store;
use Crawlward\Request;
use WP_UnitTestCase;

class SelfTestResponseTest extends WP_UnitTestCase {

	use Tables;

	const NONCE    = '0123456789abcdef0123456789abcdef';
	const SELFTEST = 'Crawlward-SelfTest/0.1.0';
	const GPTBOT   = 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; GPTBot/1.2; +https://openai.com/gptbot)';

	/** @var string[] Headers the plugin sent. */
	private $sent = array();

	public function set_up() {
		parent::set_up();
		$this->tables_set_up();
		foreach ( Options::defaults() as $name => $default ) {
			add_option( $name, $default['value'], '', $default['autoload'] ? 'yes' : 'no' );
		}
		Store::install( Store::bundled( CRAWLWARD_DIR . 'data/registry.snapshot.json' ) );
		update_option( Options::POLICY, Policy::preset( 'strict' ) );
		update_option( Options::SETTINGS, array_merge( Options::settings(), array( 'enforce' => true ) ) );
		$this->store_nonce( self::NONCE, time() + 60 );
		Request::reset();
		Logger::reset();
		Enforcer::reset();
		remove_all_actions( 'shutdown' );
	}

	public function tear_down() {
		remove_all_actions( 'shutdown' );
		Request::reset();
		Logger::reset();
		Enforcer::reset();
		SelfTest::$sender = null;
		$this->tables_tear_down();
		parent::tear_down();
	}

	private function store_nonce( $nonce, $expires ) {
		update_option(
			SelfTest::NONCE,
			array(
				'nonce'   => $nonce,
				'expires' => $expires,
			),
			false
		);
	}

	private function visit( $ua, $probe = null ) {
		$this->sent = array();
		Request::reset();
		Logger::reset();
		Enforcer::reset();
		Enforcer::$responder  = function () {
			$this->sent[] = 'blocked';
			return true;
		};
		Enforcer::$terminator = '__return_null';
		SelfTest::$sender     = function ( $value ) {
			$this->sent[] = $value;
		};
		$server               = array(
			'HTTP_USER_AGENT' => $ua,
			'REMOTE_ADDR'     => '9.9.9.9',
			'REQUEST_URI'     => '/',
			'REQUEST_TIME'    => time(),
		);
		if ( null !== $probe ) {
			$server['HTTP_X_CRAWLWARD_PROBE'] = $probe;
		}
		Plugin::detect( $server, 'fpm-fcgi' );
	}

	public function test_matching_probe_echoed() {
		$this->visit( self::SELFTEST, self::NONCE );
		$this->assertSame( array( 'selftest ' . self::NONCE ), $this->sent );
	}

	/** The design's Strict preset blocks ai_other; the self-test must still get its page. */
	public function test_unknown_probe_no_header() {
		foreach ( array( null, '', str_repeat( 'f', 32 ), str_repeat( 'Z', 32 ), self::NONCE . 'a', self::NONCE . "\n", array( self::NONCE ) ) as $probe ) {
			$this->visit( self::SELFTEST, $probe );
			$this->assertSame( array(), $this->sent );
			do_action( 'shutdown' );
		}
		$this->assertSame( array(), $this->events() );
	}

	public function test_expired_missing_or_garbage_nonce_no_header() {
		$this->store_nonce( self::NONCE, time() - 1 );
		$this->visit( self::SELFTEST, self::NONCE );
		$this->assertSame( array(), $this->sent );
		update_option( SelfTest::NONCE, 'garbage', false );
		$this->visit( self::SELFTEST, self::NONCE );
		$this->assertSame( array(), $this->sent );
		delete_option( SelfTest::NONCE );
		$this->visit( self::SELFTEST, self::NONCE );
		$this->assertSame( array(), $this->sent );
	}

	public function test_selftest_not_logged_other_bots_are() {
		$this->visit( self::SELFTEST, self::NONCE );
		Logger::on_shutdown( 200 );
		do_action( 'shutdown' );
		$this->assertSame( array(), $this->events() );
		$this->visit( self::GPTBOT );
		do_action( 'shutdown' );
		$this->assertCount( 1, $this->events() );
	}

	/** Another bot sending the header learns nothing and costs no extra query. */
	public function test_probe_ignored_for_other_bots() {
		update_option( Options::POLICY, Policy::preset( 'open' ) );
		global $wpdb;
		$this->visit( self::GPTBOT ); // Warms the registry options.
		$before = $wpdb->num_queries;
		$this->visit( self::GPTBOT, self::NONCE );
		$this->assertSame( 0, $wpdb->num_queries - $before );
		$this->assertSame( array(), $this->sent );
	}
}
