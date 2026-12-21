<?php
/**
 * 403 enforcement at plugin load.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

use Crawlward\Detection\Classifier;
use Crawlward\Logging\Logger;
use Crawlward\Options;
use Crawlward\Plugin;
use Crawlward\Policy\Enforcer;
use Crawlward\Policy\Policy;
use Crawlward\Registry\Store;
use Crawlward\Request;
use WP_UnitTestCase;

class EnforcerTest extends WP_UnitTestCase {

	use Tables;

	const CHROME     = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';
	const GPTBOT     = 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; GPTBot/1.2; +https://openai.com/gptbot)';
	const GOOGLEBOT  = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)';
	const PERPLEXITY = 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; PerplexityBot/1.0; +https://perplexity.ai/perplexitybot)';
	const SPOOF_IP   = '9.9.9.9';

	/** @var array|null Last response the recorder captured. */
	private $response = null;

	/** @var bool Whether the terminator ran. */
	private $terminated = false;

	public function set_up() {
		parent::set_up();
		$this->tables_set_up();
		self::install_site( 'balanced', true );
		Request::reset();
		Logger::reset();
		Enforcer::reset();
		remove_all_actions( 'shutdown' );
		$this->response   = null;
		$this->terminated = false;
		$this->record( true );
	}

	public function tear_down() {
		remove_all_actions( 'shutdown' );
		Request::reset();
		Logger::reset();
		Enforcer::reset();
		$this->tables_tear_down();
		parent::tear_down();
	}

	/** Defaults as on activation, the bundled registry, a preset and the enforce switch, for the current site. */
	private static function install_site( $preset, $enforce ) {
		foreach ( Options::defaults() as $name => $default ) {
			add_option( $name, $default['value'], '', $default['autoload'] ? 'yes' : 'no' );
		}
		Store::install( Store::bundled( CRAWLWARD_DIR . 'data/registry.snapshot.json' ) );
		update_option( Options::POLICY, Policy::preset( $preset ) );
		self::set_enforce( $enforce );
	}

	private static function set_enforce( $on ) {
		update_option( Options::SETTINGS, array_merge( Options::settings(), array( 'enforce' => $on ) ) );
	}

	private function record( $sent ) {
		Enforcer::$responder  = function ( $status, $headers, $body ) use ( $sent ) {
			$this->response = array(
				'status'  => $status,
				'headers' => $headers,
				'body'    => $body,
			);
			return $sent;
		};
		Enforcer::$terminator = function () {
			$this->terminated = true;
		};
	}

	/** An IPv4 address inside the bot's own published ranges. */
	private static function real_ip( $bot_id ) {
		foreach ( get_option( Options::RANGES_PREFIX . $bot_id ) as $cidr ) {
			list( $addr ) = explode( '/', $cidr );
			if ( false === strpos( $addr, ':' ) ) {
				$packed    = inet_pton( $addr );
				$packed[3] = chr( ord( $packed[3] ) | 1 );
				return inet_ntop( $packed );
			}
		}
		return null;
	}

	private static function server( $ua, $ip, $uri = '/hello' ) {
		return array(
			'HTTP_USER_AGENT' => $ua,
			'REMOTE_ADDR'     => $ip,
			'REQUEST_URI'     => $uri,
			'REQUEST_TIME'    => time(),
		);
	}

	private function visit( $ua, $ip, $uri = '/hello' ) {
		$this->response   = null;
		$this->terminated = false;
		Request::reset();
		Logger::reset();
		Enforcer::reset();
		$this->record( true );
		Plugin::detect( self::server( $ua, $ip, $uri ), 'fpm-fcgi' );
	}

	private function assert_blocked( $message = '' ) {
		$this->assertNotNull( $this->response, 'expected a 403 ' . $message );
		$this->assertSame( 403, $this->response['status'] );
		$this->assertTrue( $this->terminated );
		$this->assertSame( Request::BLOCKED, Request::action() );
	}

	private function assert_passed( $message = '' ) {
		$this->assertNull( $this->response, 'expected no 403 ' . $message );
		$this->assertFalse( $this->terminated );
		$this->assertSame( Request::ALLOWED, Request::action() );
	}

	public function test_enforce_off_nothing_blocked() {
		self::set_enforce( false );
		$this->visit( self::GPTBOT, self::real_ip( 'gptbot' ) );
		$this->assert_passed();
	}

	public function test_training_bot_blocked() {
		$this->visit( self::GPTBOT, self::real_ip( 'gptbot' ) );
		$this->assert_blocked();
		$headers = $this->response['headers'];
		$this->assertSame( 'text/plain; charset=utf-8', $headers['Content-Type'] );
		$this->assertSame( 'blocked', $headers['X-Crawlward'] );
		$this->assertSame( 'noindex', $headers['X-Robots-Tag'] );
		$this->assertStringContainsString( 'no-store', $headers['Cache-Control'] );
		$this->assertStringContainsString( 'private', $headers['Cache-Control'] );
		$this->assertStringStartsWith( "403 Forbidden\n\nBlocked by Crawlward on ", $this->response['body'] );
		$this->assertStringContainsString( 'AI training crawlers', $this->response['body'] );
		$this->assertStringContainsString( 'Questions: ' . home_url( '/' ), $this->response['body'] );
		do_action( 'shutdown' );
		$this->assertSame( '1', $this->events()[0]['action'] );
	}

	public function test_allowed_bot_passes() {
		$this->visit( self::PERPLEXITY, self::real_ip( 'perplexitybot' ) );
		$this->assert_passed();
	}

	public function test_strict_keeps_verified_googlebot() {
		update_option( Options::POLICY, Policy::preset( 'strict' ) );
		$this->visit( self::GOOGLEBOT, self::real_ip( 'googlebot' ) );
		$this->assert_passed( 'for verified Googlebot' );
		$this->visit( self::PERPLEXITY, self::real_ip( 'perplexitybot' ) );
		$this->assert_blocked( 'for PerplexityBot' );
	}

	public function test_open_allows_everything() {
		update_option( Options::POLICY, Policy::preset( 'open' ) );
		$this->visit( self::GPTBOT, self::real_ip( 'gptbot' ) );
		$this->assert_passed();
	}

	public function test_spoofed_googlebot_gate() {
		$this->visit( self::GOOGLEBOT, self::SPOOF_IP );
		$this->assert_passed( 'with the gate closed' );
		update_option( Options::SPOOF_GATE, array( 'google' => time() - 60 ), true );
		$this->visit( self::GOOGLEBOT, self::SPOOF_IP );
		$this->assert_blocked( 'with the gate open' );
		$this->assertStringContainsString( 'your IP address does not match', $this->response['body'] );
		update_option( Options::SPOOF_GATE, array( 'google' => time() - 8 * DAY_IN_SECONDS ), true );
		$this->visit( self::GOOGLEBOT, self::SPOOF_IP );
		$this->assert_passed( 'with an expired gate' );
	}

	public function test_robots_txt_variants_exempt() {
		foreach ( array( '/robots.txt', '/robots.txt?x=1', '/?robots=1', '/index.php?robots=1' ) as $uri ) {
			$this->visit( self::GPTBOT, self::real_ip( 'gptbot' ), $uri );
			$this->assert_passed( $uri );
		}
		foreach ( array( '/robots.txt/', '/robots%2Etxt', '/robots%2etxt?x=1' ) as $uri ) {
			$this->visit( self::GPTBOT, self::real_ip( 'gptbot' ), $uri );
			$this->assert_passed( $uri );
		}
		foreach ( array( '/robots.txt.bak', '/a/robots.txt', '/?robots=0', '/robots.txt//x', '/robots%252Etxt' ) as $uri ) {
			$this->visit( self::GPTBOT, self::real_ip( 'gptbot' ), $uri );
			$this->assert_blocked( $uri );
		}
	}

	public function test_robots_query_only_exempt_on_front_controller() {
		foreach ( array( '/wp-json/wp/v2/posts?robots=1', '/?rest_route=/wp/v2/posts&robots=1', '/wp-admin/admin-ajax.php?action=x&robots=1', '/xmlrpc.php?robots=1', '/hello/?robots=1' ) as $uri ) {
			$this->visit( self::GPTBOT, self::real_ip( 'gptbot' ), $uri );
			$this->assert_blocked( $uri );
		}
	}

	public function test_responder_failure_not_logged_blocked() {
		Request::reset();
		Logger::reset();
		Enforcer::reset();
		$this->record( false );
		Plugin::detect( self::server( self::GPTBOT, self::real_ip( 'gptbot' ) ), 'fpm-fcgi' );
		$this->assertNotNull( $this->response );
		$this->assertFalse( $this->terminated );
		$this->assertSame( Request::ALLOWED, Request::action() );
	}

	public function test_corrupt_policy_blocks_nothing() {
		update_option( Options::POLICY, 'garbage' );
		$this->visit( self::GPTBOT, self::real_ip( 'gptbot' ) );
		$this->assert_passed();
	}

	public function test_blocked_request_runs_no_queries() {
		global $wpdb;
		$server = self::server( self::GPTBOT, self::real_ip( 'gptbot' ) );
		wp_cache_flush();
		wp_load_alloptions(); // WordPress's single startup query.
		Request::set( Classifier::classify( $server ) ); // Registry index and ranges reads belong to T04's budget.
		$before = $wpdb->num_queries;
		Enforcer::enforce( $server );
		$this->assertSame( 0, $wpdb->num_queries - $before );
		$this->assert_blocked();
	}

	public function test_verified_bot_does_not_read_a_missing_spoof_gate() {
		global $wpdb;
		delete_option( Options::SPOOF_GATE );
		$server = self::server( self::GPTBOT, self::real_ip( 'gptbot' ) );
		wp_cache_flush();
		wp_load_alloptions();
		Request::set( Classifier::classify( $server ) );
		$before = $wpdb->num_queries;
		Enforcer::enforce( $server );
		$this->assertSame( 0, $wpdb->num_queries - $before );
	}

	public function test_human_request_still_zero_queries() {
		global $wpdb;
		get_option( Options::MATCHER );
		$before = $wpdb->num_queries;
		Plugin::detect( self::server( self::CHROME, self::SPOOF_IP ), 'fpm-fcgi' );
		$this->assertSame( 0, $wpdb->num_queries - $before );
		$this->assert_passed();
	}

	public function test_override_body_uses_bot_name() {
		$policy                        = Policy::preset( 'open' );
		$policy['overrides']['gptbot'] = 'block';
		update_option( Options::POLICY, $policy );
		$this->visit( self::GPTBOT, self::real_ip( 'gptbot' ) );
		$this->assert_blocked();
		$this->assertStringContainsString( 'this site does not allow GPTBot.', $this->response['body'] );
	}

	public function test_enforce_cli_string_honoured() {
		self::set_enforce( 'true' );
		$this->visit( self::GPTBOT, self::real_ip( 'gptbot' ) );
		$this->assert_blocked();
	}

	public function test_multisite_per_site_policy() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Runs in the multisite pass of test:php:wp.' );
		}
		$site = self::factory()->blog->create();
		switch_to_blog( $site );
		try {
			self::install_site( 'open', true );
			$this->visit( self::GPTBOT, self::real_ip( 'gptbot' ) );
			$this->assert_passed( 'on the Open site' );
		} finally {
			restore_current_blog();
		}
		$this->visit( self::GPTBOT, self::real_ip( 'gptbot' ) );
		$this->assert_blocked( 'on the Balanced site' );
	}
}
