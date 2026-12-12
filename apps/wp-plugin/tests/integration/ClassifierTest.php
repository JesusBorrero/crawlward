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
use Crawlward\Net\ClientIp;
use Crawlward\Options;
use Crawlward\Plugin;
use Crawlward\Registry\Store;
use Crawlward\Request;
use WP_UnitTestCase;

class ClassifierTest extends WP_UnitTestCase {

	const CHROME       = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';
	const GOOGLEBOT    = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)';
	const GPTBOT       = 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; GPTBot/1.2; +https://openai.com/gptbot)';
	const CLOUDVERTEX  = 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; Google-CloudVertexBot; +https://cloud.google.com/enterprise-search)';
	const PUBLIC_OTHER = '9.9.9.9';

	public function set_up() {
		parent::set_up();
		Uninstaller::delete_options();
		Store::install( Store::bundled( CRAWLWARD_DIR . 'data/registry.snapshot.json' ) );
		Request::reset();
	}

	public function tear_down() {
		Request::reset();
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
