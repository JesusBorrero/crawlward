<?php
/**
 * Daily registry download: checks, install and status.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

use Crawlward\Lifecycle\Uninstaller;
use Crawlward\Options;
use Crawlward\Registry\Keys;
use Crawlward\Registry\Store;
use Crawlward\Registry\Sync;
use Crawlward\Registry\Validator;
use WpOrg\Requests\Utility\CaseInsensitiveDictionary;
use WP_Error;
use WP_UnitTestCase;

class RegistrySyncTest extends WP_UnitTestCase {

	const NOW = 1765700000;

	/** @var array[] Requests seen: url, args. */
	private $requests = array();

	/** @var array Queued responses. */
	private $queue = array();

	/** @var string Secret key that signs queued lists. */
	private $secret;

	public function set_up() {
		parent::set_up();
		$pair           = sodium_crypto_sign_keypair();
		$this->secret   = sodium_crypto_sign_secretkey( $pair );
		Keys::$override = array( base64_encode( sodium_crypto_sign_publickey( $pair ) ) );
		Uninstaller::delete_options();
		foreach ( Options::defaults() as $name => $def ) {
			add_option( $name, $def['value'], '', $def['autoload'] );
		}
		Store::install_bundled_if_newer();
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) {
				$this->requests[] = array(
					'url'  => $url,
					'args' => $args,
				);
				return array() === $this->queue ? new WP_Error( 'http_request_failed', 'no response queued' ) : array_shift( $this->queue );
			},
			10,
			3
		);
	}

	public function tear_down() {
		remove_all_filters( 'pre_http_request' );
		remove_all_filters( 'pre_update_option_' . Options::MATCHER );
		Sync::$url_override = null;
		Sync::$bundle_path  = null;
		Keys::$override     = null;
		Uninstaller::delete_options();
		parent::tear_down();
	}

	private static function bundled() {
		return Store::bundled( CRAWLWARD_DIR . 'data/registry.snapshot.json' );
	}

	/** Bundled snapshot re-dated to $date (YYYY.MM.DD) with a suffix. */
	private static function registry( $date = '2099.01.01', $suffix = 'aaaaaaaa' ) {
		$r            = self::bundled();
		$r['version'] = $date . '-' . $suffix;
		return $r;
	}

	private static function http( $code, $body = '', array $headers = array() ) {
		return array(
			'headers'  => new CaseInsensitiveDictionary( $headers ),
			'body'     => $body,
			'response' => array(
				'code'    => $code,
				'message' => '',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/** Queues a 200 registry plus its checksum and signature files. */
	private function serve( $registry, $etag = '"v1"', $sha_line = null, $sig = null ) {
		$body          = is_string( $registry ) ? $registry : wp_json_encode( $registry );
		$this->queue[] = self::http( 200, $body, null === $etag ? array() : array( 'ETag' => $etag ) );
		$this->queue[] = self::http( 200, null === $sha_line ? hash( 'sha256', $body ) . "  registry.json\n" : $sha_line );
		$this->queue[] = null === $sig ? self::http( 200, $this->sign( $body ) . "\n" ) : $sig;
		return $body;
	}

	private function sign( $body ) {
		return base64_encode( sodium_crypto_sign_detached( $body, $this->secret ) );
	}

	private static function meta() {
		return get_option( Options::REGISTRY_META );
	}

	private static function matcher_raw() {
		global $wpdb;
		return $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", Options::MATCHER ) );
	}

	private function assert_failed_unchanged( $prefix ) {
		$before = self::matcher_raw();
		$this->assertSame( 'failed', Sync::run( self::NOW ) );
		$this->assertSame( $before, self::matcher_raw() );
		$meta = self::meta();
		$this->assertStringStartsWith( $prefix, (string) $meta['last_error'] );
		$this->assertNull( $meta['last_sync'] );
		$this->assertSame( self::NOW, $meta['last_attempt'] );
		$this->assertSame( 'bundled', $meta['source'] );
	}

	public function test_200_installs() {
		$this->serve( self::registry() );
		$this->assertSame( 'installed', Sync::run( self::NOW ) );
		$meta = self::meta();
		$this->assertSame( 'downloaded', $meta['source'] );
		$this->assertSame( '2099.01.01-aaaaaaaa', $meta['version'] );
		$this->assertSame( '"v1"', $meta['etag'] );
		$this->assertSame( self::NOW, $meta['last_sync'] );
		$this->assertSame( self::NOW, $meta['last_attempt'] );
		$this->assertNull( $meta['last_error'] );
		$this->assertSame( '2099.01.01-aaaaaaaa', get_option( Options::MATCHER )['registry_version'] );

		$this->assertCount( 3, $this->requests );
		$this->assertSame( CRAWLWARD_REGISTRY_URL, $this->requests[0]['url'] );
		$this->assertSame( CRAWLWARD_REGISTRY_URL . '.sha256', $this->requests[1]['url'] );
		$this->assertSame( CRAWLWARD_REGISTRY_URL . '.sig', $this->requests[2]['url'] );
		$this->assertFalse( $meta['signature_failed'] );
		$this->assertSame( 'https://registry.crawlward.com/registry.json', CRAWLWARD_REGISTRY_URL );
		foreach ( $this->requests as $req ) {
			$this->assertSame( 'Crawlward/' . CRAWLWARD_VERSION, $req['args']['user-agent'] );
			$this->assertSame( 15, $req['args']['timeout'] );
			$this->assertSame( 1048576, $req['args']['limit_response_size'] );
			$this->assertEmpty( $req['args']['cookies'] );
			$this->assertArrayNotHasKey( 'If-None-Match', (array) $req['args']['headers'] );
			$this->assertStringNotContainsString( wp_parse_url( home_url(), PHP_URL_HOST ), wp_json_encode( $req['args'] ) );
		}
	}

	public function test_304_not_modified() {
		$this->serve( self::registry() );
		Sync::run( self::NOW );
		$before         = self::matcher_raw();
		$this->requests = array();
		$this->queue[]  = self::http( 304 );
		$this->assertSame( 'not_modified', Sync::run( self::NOW + 100 ) );
		$this->assertCount( 1, $this->requests );
		$this->assertSame( '"v1"', $this->requests[0]['args']['headers']['If-None-Match'] );
		$this->assertSame( $before, self::matcher_raw() );
		$this->assertSame( self::NOW + 100, self::meta()['last_sync'] );
		$this->assertNull( self::meta()['last_error'] );
	}

	public function test_no_etag_after_format_change() {
		$this->serve( self::registry() );
		Sync::run( self::NOW );
		$matcher           = get_option( Options::MATCHER );
		$matcher['format'] = 1;
		update_option( Options::MATCHER, $matcher );
		$this->requests = array();
		$this->serve( self::registry( '2099.01.02' ) );
		Sync::run( self::NOW );
		$this->assertArrayNotHasKey( 'If-None-Match', (array) $this->requests[0]['args']['headers'] );
	}

	public function test_checksum_mismatch() {
		$this->serve( self::registry(), '"v1"', str_repeat( 'a', 64 ) );
		$this->assert_failed_unchanged( 'Checksum' );
	}

	public function test_invalid_json() {
		$this->serve( '{"not json' );
		$this->assert_failed_unchanged( 'Invalid registry' );
	}

	public function test_schema_error() {
		$r                           = self::registry();
		$r['bots'][0]['ua_tokens'][] = "Bad\nBot";
		$this->serve( $r );
		$this->assert_failed_unchanged( 'Invalid registry:' );
	}

	public function test_guard_rejection() {
		$r                           = self::registry();
		$r['bots'][0]['ua_tokens'][] = 'Mozilla';
		$this->serve( $r );
		$this->assert_failed_unchanged( 'Rejected by safety check:' );
	}

	public function test_wildcard_robots_name_rejected() {
		$r                               = self::registry();
		$r['bots'][0]['robots_tokens'][] = '*';
		$this->serve( $r );
		$this->assert_failed_unchanged( 'Rejected by safety check: wildcard' );
	}

	public function test_older_is_not_error() {
		$before = self::matcher_raw();
		$this->serve( self::registry( '2000.01.01' ) );
		$this->assertSame( 'older', Sync::run( self::NOW ) );
		$this->assertSame( $before, self::matcher_raw() );
		$meta = self::meta();
		$this->assertSame( self::NOW, $meta['last_sync'] );
		$this->assertNull( $meta['last_error'] );
		$this->assertNull( $meta['etag'] );
		$this->assertSame( 'bundled', $meta['source'] );
	}

	public function test_stale_format_still_refuses_older_download() {
		$matcher           = get_option( Options::MATCHER );
		$matcher['format'] = 1;
		update_option( Options::MATCHER, $matcher );
		$before = self::matcher_raw();
		$this->serve( self::registry( '2000.01.01' ) );
		$this->assertSame( 'older', Sync::run( self::NOW ) );
		$this->assertSame( $before, self::matcher_raw() );
	}

	public function test_numeric_keyed_bots_object_is_rejected() {
		$registry         = self::registry();
		$registry['bots'] = (object) array( '0' => $registry['bots'][0] ); // {"0": {...}} decodes like a list in PHP.
		$body             = wp_json_encode( $registry );
		$this->assertNotFalse( strpos( $body, '"bots":{"0":' ) );
		$this->assertNull( Validator::decode( $body ) );
		$this->assertIsArray( Validator::decode( wp_json_encode( self::registry() ) ) );
	}

	public function test_missing_signature_keeps_list() {
		$before = self::matcher_raw();
		$this->serve( self::registry(), '"v1"', null, self::http( 404 ) );
		$this->assertSame( 'failed', Sync::run( self::NOW ) );
		$this->assertSame( 'Signature file: HTTP 404', self::meta()['last_error'] );
		$this->assertTrue( self::meta()['signature_failed'] );
		$this->assertSame( $before, self::matcher_raw() );
	}

	public function test_signature_download_error_keeps_list() {
		$this->serve( self::registry(), '"v1"', null, new WP_Error( 'http_request_failed', 'reset' ) );
		$this->assertSame( 'failed', Sync::run( self::NOW ) );
		$this->assertSame( 'Signature download failed: reset', self::meta()['last_error'] );
		$this->assertTrue( self::meta()['signature_failed'] );
	}

	public function test_bad_signature_keeps_list() {
		$before = self::matcher_raw();
		$other  = sodium_crypto_sign_secretkey( sodium_crypto_sign_keypair() );
		$body   = wp_json_encode( self::registry() );
		$this->serve( $body, '"v1"', null, self::http( 200, base64_encode( sodium_crypto_sign_detached( $body, $other ) ) ) );
		$this->assertSame( 'failed', Sync::run( self::NOW ) );
		$this->assertSame( 'Bad signature', self::meta()['last_error'] );
		$this->assertTrue( self::meta()['signature_failed'] );
		$this->assertSame( $before, self::matcher_raw() );
		$this->serve( self::registry() );
		$this->assertSame( 'installed', Sync::run( self::NOW ) );
		$this->assertFalse( self::meta()['signature_failed'], 'cleared by the next good list' );
	}

	public function test_signature_checked_before_parse() {
		$this->serve( '{"not":"a registry"}', '"v1"', null, self::http( 200, str_repeat( 'A', 86 ) . '==' ) );
		$this->assertSame( 'failed', Sync::run( self::NOW ) );
		$this->assertSame( 'Bad signature', self::meta()['last_error'], 'not a schema message: unsigned data is never parsed' );
	}

	public function test_unsigned_build_makes_no_request() {
		Keys::$override = array();
		$before         = self::meta();
		$this->assertSame( 'unsigned_build', Sync::run( self::NOW ) );
		$this->assertSame( array(), $this->requests );
		$this->assertSame( $before['last_attempt'], self::meta()['last_attempt'] );
		$this->assertNull( self::meta()['last_error'] );
		$this->assertFalse( self::meta()['signature_failed'] );
	}

	public function test_key_added_later_syncs() {
		$keys           = Keys::$override;
		Keys::$override = array();
		$this->assertSame( 'unsigned_build', Sync::run( self::NOW ) );
		Keys::$override = $keys;
		$this->serve( self::registry() );
		$this->assertSame( 'installed', Sync::run( self::NOW ) );
	}

	public function test_same_version_unchanged() {
		$installs = 0;
		add_action(
			'update_option_' . Options::MATCHER,
			function () use ( &$installs ) {
				++$installs;
			}
		);
		$this->serve( self::bundled(), '"same"' );
		$this->assertSame( 'unchanged', Sync::run( self::NOW ) );
		$this->assertSame( 0, $installs );
		$meta = self::meta();
		$this->assertSame( 'downloaded', $meta['source'] );
		$this->assertSame( '"same"', $meta['etag'] );
		$this->assertSame( self::NOW, $meta['last_sync'] );
	}

	public function test_same_date_new_hash_installs() {
		$installed = get_option( Options::MATCHER )['registry_version'];
		$this->serve( self::registry( substr( $installed, 0, 10 ), 'bbbbbbbb' ) );
		$this->assertSame( 'installed', Sync::run( self::NOW ) );
	}

	public function test_http_errors() {
		$this->queue[] = self::http( 500 );
		$this->assertSame( 'failed', Sync::run( self::NOW ) );
		$this->assertSame( 'HTTP 500', self::meta()['last_error'] );
		$this->queue[] = new WP_Error( 'http_request_failed', 'cURL error 28: timeout' );
		$this->assertSame( 'failed', Sync::run( self::NOW ) );
		$this->assertStringContainsString( 'timeout', self::meta()['last_error'] );
		$this->serve( self::registry() );
		$this->queue[1] = self::http( 404 );
		$this->assertSame( 'failed', Sync::run( self::NOW ) );
		$this->assertStringContainsString( '404', self::meta()['last_error'] );
	}

	public function test_disabled_no_request() {
		update_option( Options::SETTINGS, array_merge( Options::settings(), array( 'registry_sync' => false ) ) );
		$before = self::meta();
		$this->assertSame( 'disabled', Sync::run( self::NOW ) );
		$this->assertSame( array(), $this->requests );
		$this->assertSame( $before, self::meta() );
	}

	public function test_disabled_cli_strings() {
		foreach ( array( 'false', '0', 'off' ) as $value ) {
			update_option( Options::SETTINGS, array_merge( Options::settings(), array( 'registry_sync' => $value ) ) );
			$this->assertSame( 'disabled', Sync::run( self::NOW ), $value );
		}
		$this->assertSame( array(), $this->requests );
	}

	public function test_enabled_by_default() {
		$this->assertTrue( Options::flag( Options::settings(), 'registry_sync' ) );
	}

	public function test_bad_url() {
		Sync::$url_override = 'ftp://x.test/r.json';
		$this->assertSame( 'failed', Sync::run( self::NOW ) );
		$this->assertSame( array(), $this->requests );
		$this->assertStringContainsString( 'ftp://x.test/r.json', self::meta()['last_error'] );
	}

	public function test_url_override() {
		Sync::$url_override = 'https://staging.test/registry.json';
		$this->serve( self::registry() );
		$this->assertSame( 'installed', Sync::run( self::NOW ) );
		$this->assertSame( 'https://staging.test/registry.json.sha256', $this->requests[1]['url'] );
	}

	public function test_http_url_refused() {
		Sync::$url_override = 'http://localhost:8787/registry.json';
		$this->assertSame( 'failed', Sync::run( self::NOW ) );
		$this->assertSame( array(), $this->requests );
		$this->assertStringStartsWith( 'Registry URL must be https', self::meta()['last_error'] );
	}

	public function test_redirect_refused() {
		$this->queue[] = self::http( 301, '', array( 'Location' => 'https://elsewhere.test/registry.json' ) );
		$this->assertSame( 'failed', Sync::run( self::NOW ) );
		$this->assertSame( 'Redirect refused: HTTP 301', self::meta()['last_error'] );
		$this->assertCount( 1, $this->requests );
	}

	public function test_strict_args() {
		$this->serve( self::registry() );
		Sync::run( self::NOW );
		foreach ( $this->requests as $request ) {
			$this->assertSame( 0, $request['args']['redirection'] );
			$this->assertTrue( $request['args']['sslverify'] );
			$this->assertSame( array(), $request['args']['cookies'] );
			$this->assertSame( 'Crawlward/' . CRAWLWARD_VERSION, $request['args']['user-agent'] );
		}
	}

	public function test_query_url_sidecars() {
		Sync::$url_override = 'https://staging.test/registry.json?q=x';
		$this->serve( self::registry() );
		Sync::run( self::NOW );
		$this->assertSame( 'https://staging.test/registry.json.sha256?q=x', $this->requests[1]['url'] );
	}

	public function test_lock() {
		add_option( Sync::LOCK, self::NOW - 60, '', false );
		$before = self::meta();
		$this->assertSame( 'busy', Sync::run( self::NOW ) );
		$this->assertSame( array(), $this->requests );
		$this->assertSame( $before, self::meta() );

		update_option( Sync::LOCK, self::NOW - 700 );
		$this->serve( self::registry() );
		$this->assertSame( 'installed', Sync::run( self::NOW ) );
		$this->assertFalse( get_option( Sync::LOCK ) );
	}

	public function test_lock_released_after_exception() {
		add_filter(
			'pre_update_option_' . Options::MATCHER,
			function () {
				throw new \RuntimeException( 'db down' );
			}
		);
		$this->serve( self::registry() );
		$this->assertSame( 'failed', Sync::run( self::NOW ) );
		$this->assertStringContainsString( 'db down', self::meta()['last_error'] );
		$this->assertFalse( get_option( Sync::LOCK ) );
	}

	public function test_hook_never_throws() {
		add_filter(
			'pre_update_option_' . Options::MATCHER,
			function () {
				throw new \RuntimeException( 'db down' );
			}
		);
		$this->serve( self::registry() );
		Sync::hook();
		$this->assertFalse( get_option( Sync::LOCK ) );
	}

	public function test_bundle_unreadable_fails_closed() {
		Sync::$bundle_path = '/nonexistent/registry.snapshot.json';
		$this->serve( self::registry() );
		$this->assert_failed_unchanged( 'Rejected by safety check:' );
	}

	public function test_etag_case_and_weak_form() {
		$this->queue[] = self::http( 200, $body = wp_json_encode( self::registry() ), array( 'etag' => 'W/"abc"' ) );
		$this->queue[] = self::http( 200, hash( 'sha256', $body ) );
		$this->queue[] = self::http( 200, $this->sign( $body ) );
		Sync::run( self::NOW );
		$this->assertSame( 'W/"abc"', self::meta()['etag'] );
		$this->queue[] = self::http( 304 );
		Sync::run( self::NOW );
		$this->assertSame( 'W/"abc"', $this->requests[3]['args']['headers']['If-None-Match'] );
	}

	public function test_checksum_formats() {
		$body = wp_json_encode( self::registry() );
		$hash = hash( 'sha256', $body );
		foreach ( array( strtoupper( $hash ) . "\r\n", $hash . "  registry.json\r\n", $hash ) as $line ) {
			Uninstaller::delete_options();
			Store::install_bundled_if_newer();
			$this->serve( $body, '"v1"', $line );
			$this->assertSame( 'installed', Sync::run( self::NOW ), json_encode( $line ) );
		}
		foreach ( array( '', substr( $hash, 1 ), str_repeat( 'g', 64 ) ) as $line ) {
			$this->serve( self::registry( '2099.02.02' ), '"v1"', $line );
			$this->assertSame( 'failed', Sync::run( self::NOW ), json_encode( $line ) );
		}
	}

	public function test_truncated_body_fails() {
		$body          = wp_json_encode( self::registry() );
		$this->queue[] = self::http( 200, substr( $body, 0, 1000 ) );
		$this->queue[] = self::http( 200, hash( 'sha256', $body ) );
		$this->assert_failed_unchanged( 'Checksum' );
	}

	public function test_garbage_meta() {
		update_option( Options::REGISTRY_META, 'garbage' );
		$this->serve( self::registry() );
		$this->assertSame( 'installed', Sync::run( self::NOW ) );
		$this->assertArrayNotHasKey( 'If-None-Match', (array) $this->requests[0]['args']['headers'] );

		$meta         = self::meta();
		$meta['etag'] = array( 'x' );
		update_option( Options::REGISTRY_META, $meta );
		$this->serve( self::registry( '2099.03.03' ) );
		Sync::run( self::NOW );
		$this->assertArrayNotHasKey( 'If-None-Match', (array) $this->requests[2]['args']['headers'] );
	}

	public function test_lost_bot_list_is_fetched_again() {
		$this->serve( self::registry() );
		Sync::run( self::NOW );
		$index = get_option( Options::REGISTRY_INDEX );
		delete_option( Options::REGISTRY_INDEX );
		$this->requests = array();
		$this->serve( self::registry() );
		$this->assertSame( 'installed', Sync::run( self::NOW + 100 ) );
		$this->assertArrayNotHasKey( 'If-None-Match', (array) $this->requests[0]['args']['headers'] );
		$this->assertSame( $index, get_option( Options::REGISTRY_INDEX ) );
	}
}
