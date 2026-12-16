<?php
/**
 * Base for the admin API tests: an administrator on a site with Crawlward just activated.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

use Crawlward\Cache\Integration;
use Crawlward\Data\Repository;
use Crawlward\Options;
use Crawlward\Registry\Store;
use Crawlward\Rest\Api;
use WP_REST_Request;
use WP_UnitTestCase;

abstract class RestCase extends WP_UnitTestCase {

	use Tables;
	use Contract;

	const TODAY = '2026-12-12';

	/** @var int */
	protected static $admin;

	/** @var int */
	protected static $editor;

	/** @var int 2026-12-12 18:00:00 UTC. */
	protected $now;

	public static function wpSetUpBeforeClass( $factory ) {
		self::$admin  = $factory->user->create( array( 'role' => 'administrator' ) );
		self::$editor = $factory->user->create( array( 'role' => 'editor' ) );
	}

	public function set_up() {
		parent::set_up();
		$this->tables_set_up();
		foreach ( Options::defaults() as $name => $option ) {
			add_option( $name, $option['value'], '', $option['autoload'] ? 'yes' : 'no' );
		}
		Store::install( Store::bundled( CRAWLWARD_DIR . 'data/registry.snapshot.json' ) );
		add_filter( 'pre_http_request', array( __CLASS__, 'no_http' ) );
		$this->now = strtotime( self::TODAY . ' 18:00:00 UTC' );
		Api::$now  = $this->now;
		wp_set_current_user( self::$admin );
		$GLOBALS['wp_rest_server'] = null;
	}

	public function tear_down() {
		Api::$now                  = null;
		Integration::$adapters     = null;
		$GLOBALS['wp_rest_server'] = null;
		Repository::forget_failures();
		$this->tables_tear_down();
		parent::tear_down();
	}

	public static function no_http() {
		return new \WP_Error( 'http_request_failed', 'tests' );
	}

	protected function get( $path, array $query = array() ) {
		$request = new WP_REST_Request( 'GET', '/crawlward/v1' . $path );
		$request->set_query_params( $query );
		return rest_do_request( $request );
	}

	protected function post( $path, $body = array() ) {
		$request = new WP_REST_Request( 'POST', '/crawlward/v1' . $path );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( array() === $body ? '{}' : wp_json_encode( $body ) );
		return rest_do_request( $request );
	}

	/** The data of a 200 that matches its schema. */
	protected function ok( $name, $response ) {
		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$this->assert_contract( $name, $response->get_data() );
		return $response->get_data();
	}

	protected function assert_error( $status, $code, $response ) {
		$this->assertSame( array( $status, $code ), array( $response->get_status(), isset( $response->get_data()['code'] ) ? $response->get_data()['code'] : wp_json_encode( $response->get_data() ) ) );
	}

	protected function settings( array $settings ) {
		update_option( Options::SETTINGS, array_merge( Options::settings(), $settings ) );
	}
}
