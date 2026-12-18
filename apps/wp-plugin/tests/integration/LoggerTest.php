<?php
/**
 * One events row per classified request, written on shutdown.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

use Crawlward\Logging\Logger;
use Crawlward\Options;
use Crawlward\Plugin;
use Crawlward\Policy\Enforcer;
use Crawlward\Registry\Store;
use Crawlward\Request;
use WP_UnitTestCase;

class LoggerTest extends WP_UnitTestCase {

	use Tables;

	const CHROME = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';
	const GPTBOT = 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; GPTBot/1.2; +https://openai.com/gptbot)';
	const TIME   = 1765540800; // 2025-12-12 12:00:00 UTC.

	public function set_up() {
		parent::set_up();
		$this->tables_set_up();
		Store::install( Store::bundled( CRAWLWARD_DIR . 'data/registry.snapshot.json' ) );
		Request::reset();
		Logger::reset();
		Enforcer::reset();
		remove_all_actions( 'shutdown' );
	}

	public function tear_down() {
		remove_all_actions( 'shutdown' );
		remove_all_filters( 'wp_doing_cron' );
		Request::reset();
		Logger::reset();
		Enforcer::reset();
		$this->tables_tear_down();
		parent::tear_down();
	}

	private static function gptbot_ip() {
		list( $addr ) = explode( '/', get_option( Options::RANGES_PREFIX . 'gptbot' )[0] );
		$packed       = inet_pton( $addr );
		$packed[3]    = chr( ord( $packed[3] ) | 1 );
		return inet_ntop( $packed );
	}

	private function detect_gptbot( $uri = '/hello?utm=x' ) {
		Plugin::detect(
			array(
				'HTTP_USER_AGENT' => self::GPTBOT,
				'REMOTE_ADDR'     => self::gptbot_ip(),
				'REQUEST_URI'     => $uri,
				'REQUEST_TIME'    => self::TIME,
			),
			'fpm-fcgi'
		);
	}

	private function shutdown_with_server( $uri = '/hello?utm=x' ) {
		$saved                   = $_SERVER;
		$_SERVER['REQUEST_URI']  = $uri;
		$_SERVER['REQUEST_TIME'] = self::TIME;
		do_action( 'shutdown' );
		$_SERVER = $saved;
	}

	public function test_bot_request_writes_one_row() {
		$this->detect_gptbot();
		$this->shutdown_with_server();
		$rows = $this->events();
		$this->assertCount( 1, $rows );
		$row = $rows[0];
		$this->assertSame( 'gptbot', $row['bot_id'] );
		$this->assertSame( 'openai', $row['operator_id'] );
		$this->assertSame( '1', $row['verification'] );
		$this->assertSame( '0', $row['action'] );
		$this->assertSame( '/hello', $row['path'] );
		$this->assertSame( '2025-12-12 12:00:00', $row['ts'] );
		$this->assertSame( '0', $row['status'] ); // CLI has no response code; status_recorded covers a real one.
		$this->assertSame( '0', $row['behind_proxy'] );
		$ip = inet_pton( self::gptbot_ip() );
		$this->assertSame( substr( $ip, 0, 3 ) . "\0", $row['ip_trunc'] );
	}

	public function test_a_visit_without_an_address_stores_null() {
		Plugin::detect(
			array(
				'HTTP_USER_AGENT' => self::GPTBOT,
				'REMOTE_ADDR'     => 'not an address',
				'REQUEST_URI'     => '/hello',
				'REQUEST_TIME'    => self::TIME,
			),
			'fpm-fcgi'
		);
		$this->shutdown_with_server( '/hello' );
		$rows = $this->events();
		$this->assertCount( 1, $rows );
		$this->assertNull( $rows[0]['ip_trunc'] );
	}

	public function test_bot_request_costs_exactly_one_query() {
		global $wpdb;
		// wpdb caches column metadata per process; clear it so a SHOW FULL COLUMNS lookup would be counted.
		foreach ( array( 'table_charset', 'col_meta' ) as $property ) {
			$ref = new \ReflectionProperty( $wpdb, $property );
			$ref->setAccessible( true );
			$ref->setValue( $wpdb, array() );
		}
		$this->detect_gptbot( '/caf%C3%A9?p=5' );
		$before = $wpdb->num_queries;
		$this->shutdown_with_server( '/café?p=5' );
		$this->assertSame( 1, $wpdb->num_queries - $before );
		$this->assertSame( '/caf%C3%A9?p=5', $this->events()[0]['path'] );
	}

	public function test_blocked_action_recorded() {
		$this->detect_gptbot();
		Request::set_action( Request::BLOCKED );
		$this->shutdown_with_server();
		$this->assertSame( '1', $this->events()[0]['action'] );
	}

	public function test_status_recorded() {
		$this->detect_gptbot();
		Logger::on_shutdown( 404 ); // http_response_code() cannot be set under CLI PHPUnit.
		$this->assertSame( '404', $this->events()[0]['status'] );
	}

	public function test_human_request_registers_nothing_and_queries_nothing() {
		global $wpdb;
		get_option( Options::MATCHER );
		$before = $wpdb->num_queries;
		Plugin::detect(
			array(
				'HTTP_USER_AGENT' => self::CHROME,
				'REMOTE_ADDR'     => '9.9.9.9',
			),
			'fpm-fcgi'
		);
		$this->assertFalse( has_action( 'shutdown', array( Logger::class, 'shutdown' ) ) );
		do_action( 'shutdown' );
		$this->assertSame( 0, $wpdb->num_queries - $before );
		$this->assertSame( array(), $this->events() );
	}

	public function test_cron_request_not_logged() {
		$this->detect_gptbot();
		add_filter( 'wp_doing_cron', '__return_true' );
		$this->shutdown_with_server();
		$this->assertSame( array(), $this->events() );
	}

	public function test_logs_once_even_if_shutdown_fires_twice() {
		$this->detect_gptbot();
		$this->shutdown_with_server();
		$this->shutdown_with_server();
		$this->assertCount( 1, $this->events() );
	}

	public function test_failed_insert_prints_nothing_with_errors_shown() {
		global $wpdb;
		$this->detect_gptbot();
		$wpdb->query( 'RENAME TABLE ' . $this->table( 'events' ) . ' TO ' . $this->table( 'events' ) . '_away' );
		$shown = $wpdb->show_errors( true );
		$quiet = $wpdb->suppress_errors( false );
		ob_start();
		try {
			$this->shutdown_with_server();
		} finally {
			$output = ob_get_clean();
			$wpdb->show_errors( $shown );
			$wpdb->suppress_errors( $quiet );
			$wpdb->query( 'RENAME TABLE ' . $this->table( 'events' ) . '_away TO ' . $this->table( 'events' ) );
		}
		$this->assertSame( '', $output );
	}

	public function test_request_reset_leaves_the_logger_alone() {
		Logger::skip();
		Request::reset();
		$this->detect_gptbot();
		$this->shutdown_with_server();
		$this->assertSame( array(), $this->events() );
	}

	public function test_insert_failure_is_silent() {
		global $wpdb;
		$this->detect_gptbot();
		$wpdb->query( 'RENAME TABLE ' . $this->table( 'events' ) . ' TO ' . $this->table( 'events' ) . '_away' );
		$suppress = $wpdb->suppress_errors( true );
		try {
			$this->shutdown_with_server();
		} finally {
			$wpdb->suppress_errors( $suppress );
			$wpdb->query( 'RENAME TABLE ' . $this->table( 'events' ) . '_away TO ' . $this->table( 'events' ) );
		}
		$this->assertSame( array(), $this->events() );
	}
}
