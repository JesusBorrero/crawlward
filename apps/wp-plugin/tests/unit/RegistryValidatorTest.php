<?php
/**
 * Validator must accept and reject exactly what @crawlward/shared's RegistrySchema does (shared fixture).
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Unit;

use Crawlward\Registry\Validator;
use PHPUnit\Framework\TestCase;

class RegistryValidatorTest extends TestCase {

	private static function repo_file( $path ) {
		return json_decode( (string) file_get_contents( dirname( __DIR__, 4 ) . '/' . $path ), true );
	}

	public function test_fixture_cases() {
		$cases = self::repo_file( 'packages/shared/test/fixtures/registry-cases.json' );
		$this->assertNotEmpty( $cases['valid'] );
		foreach ( $cases['valid'] as $case ) {
			$this->assertSame( array(), Validator::errors( $case['registry'] ), 'should accept: ' . $case['name'] );
		}
		$this->assertNotEmpty( $cases['invalid'] );
		foreach ( $cases['invalid'] as $case ) {
			$this->assertNotEmpty( Validator::errors( $case['registry'] ), 'should reject: ' . $case['name'] );
		}
	}

	public function test_bundled_snapshot_valid() {
		$this->assertSame( array(), Validator::errors( CompilerTest::snapshot() ) );
	}

	public function test_tokens() {
		foreach ( array( 'GPTBot', 'ChatGPT Agent', 'a' ) as $ok ) {
			$this->assertTrue( Validator::is_token( $ok ), $ok );
		}
		foreach ( array( "a\nb", "a\tb", "a\x00b", "a\x7Fb", ' a', 'a ', '', 123, null ) as $bad ) {
			$this->assertFalse( Validator::is_token( $bad ), (string) json_encode( $bad ) );
		}
	}

	public function test_cidr() {
		foreach ( array( '1.2.3.0/24', '0.0.0.0/0', '2001:db8::/32', '::/0', '2a06:98c0::/29', '1:2:3:4:5:6:7:8/128' ) as $ok ) {
			$this->assertTrue( Validator::is_cidr( $ok ), $ok );
		}
		foreach ( array( '1.2.3.4', '1.2.3.0/33', '01.2.3.0/24', '1.2.3.0/024', '::ffff:1.2.3.4/128', '1:2:3:4:5:6:7:8:9/64', ' 1.2.3.0/24', '1.2.3.0/24 ', '1::2::3/64', '2001:db8::/129', '1.2.3/24', '1.2.3.0/24/8', '1.2.3.4/24', '2001:db8::1/32', null, 5 ) as $bad ) {
			$this->assertFalse( Validator::is_cidr( $bad ), (string) json_encode( $bad ) );
		}
	}

	public function test_non_array_and_cap() {
		$this->assertCount( 1, Validator::errors( null ) );
		$this->assertCount( 1, Validator::errors( 'x' ) );
		$registry = CompilerTest::snapshot();
		for ( $i = 0; $i < 50; $i++ ) {
			$registry['bots'][ $i ]['category'] = 'nope';
		}
		$this->assertCount( 20, Validator::errors( $registry ) );
	}

	public function test_bots_must_be_a_list() {
		$registry         = CompilerTest::snapshot();
		$registry['bots'] = array( 'a' => $registry['bots'][0] );
		$this->assertNotEmpty( Validator::errors( $registry ) );
	}
}
