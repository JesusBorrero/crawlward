<?php
/**
 * @package Crawlward
 */

namespace Crawlward\Tests\Unit;

use Crawlward\Policy\Policy;
use PHPUnit\Framework\TestCase;

class PolicyTest extends TestCase {

	private static function repo_file( $path ) {
		return json_decode( (string) file_get_contents( dirname( __DIR__, 4 ) . '/' . $path ), true );
	}

	public function test_presets_match_shared() {
		$this->assertEquals( self::repo_file( 'packages/shared/dist/schemas/presets.json' ), Policy::presets() );
		foreach ( Policy::presets() as $preset ) {
			$this->assertSame( array(), $preset['overrides'] );
		}
	}

	public function test_fixture_cases() {
		$cases = self::repo_file( 'packages/shared/test/fixtures/policy-cases.json' );
		$this->assertNotEmpty( $cases['valid'] );
		foreach ( $cases['valid'] as $case ) {
			$this->assertTrue( Policy::is_valid( $case['policy'] ), 'should accept: ' . $case['name'] );
		}
		$this->assertNotEmpty( $cases['invalid'] );
		foreach ( $cases['invalid'] as $case ) {
			$this->assertFalse( Policy::is_valid( $case['policy'] ), 'should reject: ' . $case['name'] );
		}
	}

	public function test_empty_php_array_overrides_valid() {
		$p              = Policy::preset( 'open' );
		$p['overrides'] = array();
		$this->assertTrue( Policy::is_valid( $p ) );
		$p['overrides'] = array( 0 => 'block' );
		$this->assertFalse( Policy::is_valid( $p ) );
	}

	public function test_schema_version_must_be_int() {
		$p                   = Policy::preset( 'open' );
		$p['schema_version'] = '1';
		$this->assertFalse( Policy::is_valid( $p ) );
	}

	public function test_non_arrays_invalid() {
		foreach ( array( null, 'x', 42, array() ) as $value ) {
			$this->assertFalse( Policy::is_valid( $value ) );
		}
	}

	public function test_effective_falls_back_to_open() {
		$balanced = Policy::preset( 'balanced' );
		$this->assertSame( $balanced, Policy::effective( $balanced ) );
		$this->assertSame( Policy::preset( 'open' ), Policy::effective( 'garbage' ) );
		$broken                           = $balanced;
		$broken['categories']['training'] = 'maybe';
		$this->assertSame( Policy::preset( 'open' ), Policy::effective( $broken ) );
	}

	public function test_preset_unknown_throws() {
		$this->expectException( \InvalidArgumentException::class );
		Policy::preset( 'custom' );
	}

	public function test_preset_returns_copy() {
		$p                           = Policy::preset( 'balanced' );
		$p['categories']['training'] = 'allow';
		$this->assertSame( 'block', Policy::presets()['balanced']['categories']['training'] );
	}
}
