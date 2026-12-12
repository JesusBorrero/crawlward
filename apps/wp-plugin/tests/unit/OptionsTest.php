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
			array( 'crawlward_policy', 'crawlward_settings', 'crawlward_registry_meta', 'crawlward_cache_integration' ),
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
	}

	public function test_settings_and_meta_defaults() {
		$d = Options::defaults();
		$this->assertSame(
			array(
				'retention_days' => 30,
				'email_enabled'  => false,
				'trusted_header' => null,
				'usage_ping'     => false,
				'llms_txt'       => false,
			),
			$d[ Options::SETTINGS ]['value']
		);
		$this->assertSame(
			array(
				'version'   => null,
				'etag'      => null,
				'last_sync' => null,
				'source'    => null,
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
}
