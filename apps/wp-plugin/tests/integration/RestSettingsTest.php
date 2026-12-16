<?php
/**
 * Settings and onboarding routes, and the guard around every route.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

use Crawlward\Cache\Integration;
use Crawlward\Data\Repository;
use Crawlward\Llms\Check;
use Crawlward\Options;
use Crawlward\Rest\Api;
use Crawlward\Tests\Integration\Stubs\FakeAdapter;
use WP_REST_Request;

require_once __DIR__ . '/stubs/FakeAdapter.php';

class RestSettingsTest extends RestCase {

	public function test_settings_on_a_new_site() {
		$this->assertEquals(
			array(
				'retention_days'    => 30,
				'email_enabled'     => false,
				'trusted_header'    => null,
				'usage_ping'        => false,
				'llms_txt'          => false,
				'registry_sync'     => true,
				'cache_autoconfig'  => false,
				'referral_tracking' => true,
			),
			$this->ok( 'settings', $this->get( '/settings' ) )
		);
	}

	public function test_patch_changes_only_what_was_sent() {
		$this->settings(
			array(
				'from_the_future' => 'kept',
				'enforce'         => true,
			)
		);
		$data = $this->ok( 'settings-saved', $this->post( '/settings', array( 'retention_days' => 90 ) ) );
		$this->assertSame( 90, $data['settings']['retention_days'] );
		$stored = get_option( Options::SETTINGS );
		$this->assertSame( 'kept', $stored['from_the_future'] );
		$this->assertTrue( $stored['enforce'] );
		$this->assertTrue( $stored['registry_sync'] );
	}

	public function test_invalid_patch_saves_nothing() {
		$before = get_option( Options::SETTINGS );
		foreach ( array(
			array(),
			array( 'retention_days' => 6 ),
			array(
				'llms_txt' => true,
				'enforce'  => true,
			),
		) as $body ) {
			$this->assert_error( 400, 'crawlward_invalid_input', $this->post( '/settings', $body ) );
		}
		$form = new WP_REST_Request( 'POST', '/crawlward/v1/settings' );
		$form->set_body_params( array( 'llms_txt' => true ) );
		$this->assert_error( 400, 'crawlward_invalid_input', rest_do_request( $form ) );
		$this->assertSame( $before, get_option( Options::SETTINGS ) );
	}

	public function test_cli_strings_are_typed() {
		$this->settings(
			array(
				'retention_days' => '500',
				'llms_txt'       => 'true',
				'registry_sync'  => 'off',
				'trusted_header' => 'x-real-ip',
			)
		);
		$data = $this->ok( 'settings', $this->get( '/settings' ) );
		$this->assertSame( 90, $data['retention_days'] );
		$this->assertTrue( $data['llms_txt'] );
		$this->assertFalse( $data['registry_sync'] );
		$this->assertSame( 'X-Real-IP', $data['trusted_header'] );

		$this->settings( array( 'trusted_header' => 'X-Evil' ) );
		$this->assertNull( $this->ok( 'settings', $this->get( '/settings' ) )['trusted_header'] );
	}

	public function test_hooks_run() {
		foreach ( array( false, true ) as $missing ) {
			wp_clear_scheduled_hook( Check::HOOK );
			$this->settings( array( 'llms_txt' => false ) );
			if ( $missing ) {
				delete_option( Options::SETTINGS );
			}
			$this->ok( 'settings-saved', $this->post( '/settings', array( 'llms_txt' => true ) ) );
			$this->assertNotFalse( wp_next_scheduled( Check::HOOK ) );
		}
	}

	public function test_cache_failure_is_reported() {
		$adapter               = new FakeAdapter( 'one' );
		$adapter->fails        = 'Disk full';
		Integration::$adapters = array( $adapter );
		$data                  = $this->ok( 'settings-saved', $this->post( '/settings', array( 'cache_autoconfig' => true ) ) );
		$this->assertTrue( $data['settings']['cache_autoconfig'] );
		if ( ! is_multisite() ) {
			$this->assertSame( 'Disk full', $data['cache']['adapters'][0]['error'] );
		}
	}

	public function test_not_saved() {
		add_filter(
			'pre_update_option_' . Options::SETTINGS,
			function ( $value, $old ) {
				return $old;
			},
			10,
			2
		);
		$this->assert_error( 500, 'crawlward_not_saved', $this->post( '/settings', array( 'llms_txt' => true ) ) );
	}

	public function test_onboarding() {
		$data = $this->ok( 'onboarding', $this->get( '/onboarding' ) );
		$this->assertNull( $data['completed_at'] );
		$this->assertSame( 'block', $data['presets']['balanced']['categories']['training'] );

		$this->assertSame( $this->now, $this->ok( 'onboarding', $this->post( '/onboarding', array( 'completed' => true ) ) )['completed_at'] );
		Api::$now = $this->now + 60;
		$this->assertSame( $this->now, $this->ok( 'onboarding', $this->post( '/onboarding', array( 'completed' => true ) ) )['completed_at'], 'keeps the first time' );
		$this->assertNull( $this->ok( 'onboarding', $this->post( '/onboarding', array( 'completed' => false ) ) )['completed_at'] );
		$this->assert_error( 400, 'crawlward_invalid_input', $this->post( '/onboarding', array( 'completed' => 1 ) ) );
	}

	public function test_selftest_headers_stay_a_map() {
		update_option(
			\Crawlward\Cache\SelfTest::OPTION,
			array(
				'result' => 'ok',
				'time'   => 1,
				'pages'  => array(
					array(
						'url'           => 'http://example.org/',
						'results'       => array(),
						'cache_headers' => array(),
					),
				),
			)
		);
		$this->ok( 'onboarding', $this->get( '/onboarding' ) );
	}

	/** Registers a throw-away route and calls it. */
	private function guarded( callable $handler, $needs_data ) {
		rest_get_server();
		Api::route( '/test-guard', 'GET', $handler, $needs_data );
		return $this->get( '/test-guard' );
	}

	public function test_exception_gives_500_without_details() {
		$response = $this->guarded(
			function () {
				throw new \RuntimeException( 'secret path /var/www' );
			},
			false
		);
		$this->assert_error( 500, 'crawlward_internal', $response );
		$this->assertStringNotContainsString( 'secret', wp_json_encode( $response->get_data() ) );
	}

	public function test_failed_read_gives_500_only_where_data_is_needed() {
		$repair = $this->break_table( 'daily_bot' );
		$read   = function () {
			return array( 'n' => count( Repository::bot_totals( '2026-12-01', '2026-12-12' ) ) );
		};
		$this->assert_error( 500, 'crawlward_database', $this->guarded( $read, true ) );
		$repair();
		$this->assertSame( 200, $this->get( '/test-guard' )->get_status(), 'the failure is forgotten' );
	}
}
