<?php
/**
 * Running the coverage self-test.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

use Crawlward\Cache\SelfTest;
use Crawlward\Options;
use Crawlward\Registry\Index;
use Crawlward\Registry\Store;
use WP_Error;
use WP_UnitTestCase;

class SelfTestRunTest extends WP_UnitTestCase {

	/** @var array[] Requests made (url, args). */
	private $requests = array();

	public function set_up() {
		parent::set_up();
		Store::install( Store::bundled( CRAWLWARD_DIR . 'data/registry.snapshot.json' ) ); // Our own visit is recognised from it.
	}

	public function tear_down() {
		wp_clear_scheduled_hook( SelfTest::ONCE_HOOK );
		parent::tear_down();
	}

	/** Answers loopbacks with $answer( $n, $live ), where $live is what a site without any cache would send. */
	private function site( callable $answer ) {
		$this->requests = array();
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) use ( $answer ) {
				$probe            = isset( $args['headers'][ SelfTest::PROBE_HEADER ] ) ? $args['headers'][ SelfTest::PROBE_HEADER ] : '';
				$echo             = SelfTest::echo_value( array( 'HTTP_X_CRAWLWARD_PROBE' => $probe ) );
				$this->requests[] = array( $url, $args );
				return $answer( count( $this->requests ), self::http( 200, null === $echo ? array() : array( 'x-crawlward' => $echo ) ) );
			},
			10,
			3
		);
	}

	private static function http( $code, array $headers = array() ) {
		return array(
			'headers'  => $headers,
			'body'     => '',
			'response' => array(
				'code'    => $code,
				'message' => '',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	private static function live() {
		return function ( $n, $live ) {
			return $live;
		};
	}

	private static function verdicts( array $page ) {
		return array_column( $page['results'], 'result' );
	}

	public function test_unknown_before_first_run() {
		$this->assertSame( 'unknown', SelfTest::result()['result'] );
		update_option( SelfTest::OPTION, 'garbage' );
		$this->assertSame( 'unknown', SelfTest::result()['result'] );
	}

	public function test_ok() {
		$post = self::factory()->post->create();
		$this->site( self::live() );
		$run = SelfTest::run( 1700000000 );
		$this->assertSame( 'ok', $run['result'] );
		$this->assertSame( 1700000000, $run['time'] );
		$this->assertSame( array( home_url( '/' ), get_permalink( $post ) ), array_column( $run['pages'], 'url' ) );
		$this->assertSame( array( 'ok', 'ok' ), self::verdicts( $run['pages'][0] ) );
		$this->assertSame( array( 'ok', 'ok' ), self::verdicts( $run['pages'][1] ) );
		$this->assertSame( array( home_url( '/' ), home_url( '/' ), get_permalink( $post ), get_permalink( $post ) ), array_column( $this->requests, 0 ) );
		$this->assertSame( 'Crawlward-SelfTest/' . CRAWLWARD_VERSION, $this->requests[0][1]['user-agent'] );
		$this->assertSame( $run, SelfTest::result() );
		global $wpdb;
		$this->assertContains( $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", SelfTest::OPTION ) ), array( 'no', 'off' ) );
	}

	public function test_cached_on_second_request() {
		$first = null;
		$this->site(
			function ( $n, $live ) use ( &$first ) {
				$first = 1 === $n ? $live : $first;
				return $first; // A cache that stored the first answer, headers included.
			}
		);
		$run = SelfTest::run();
		$this->assertSame( 'cached', $run['result'] );
		$this->assertSame( array( 'ok', 'cached' ), self::verdicts( $run['pages'][0] ) );
	}

	public function test_no_posts_home_only() {
		$this->site( self::live() );
		$this->assertCount( 1, SelfTest::run()['pages'] );
		$this->assertCount( 2, $this->requests );
	}

	public function test_newest_public_post_used() {
		self::factory()->post->create( array( 'post_date' => '2020-01-01 00:00:00' ) );
		$newest = self::factory()->post->create( array( 'post_date' => '2021-01-01 00:00:00' ) );
		self::factory()->post->create(
			array(
				'post_date'     => '2022-01-01 00:00:00',
				'post_password' => 'x',
			)
		);
		self::factory()->post->create( array( 'post_status' => 'draft' ) );
		$this->site( self::live() );
		$this->assertSame( get_permalink( $newest ), SelfTest::run()['pages'][1]['url'] );
	}

	public function test_post_on_another_host_is_not_requested() {
		self::factory()->post->create();
		$this->site( self::live() );
		foreach ( array( 'https://example.org/x', 'http://169.254.169.254/latest/', '//example.org/x', 'ftp://' . wp_parse_url( home_url(), PHP_URL_HOST ) . '/x' ) as $outside ) {
			$link = function () use ( $outside ) {
				return $outside;
			};
			add_filter( 'post_link', $link );
			$this->requests = array();
			$this->assertCount( 1, SelfTest::run()['pages'], $outside );
			$this->assertSame( array( home_url( '/' ), home_url( '/' ) ), array_column( $this->requests, 0 ), $outside );
			remove_filter( 'post_link', $link );
		}
	}

	public function test_post_on_the_site_with_another_port_is_not_requested() {
		self::factory()->post->create();
		$link = function ( $url ) {
			$parts = wp_parse_url( $url );
			return $parts['scheme'] . '://' . $parts['host'] . ':8443' . ( isset( $parts['path'] ) ? $parts['path'] : '/' );
		};
		add_filter( 'post_link', $link );
		$this->site( self::live() );
		$this->assertCount( 1, SelfTest::run()['pages'] );
	}

	public function test_error_and_redirect() {
		$this->site(
			function ( $n ) {
				return 1 === $n ? new WP_Error( 'http_request_failed', 'refused' ) : self::http( 301 );
			}
		);
		$run = SelfTest::run();
		$this->assertSame( 'error', $run['result'] );
		$this->assertSame(
			array(
				array(
					'result' => 'error',
					'reason' => 'unreachable',
					'http'   => 0,
				),
				array(
					'result' => 'error',
					'reason' => 'redirect',
					'http'   => 301,
				),
			),
			$run['pages'][0]['results']
		);
	}

	public function test_fresh_nonce_per_request_and_removed_after() {
		self::factory()->post->create();
		$this->site( self::live() );
		SelfTest::run();
		$nonces = array();
		foreach ( $this->requests as $request ) {
			$nonces[] = $request[1]['headers'][ SelfTest::PROBE_HEADER ];
		}
		$this->assertCount( 4, array_unique( $nonces ) );
		$this->assertFalse( get_option( SelfTest::NONCE ) );
		$this->assertFalse( get_transient( SelfTest::LOCK ) );
	}

	public function test_lock() {
		set_transient( SelfTest::LOCK, 1, 120 );
		$this->site( self::live() );
		$stored = array(
			'result' => 'cached',
			'time'   => 1700000000,
			'pages'  => array(),
			'hosts'  => array(),
		);
		update_option( SelfTest::OPTION, $stored );
		$this->assertSame( 'busy', SelfTest::run()['result'], 'an older result is not the answer to this test' );
		$this->assertSame( array(), $this->requests );
		$this->assertSame( 'cached', SelfTest::result()['result'] );
	}

	public function test_selftest_names_missing_registry() {
		$this->site( self::live() );
		update_option(
			SelfTest::OPTION,
			array(
				'result' => 'ok',
				'time'   => 1700000000,
				'pages'  => array(),
				'hosts'  => array(),
			)
		);
		delete_option( Options::REGISTRY_INDEX );
		$this->assertSame( array(), Index::read()['bots'] );
		$this->assertSame( 'registry_missing', SelfTest::run()['result'], 'not "cached": we cannot recognise our own visit' );
		$this->assertSame( array(), $this->requests );
		$this->assertSame( 'ok', SelfTest::result()['result'] );
	}

	public function test_lock_released_when_a_run_throws() {
		$this->site(
			function () {
				throw new \RuntimeException( 'boom' );
			}
		);
		SelfTest::hook();
		$this->assertFalse( get_transient( SelfTest::LOCK ) );
		$this->assertFalse( get_option( SelfTest::NONCE ) );
	}

	public function test_cache_headers_kept_and_host_detected() {
		$this->site(
			function ( $n, $live ) {
				$live['headers'] += array(
					'cf-cache-status' => 'HIT',
					'age'             => '12',
					'x-cache'         => str_repeat( 'h', 300 ),
					'set-cookie'      => 'secret',
				);
				return $live;
			}
		);
		$run = SelfTest::run();
		$this->assertSame(
			array(
				'age'             => '12',
				'cf-cache-status' => 'HIT',
				'x-cache'         => str_repeat( 'h', 100 ),
			),
			$run['pages'][0]['cache_headers']
		);
		$this->assertSame( array( 'cloudflare' ), $run['hosts'] );
	}

	public function test_schedule_soon_not_duplicated() {
		SelfTest::schedule_soon();
		$first = wp_next_scheduled( SelfTest::ONCE_HOOK );
		$this->assertGreaterThanOrEqual( time() + 25, $first );
		SelfTest::schedule_soon();
		$this->assertSame( $first, wp_next_scheduled( SelfTest::ONCE_HOOK ) );
		$n = 0;
		foreach ( _get_cron_array() as $events ) {
			$n += isset( $events[ SelfTest::ONCE_HOOK ] ) ? count( $events[ SelfTest::ONCE_HOOK ] ) : 0;
		}
		$this->assertSame( 1, $n );
	}

	public function test_both_cron_hooks_run_it() {
		// The weekly hook also runs the referral check, which asks the site too; this test counts the self-test alone.
		update_option( Options::SETTINGS, array_merge( Options::settings(), array( 'referral_tracking' => false ) ) );
		$this->site( self::live() );
		do_action( SelfTest::HOOK );
		$this->assertCount( 2, $this->requests );
		do_action( SelfTest::ONCE_HOOK );
		$this->assertCount( 4, $this->requests );
	}
}
