<?php
/**
 * Request classification against the installed bundled registry.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

use Crawlward\Detection\Classifier;
use Crawlward\Detection\Verifier;
use Crawlward\Lifecycle\Uninstaller;
use Crawlward\Logging\Logger;
use Crawlward\Net\ClientIp;
use Crawlward\Options;
use Crawlward\Plugin;
use Crawlward\Policy\Enforcer;
use Crawlward\Registry\Store;
use Crawlward\Request;
use WP_UnitTestCase;

class ClassifierTest extends WP_UnitTestCase {

	const CHROME       = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';
	const GOOGLEBOT    = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)';
	const GPTBOT       = 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; GPTBot/1.2; +https://openai.com/gptbot)';
	const CLAUDEBOT    = 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; ClaudeBot/1.0; +claudebot@anthropic.com)';
	const CLOUDVERTEX  = 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; Google-CloudVertexBot; +https://cloud.google.com/enterprise-search)';
	const PUBLIC_OTHER = '9.9.9.9';

	public function set_up() {
		parent::set_up();
		Uninstaller::delete_options();
		Store::install( Store::bundled( CRAWLWARD_DIR . 'data/registry.snapshot.json' ) );
		Request::reset();
		Logger::reset();
		Enforcer::reset();
	}

	public function tear_down() {
		Request::reset();
		Logger::reset();
		Enforcer::reset();
		Uninstaller::delete_options();
		parent::tear_down();
	}

	private static function server( $ua, $remote, array $extra = array() ) {
		return array_merge(
			array(
				'HTTP_USER_AGENT' => $ua,
				'REMOTE_ADDR'     => $remote,
			),
			$extra
		);
	}

	/** First usable host of the first range of the given family in a CIDR list. */
	private static function first_host( array $cidrs, $family ) {
		foreach ( $cidrs as $cidr ) {
			list( $addr, $bits ) = explode( '/', $cidr );
			$packed              = inet_pton( $addr );
			if ( ( 4 === $family ) !== ( 4 === strlen( $packed ) ) ) {
				continue;
			}
			if ( (int) $bits < strlen( $packed ) * 8 ) {
				$packed[ strlen( $packed ) - 1 ] = chr( ord( $packed[ strlen( $packed ) - 1 ] ) | 1 );
			}
			return inet_ntop( $packed );
		}
		self::fail( "no IPv{$family} range" );
	}

	private static function first_ip( $bot_id, $family ) {
		return self::first_host( get_option( Options::RANGES_PREFIX . $bot_id ), $family );
	}

	private static function cloudflare_edge() {
		return self::first_host( get_option( Options::REGISTRY_INDEX )['cloudflare'], 4 );
	}

	public function test_browser_ua_costs_no_queries() {
		global $wpdb;
		get_option( Options::MATCHER );
		$before = $wpdb->num_queries;
		$this->assertNull( Classifier::classify( self::server( self::CHROME, self::PUBLIC_OTHER ) ) );
		$this->assertSame( 0, $wpdb->num_queries - $before );
	}

	/** Runs $run and returns the PHP warnings/notices it raised. */
	private static function warnings( callable $run ) {
		$seen = array();
		set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
			function ( $errno, $errstr ) use ( &$seen ) {
				if ( error_reporting() & $errno ) { // phpcs:ignore WordPress.PHP.DevelopmentFunctions.prevent_path_disclosure_error_reporting,WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_error_reporting -- reads the level; silenced errors (@) are shown to no one.
					$seen[] = $errstr;
				}
				return true;
			}
		);
		try {
			$run();
		} finally {
			restore_error_handler();
		}
		return $seen;
	}

	public function test_broken_regex_is_silent() {
		$matcher          = get_option( Options::MATCHER );
		$matcher['regex'] = '/(unclosed/';
		update_option( Options::MATCHER, $matcher, true );
		$result = 'unset';
		$this->assertSame(
			array(),
			self::warnings(
				function () use ( &$result ) {
					$result = Classifier::classify( self::server( self::GPTBOT, self::PUBLIC_OTHER ) );
				}
			)
		);
		$this->assertNull( $result );
	}

	public function test_wrong_value_types_in_the_index_are_silent() {
		$index                                  = get_option( Options::REGISTRY_INDEX );
		$index['tokens']['gptbot']              = array( 'x' );
		$index['bots']['googlebot']['operator'] = array( 'x' );
		update_option( Options::REGISTRY_INDEX, $index, false );
		$results = array();
		$this->assertSame(
			array(),
			self::warnings(
				function () use ( &$results ) {
					$results[] = Classifier::classify( self::server( self::GPTBOT, self::PUBLIC_OTHER ) );
					$results[] = Classifier::classify( self::server( self::GOOGLEBOT, self::PUBLIC_OTHER ) );
				}
			)
		);
		$this->assertNull( $results[0] );
		$this->assertSame( 'unknown', $results[1]->operator_id );
	}

	public function test_missing_bot_list_costs_no_query_per_request() {
		global $wpdb;
		delete_option( Options::MATCHER );
		Store::install_bundled_if_newer( '/nonexistent/registry.json' );
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		wp_load_alloptions();
		$before = $wpdb->num_queries;
		$this->assertNull( Classifier::classify( self::server( self::CHROME, self::PUBLIC_OTHER ) ) );
		$this->assertSame( 0, $wpdb->num_queries - $before );
	}

	public function test_missing_or_empty_ua_is_null() {
		$this->assertNull( Classifier::classify( array( 'REMOTE_ADDR' => self::PUBLIC_OTHER ) ) );
		$this->assertNull( Classifier::classify( self::server( '', self::PUBLIC_OTHER ) ) );
		$this->assertNull( Classifier::classify( self::server( array( 'GPTBot' ), self::PUBLIC_OTHER ) ) );
	}

	public function test_googlebot_from_range_verified() {
		$ip = self::first_ip( 'googlebot', 4 );
		$c  = Classifier::classify( self::server( self::GOOGLEBOT, $ip ) );
		$this->assertSame( 'googlebot', $c->bot_id );
		$this->assertSame( 'google', $c->operator_id );
		$this->assertSame( 'seo_search', $c->category );
		$this->assertSame( Verifier::VERIFIED, $c->verification );
		$this->assertSame( $ip, $c->ip );
		$this->assertSame( ClientIp::SOURCE_REMOTE_ADDR, $c->ip_source );
		$this->assertFalse( $c->behind_proxy );
	}

	public function test_googlebot_ipv6_verified() {
		$c = Classifier::classify( self::server( self::GOOGLEBOT, self::first_ip( 'googlebot', 6 ) ) );
		$this->assertSame( Verifier::VERIFIED, $c->verification );
	}

	public function test_spoofed_googlebot() {
		$c = Classifier::classify( self::server( self::GOOGLEBOT, self::PUBLIC_OTHER ) );
		$this->assertSame( 'googlebot', $c->bot_id );
		$this->assertSame( Verifier::SPOOFED, $c->verification );
	}

	public function test_claudebot_from_range_verified() {
		$c = Classifier::classify( self::server( self::CLAUDEBOT, self::first_ip( 'claudebot', 4 ) ) );
		$this->assertSame( 'claudebot', $c->bot_id );
		$this->assertSame( Verifier::VERIFIED, $c->verification );
	}

	public function test_spoofed_claudebot() {
		$this->assertSame( Verifier::SPOOFED, Classifier::classify( self::server( self::CLAUDEBOT, self::PUBLIC_OTHER ) )->verification );
	}

	public function test_googlebot_behind_unconfigured_proxy_is_unverifiable() {
		$c = Classifier::classify( self::server( self::GOOGLEBOT, '10.0.0.5' ) );
		$this->assertSame( Verifier::UNVERIFIABLE, $c->verification );
		$this->assertTrue( $c->behind_proxy );
	}

	public function test_cloudflare_edge_without_header_is_unverifiable() {
		$c = Classifier::classify( self::server( self::GOOGLEBOT, self::cloudflare_edge() ) );
		$this->assertSame( Verifier::UNVERIFIABLE, $c->verification );
		$this->assertTrue( $c->behind_proxy );
	}

	public function test_gptbot_via_cloudflare_verified() {
		$ip = self::first_ip( 'gptbot', 4 );
		$c  = Classifier::classify( self::server( self::GPTBOT, self::cloudflare_edge(), array( 'HTTP_CF_CONNECTING_IP' => $ip ) ) );
		$this->assertSame( 'gptbot', $c->bot_id );
		$this->assertSame( Verifier::VERIFIED, $c->verification );
		$this->assertSame( ClientIp::SOURCE_CLOUDFLARE, $c->ip_source );
		$this->assertSame( $ip, $c->ip );
	}

	public function test_trusted_header_from_settings() {
		update_option( Options::SETTINGS, array( 'trusted_header' => 'X-Forwarded-For' ) );
		$c = Classifier::classify( self::server( self::GOOGLEBOT, '10.0.0.2', array( 'HTTP_X_FORWARDED_FOR' => self::first_ip( 'googlebot', 4 ) ) ) );
		$this->assertSame( Verifier::VERIFIED, $c->verification );
		$this->assertSame( ClientIp::SOURCE_HEADER, $c->ip_source );
	}

	public function test_bot_without_own_ranges_is_unverifiable() {
		$c = Classifier::classify( self::server( self::CLOUDVERTEX, self::first_ip( 'googlebot', 4 ) ) );
		$this->assertSame( 'google-cloudvertexbot', $c->bot_id );
		$this->assertSame( Verifier::UNVERIFIABLE, $c->verification );
	}

	public function test_missing_ranges_option_is_unverifiable() {
		delete_option( Options::RANGES_PREFIX . 'googlebot' );
		$c = Classifier::classify( self::server( self::GOOGLEBOT, self::PUBLIC_OTHER ) );
		$this->assertSame( Verifier::UNVERIFIABLE, $c->verification );
	}

	public function test_missing_matcher_is_null() {
		delete_option( Options::MATCHER );
		$this->assertNull( Classifier::classify( self::server( self::GOOGLEBOT, self::PUBLIC_OTHER ) ) );
		$this->assertFalse( get_option( Options::MATCHER ) );
	}

	public function test_garbage_options_yield_null_without_warning() {
		$matcher = get_option( Options::MATCHER );
		update_option( Options::MATCHER, 'garbage' );
		$this->assertNull( Classifier::classify( self::server( self::GOOGLEBOT, self::PUBLIC_OTHER ) ) );
		update_option( Options::MATCHER, array( 'regex' => 42 ) );
		$this->assertNull( Classifier::classify( self::server( self::GOOGLEBOT, self::PUBLIC_OTHER ) ) );
		update_option( Options::MATCHER, $matcher );
		update_option( Options::REGISTRY_INDEX, 'garbage' );
		$this->assertNull( Classifier::classify( self::server( self::GOOGLEBOT, self::PUBLIC_OTHER ) ) );
		update_option( Options::REGISTRY_INDEX, array() );
		$this->assertNull( Classifier::classify( self::server( self::GOOGLEBOT, self::PUBLIC_OTHER ) ) );
		update_option(
			Options::REGISTRY_INDEX,
			array(
				'tokens' => array( 'googlebot' => 'googlebot' ),
				'bots'   => array(),
			)
		);
		$this->assertNull( Classifier::classify( self::server( self::GOOGLEBOT, self::PUBLIC_OTHER ) ) );
	}

	public function test_detect_skips_cli_and_stores_for_web() {
		$server = self::server( self::GOOGLEBOT, self::PUBLIC_OTHER );
		Plugin::detect( $server, 'cli' );
		$this->assertNull( Request::classification() );
		Plugin::detect( $server, 'fpm-fcgi' );
		$this->assertSame( 'googlebot', Request::classification()->bot_id );
	}

	public function test_detect_swallows_failures() {
		$throw = function () {
			throw new \RuntimeException( 'broken option' );
		};
		add_filter( 'pre_option_' . Options::MATCHER, $throw );
		try {
			Plugin::detect( self::server( self::GOOGLEBOT, self::PUBLIC_OTHER ), 'fpm-fcgi' );
		} finally {
			remove_filter( 'pre_option_' . Options::MATCHER, $throw );
		}
		$this->assertNull( Request::classification() );
	}
}
