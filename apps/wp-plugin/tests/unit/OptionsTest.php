<?php
/**
 * @package Crawlward
 */

namespace Crawlward\Tests\Unit;

use Crawlward\Options;
use Opis\JsonSchema\Validator;
use PHPUnit\Framework\TestCase;

class OptionsTest extends TestCase {

	private static function schemas_dir() {
		return dirname( __DIR__, 4 ) . '/packages/shared/dist/schemas';
	}

	/** Policy as JSON-shaped object (empty `overrides` must be an object, not a list). */
	private static function policy_object() {
		$policy              = Options::defaults()[ Options::POLICY ]['value'];
		$policy['overrides'] = (object) $policy['overrides'];
		return json_decode( (string) json_encode( $policy ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- no WordPress in unit tests.
	}

	public function test_option_names() {
		$this->assertSame(
			array( 'crawlward_policy', 'crawlward_settings', 'crawlward_registry_meta', 'crawlward_cache_integration', 'crawlward_spoof_gate' ),
			array_keys( Options::defaults() )
		);
		$this->assertSame( 'crawlward_db_version', Options::DB_VERSION );
	}

	public function test_registry_option_names() {
		$this->assertSame( 'crawlward_matcher', Options::MATCHER );
		$this->assertSame( 'crawlward_registry_index', Options::REGISTRY_INDEX );
		$this->assertSame( 'crawlward_ranges_', Options::RANGES_PREFIX );
	}

	public function test_policy_default_equals_shared_balanced() {
		$presets  = json_decode( file_get_contents( self::schemas_dir() . '/presets.json' ), true );
		$expected = $presets['balanced'];
		$actual   = Options::defaults()[ Options::POLICY ]['value'];
		$this->assertSame( array(), $actual['overrides'] );
		$this->assertEquals( array(), $expected['overrides'] );
		unset( $expected['overrides'], $actual['overrides'] );
		ksort( $expected );
		ksort( $actual );
		ksort( $expected['categories'] );
		ksort( $actual['categories'] );
		$this->assertSame( $expected, $actual );
	}

	public function test_policy_default_validates() {
		$result = ( new Validator() )->validate(
			self::policy_object(),
			file_get_contents( self::schemas_dir() . '/policy.schema.json' )
		);
		$this->assertTrue( $result->isValid(), $result->hasError() ? $result->error()->keyword() : '' );
	}

	public function test_autoload_flags() {
		$d = Options::defaults();
		$this->assertTrue( $d[ Options::POLICY ]['autoload'] );
		$this->assertTrue( $d[ Options::SETTINGS ]['autoload'] );
		$this->assertFalse( $d[ Options::REGISTRY_META ]['autoload'] );
		$this->assertFalse( $d[ Options::CACHE_INTEGRATION ]['autoload'] );
		$this->assertTrue( $d[ Options::SPOOF_GATE ]['autoload'] );
		$this->assertSame( array(), $d[ Options::SPOOF_GATE ]['value'] );
		$this->assertSame( 'crawlward_spoof_gate', Options::SPOOF_GATE );
	}

	public function test_settings_and_meta_defaults() {
		$d = Options::defaults();
		$this->assertSame(
			array(
				'retention_days'    => 30,
				'email_enabled'     => false,
				'trusted_header'    => null,
				'usage_ping'        => false,
				'llms_txt'          => false,
				'enforce'           => false,
				'registry_sync'     => true,
				'cache_autoconfig'  => false,
				'referral_tracking' => true,
				'rules_confirmed'   => false,
			),
			$d[ Options::SETTINGS ]['value']
		);
		$this->assertSame(
			array(
				'version'          => null,
				'etag'             => null,
				'last_sync'        => null,
				'source'           => null,
				'last_attempt'     => null,
				'last_error'       => null,
				'signature_failed' => false,
			),
			$d[ Options::REGISTRY_META ]['value']
		);
		$this->assertSame( array(), $d[ Options::CACHE_INTEGRATION ]['value'] );
	}

	public function test_settings_merge_handles_garbage() {
		$defaults = Options::defaults()[ Options::SETTINGS ]['value'];
		$this->assertSame( $defaults, Options::merge_settings( 'x' ) );
		$this->assertSame( $defaults, Options::merge_settings( null ) );
		$this->assertSame( $defaults, Options::merge_settings( false ) );
		$merged = Options::merge_settings(
			array(
				'retention_days' => 7,
				'future_key'     => 1,
			)
		);
		$this->assertSame( 7, $merged['retention_days'] );
		$this->assertFalse( $merged['usage_ping'] );
		$this->assertSame( 1, $merged['future_key'] );
	}

	public function test_enforce_reads_cli_strings() {
		foreach ( array( true, 1, '1', 'true', 'on', 'yes' ) as $on ) {
			$this->assertTrue( Options::enforcing( array( 'enforce' => $on ) ), var_export( $on, true ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export
		}
		foreach ( array( false, 0, '0', 'false', '', 'maybe', null, array( 1 ) ) as $off ) {
			$this->assertFalse( Options::enforcing( array( 'enforce' => $off ) ), var_export( $off, true ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export
		}
		$this->assertFalse( Options::enforcing( array() ) );
	}

	public function test_flag_reads_cli_strings() {
		foreach ( array( true, 1, '1', 'true', 'on', 'yes' ) as $on ) {
			$this->assertTrue( Options::flag( array( 'llms_txt' => $on ), 'llms_txt' ), var_export( $on, true ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export
		}
		foreach ( array( false, 0, '0', 'false', '', 'maybe', null, array() ) as $off ) {
			$this->assertFalse( Options::flag( array( 'llms_txt' => $off ), 'llms_txt' ), var_export( $off, true ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export
		}
		$this->assertFalse( Options::flag( array(), 'llms_txt' ) );
		$this->assertFalse( Options::flag( array( 'enforce' => true ), 'llms_txt' ) );
	}
}
