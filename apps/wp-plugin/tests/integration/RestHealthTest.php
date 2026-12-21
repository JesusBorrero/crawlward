<?php
/**
 * Health facts and checks.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

use Crawlward\Cache\Integration;
use Crawlward\Options;
use Crawlward\Registry\Store;
use Crawlward\Registry\Keys;
use Crawlward\Registry\Sync;
use Crawlward\Tests\Integration\Stubs\FakeAdapter;

require_once __DIR__ . '/stubs/FakeAdapter.php';

class RestHealthTest extends RestCase {

	/** A well-formed public key nobody signs with. */
	const KEY = 'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=';

	/** @var array $_SERVER before the test. */
	private $server;

	/** @var int HTTP requests tried. */
	private $requests = 0;

	public function set_up() {
		parent::set_up();
		$this->server          = $_SERVER;
		Integration::$adapters = array();
		wp_clear_scheduled_hook( 'crawlward_rollup' );
		wp_schedule_event( $this->now + 60, 'hourly', 'crawlward_rollup' );
	}

	public function tear_down() {
		$_SERVER = $this->server;
		wp_clear_scheduled_hook( 'crawlward_rollup' );
		Keys::$override = null;
		parent::tear_down();
	}

	private function health() {
		return $this->ok( 'health', $this->get( '/health' ) );
	}

	private static function codes( array $health ) {
		return array_column( $health['warnings'], 'code' );
	}

	private function ago( $seconds, array $event = array() ) {
		$this->insert_event( array( 'ts' => gmdate( 'Y-m-d H:i:s', $this->now - $seconds ) ) + $event );
	}

	public function test_new_site() {
		$data = $this->health();
		$this->assertSame( array( 'counting_unconfirmed' ), self::codes( $data ) );
		$this->assertArrayNotHasKey( 'facts', $data );
		$this->assertSame( 'bundled', $data['registry']['source'] );
		$this->assertSame( CRAWLWARD_DB_VERSION, $data['system']['db_expected'] );
		$this->assertNull( $data['system']['updated_at'] );
	}

	public function test_filled_site() {
		for ( $i = 0; $i < 10; $i++ ) {
			$this->ago(
				60,
				array(
					'verification' => 2,
					'behind_proxy' => 1,
				)
			);
		}
		set_transient( Store::FAILED_TRANSIENT, 'broken file', 60 );
		update_option( Options::POLICY, 'x' );
		$data = $this->health();
		$this->assertSame( array( 'counting_unconfirmed', 'proxy', 'only_fakes', 'policy_invalid', 'registry_install' ), self::codes( $data ) );
		$this->assertSame(
			array(
				'total'        => 10,
				'behind_proxy' => 10,
			),
			$data['ip']['visits']
		);
		$this->assertSame( 'broken file', $data['registry']['install_error'] );
	}

	public function test_spoof_gate() {
		$this->ago( 100 );
		$this->ago( 50, array( 'verification' => 2 ) );
		update_option( Options::SPOOF_GATE, array( 'openai' => $this->now - 100 ) );
		$gate      = $this->health()['spoof_gate'];
		$companies = array_column( $gate['companies'], null, 'operator_id' );
		$this->assertFalse( $gate['on'] );
		$this->assertSame(
			array(
				'operator_id'   => 'openai',
				'name'          => 'OpenAI',
				'state'         => 'active',
				'last_verified' => $this->now - 100,
				'fake'          => 1,
			),
			$companies['openai']
		);
		$this->assertSame( 'waiting', $companies['google']['state'] );
		$this->assertNull( $companies['google']['last_verified'] );
		$this->assertCount( 8, $companies );
		$this->settings( array( 'enforce' => true ) );
		$this->assertTrue( $this->health()['spoof_gate']['on'] );
	}

	public function test_works_without_tables() {
		$repair = array_map( array( $this, 'break_table' ), array( 'events', 'daily_bot', 'daily_page', 'daily_referral' ) );
		$answer = $this->get( '/health' );
		array_map( 'call_user_func', array_reverse( $repair ) );
		$data = $this->ok( 'health', $answer );
		$this->assertSame( array( 'database' ), self::codes( $data ) );
		$this->assertNull( $data['referrals'] );
		$this->assertNull( $data['ip']['visits'] );
		$this->assertNull( $data['spoof_gate']['companies'] );
	}

	public function test_missing_table_nobody_reads_here() {
		global $wpdb;
		$table = $this->table( 'daily_page' );
		$wpdb->query( "RENAME TABLE {$table} TO {$table}_away" );
		$answer = $this->get( '/health' );
		$wpdb->query( "RENAME TABLE {$table}_away TO {$table}" );
		$this->assertContains( 'database', self::codes( $this->ok( 'health', $answer ) ) );
	}

	public function test_no_address_in_response() {
		$_SERVER['REMOTE_ADDR']          = '10.0.0.5';
		$_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.9, 8.8.4.4';
		$_SERVER['HTTP_X_REAL_IP']       = '9.9.9.9';
		$data                            = $this->health();
		$this->assertSame( array( 'X-Forwarded-For', 'X-Real-IP' ), $data['ip']['headers_present'] );
		$json = wp_json_encode( $data );
		foreach ( array( '10.0.0.5', '198.51.100.9', '8.8.4.4', '9.9.9.9' ) as $address ) {
			$this->assertStringNotContainsString( $address, $json );
		}
	}

	/** @dataProvider addresses */
	public function test_suggested_header( $remote, $forwarded, $real, $suggested ) {
		$_SERVER['REMOTE_ADDR'] = $remote;
		unset( $_SERVER['HTTP_X_FORWARDED_FOR'], $_SERVER['HTTP_X_REAL_IP'] );
		if ( null !== $forwarded ) {
			$_SERVER['HTTP_X_FORWARDED_FOR'] = $forwarded;
		}
		if ( null !== $real ) {
			$_SERVER['HTTP_X_REAL_IP'] = $real;
		}
		$this->assertSame( $suggested, $this->health()['ip']['suggested_header'] );
	}

	public static function addresses() {
		return array(
			'public last entry'         => array( '10.0.0.5', '10.1.1.1, 8.8.4.4', null, 'X-Forwarded-For' ),
			'private last entry'        => array( '10.0.0.5', '8.8.4.4, 10.1.1.1', null, null ),
			'private entry, good other' => array( '10.0.0.5', '8.8.4.4, 10.1.1.1', '9.9.9.9', 'X-Real-IP' ),
			'no proxy'                  => array( '8.8.8.8', '8.8.4.4', '9.9.9.9', null ),
			'no header'                 => array( '10.0.0.5', null, null, null ),
		);
	}

	/** Answers every HTTP request with a status and body. */
	private function answer( $code, $body = '', array $headers = array() ) {
		remove_filter( 'pre_http_request', array( RestCase::class, 'no_http' ) );
		remove_filter( 'pre_http_request', array( __CLASS__, 'no_http' ) );
		add_filter(
			'pre_http_request',
			function () use ( $code, $body, $headers ) {
				++$this->requests;
				return array(
					'headers'  => $headers,
					'body'     => $body,
					'response' => array(
						'code'    => $code,
						'message' => '',
					),
					'cookies'  => array(),
					'filename' => null,
				);
			}
		);
	}

	private function check( $name ) {
		$data = $this->ok( 'check', $this->post( '/health/checks/' . $name ) );
		return array( $data['outcome'], $data['health'] );
	}

	public function test_checks_run() {
		$this->settings( array( 'llms_txt' => true ) );
		$this->answer( 200, 'page', array( 'x-crawlward' => 'llms' ) );
		list( $outcome, $health ) = $this->check( 'llms' );
		$this->assertSame( 'ours', $outcome );
		$this->assertSame( $this->now, $health['llms']['check']['time'] );

		list( $outcome, $health ) = $this->check( 'referrals' );
		$this->assertSame( 'no_script', $outcome );
		$this->assertContains( 'counting_broken', self::codes( $health ) );

		list( $outcome, $health ) = $this->check( 'cache' );
		$this->assertSame( $health['cache']['selftest']['result'], $outcome );
		$this->assertSame( $this->now, $health['cache']['selftest']['time'] );

		Keys::$override           = array( self::KEY ); // Never reached: the checksum fails first.
		list( $outcome, $health ) = $this->check( 'registry' );
		$this->assertSame( 'failed', $outcome );
		$this->assertContains( 'registry_stale', self::codes( $health ) );
		$this->assertSame( 'Checksum mismatch', $health['registry']['last_error'] );
	}

	public function test_registry_check_while_another_runs() {
		Keys::$override = array( self::KEY );
		add_option( Sync::LOCK, $this->now - 5, '', false );
		$this->assertSame( 'busy', $this->check( 'registry' )[0] );
		delete_option( Sync::LOCK );
	}

	public function test_signature_state_in_health() {
		Keys::$override = array(); // A build without keys first.
		$registry       = $this->ok( 'health', $this->get( '/health' ) )['registry'];
		$this->assertFalse( $registry['signed_build'] );
		$this->assertFalse( $registry['signature_failed'] );
		update_option(
			Options::REGISTRY_META,
			array(
				'last_error'       => 'Bad signature',
				'signature_failed' => true,
			)
		);
		Keys::$override = array( self::KEY );
		$data           = $this->ok( 'health', $this->get( '/health' ) );
		$this->assertTrue( $data['registry']['signed_build'] );
		$this->assertTrue( $data['registry']['signature_failed'] );
		$this->assertContains( 'registry_signature', self::codes( $data ) );
		update_option( Options::REGISTRY_META, array( 'signature_failed' => 'yes' ) ); // Old or damaged meta.
		$this->assertFalse( $this->ok( 'health', $this->get( '/health' ) )['registry']['signature_failed'] );
	}

	public function test_registry_check_in_a_build_without_keys() {
		Keys::$override = array();
		$this->assertSame( 'unsigned_build', $this->check( 'registry' )[0] );
	}

	public function test_switched_off_checks_do_nothing() {
		$this->settings(
			array(
				'referral_tracking' => false,
				'registry_sync'     => false,
			)
		);
		$this->answer( 200 );
		foreach ( array( 'referrals', 'llms', 'registry', 'cache_config' ) as $check ) {
			$this->assertSame( 'disabled', $this->check( $check )[0], $check );
		}
		$this->assertSame( 0, $this->requests );
	}

	public function test_cache_config() {
		$adapter               = new FakeAdapter( 'one' );
		Integration::$adapters = array( $adapter );
		$this->settings( array( 'cache_autoconfig' => true ) );
		if ( is_multisite() ) {
			$this->assertSame( 'disabled', $this->check( 'cache_config' )[0] );
			return;
		}
		$this->assertSame( 'ok', $this->check( 'cache_config' )[0] );
		$adapter->tokens          = array();
		$adapter->fails           = 'Disk full';
		list( $outcome, $health ) = $this->check( 'cache_config' );
		$this->assertSame( 'failed', $outcome );
		$this->assertContains( 'cache_plugin', self::codes( $health ) );
	}

	public function test_undo_retried_while_switched_off() {
		if ( is_multisite() ) {
			$this->markTestSkipped( 'Cache plugins are not configured on multisite.' );
		}
		$adapter               = new FakeAdapter( 'one' );
		Integration::$adapters = array( $adapter );
		$this->settings( array( 'cache_autoconfig' => true ) );
		$adapter->fails = 'Disk full';
		$this->settings( array( 'cache_autoconfig' => false ) );
		$this->assertSame( 'failed', $this->check( 'cache_config' )[0] );
		$adapter->fails = null;
		$this->assertSame( 'ok', $this->check( 'cache_config' )[0] );
		$this->assertSame( array(), $adapter->tokens );
		$this->assertNull( Integration::record( 'one' ) );
		$this->assertSame( 'disabled', $this->check( 'cache_config' )[0] );
	}

	public function test_unknown_check() {
		$this->assertSame( 404, $this->post( '/health/checks/everything' )->get_status() );
	}

	public function test_cache_config_without_bot_list_is_not_ok() {
		if ( is_multisite() ) {
			$this->markTestSkipped( 'Cache plugins are not configured on multisite.' );
		}
		Integration::$adapters = array( new FakeAdapter( 'one' ) );
		$this->settings( array( 'cache_autoconfig' => true ) );
		delete_option( Options::REGISTRY_INDEX );
		list( $outcome, $health ) = $this->check( 'cache_config' );
		$this->assertSame( 'failed', $outcome );
		$this->assertContains( 'registry_missing', self::codes( $health ) );
	}

	public function test_cache_config_undo_waiting_for_inactive_plugin_is_not_ok() {
		if ( is_multisite() ) {
			$this->markTestSkipped( 'Cache plugins are not configured on multisite.' );
		}
		$adapter               = new FakeAdapter( 'one' );
		Integration::$adapters = array( $adapter );
		$this->settings( array( 'cache_autoconfig' => true ) );
		$adapter->active = false;
		$this->settings( array( 'cache_autoconfig' => false ) );
		list( $outcome, $health ) = $this->check( 'cache_config' );
		$this->assertSame( 'failed', $outcome );
		$this->assertTrue( $health['cache']['adapters'][0]['pending_revert'] );
		$adapter->active = true;
		$this->assertSame( 'ok', $this->check( 'cache_config' )[0] );
	}

	/** @dataProvider lost_lists */
	public function test_missing_bot_list_is_a_warning( $stored ) {
		update_option( Options::REGISTRY_INDEX, $stored );
		$this->assertContains( 'registry_missing', self::codes( $this->health() ) );
	}

	public static function lost_lists() {
		return array(
			'text'         => array( 'x' ),
			'no bots'      => array( array( 'version' => '2026.01.01' ) ),
			'only damaged' => array( array( 'bots' => array( 'gptbot' => 'x' ) ) ),
		);
	}

	public function test_check_names_in_upper_case() {
		$this->settings( array( 'cache_autoconfig' => false ) );
		$this->answer( 500 );
		$this->assertSame( 'disabled', $this->check( 'CACHE_CONFIG' )[0] );
		$this->assertSame( 'disabled', $this->check( 'LLMS' )[0] );
		$this->assertSame( 0, $this->requests, 'The bot list was not fetched.' );
	}

	/** @dataProvider damaged_records */
	public function test_damaged_stored_results( $option, $value ) {
		Integration::$adapters = array( new FakeAdapter( 'one' ) );
		update_option( $option, $value, false );
		$this->health();
		$this->ok( 'overview', $this->get( '/overview' ) );
		$this->ok( 'rules', $this->get( '/rules' ) );
		$this->ok( 'onboarding', $this->get( '/onboarding' ) );
	}

	public static function damaged_records() {
		$llms     = \Crawlward\Llms\Check::OPTION;
		$selftest = \Crawlward\Cache\SelfTest::OPTION;
		$page     = function ( array $changes ) {
			return array(
				'result' => 'ok',
				'time'   => 5,
				'pages'  => array(
					$changes + array(
						'url'           => 'https://example.org/',
						'results'       => array(),
						'cache_headers' => array(),
					),
				),
				'hosts'  => array(),
			);
		};
		$record   = function ( array $changes ) {
			return array( 'adapters' => array( 'one' => $changes ) );
		};
		return array(
			'llms: part missing'       => array( $llms, array( 'result' => 'ours' ) ),
			'llms: unknown result'     => array(
				$llms,
				array(
					'result' => 'new',
					'http'   => 200,
					'time'   => 5,
				),
			),
			'llms: time is text'       => array(
				$llms,
				array(
					'result' => 'ours',
					'http'   => 200,
					'time'   => 'x',
				),
			),
			'referrals: unknown'       => array( Options::REFERRAL_CHECK, array( 'result' => 'new' ) ),
			'referrals: list'          => array( Options::REFERRAL_CHECK, array( 'result' => array( 'ok' ) ) ),
			'referrals: times'         => array(
				Options::REFERRAL_CHECK,
				array(
					'result' => 'ok',
					'time'   => 'x',
					'broken' => 'x',
				),
			),
			'selftest: unknown'        => array( $selftest, array( 'result' => 'new' ) ),
			'selftest: time is text'   => array( $selftest, array( 'time' => 'x' ) ),
			'selftest: pages is text'  => array( $selftest, array( 'pages' => 'x' ) ),
			'selftest: page is text'   => array( $selftest, array( 'pages' => array( 'x' ) ) ),
			'selftest: no results'     => array( $selftest, array( 'pages' => array( array( 'url' => 'x' ) ) ) ),
			'selftest: results text'   => array( $selftest, $page( array( 'results' => 'x' ) ) ),
			'selftest: one result bad' => array( $selftest, $page( array( 'results' => array( 'x', array( 'result' => 'ok' ) ) ) ) ),
			'selftest: headers text'   => array( $selftest, $page( array( 'cache_headers' => 'x' ) ) ),
			'selftest: header list'    => array( $selftest, $page( array( 'cache_headers' => array( 'age' => array( 1 ) ) ) ) ),
			'selftest: hosts'          => array( $selftest, array( 'hosts' => array( 'a' => array( 'x' ) ) ) ),
			'cache: applied'           => array( Options::CACHE_INTEGRATION, $record( array( 'applied' => 'x' ) ) ),
			'cache: error'             => array( Options::CACHE_INTEGRATION, $record( array( 'error' => array( 'x' ) ) ) ),
			'cache: pending'           => array( Options::CACHE_INTEGRATION, $record( array( 'pending_revert' => 'x' ) ) ),
			'registry: source'         => array( Options::REGISTRY_META, array( 'source' => 'new' ) ),
			'registry: time'           => array( Options::REGISTRY_META, array( 'last_sync' => -5 ) ),
			'onboarding: time'         => array( Options::ONBOARDING, array( 'completed_at' => -5 ) ),
		);
	}
}
