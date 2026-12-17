<?php
/**
 * @package Crawlward
 */

namespace Crawlward\Tests\Unit;

use Crawlward\Ping\Payload;
use PHPUnit\Framework\TestCase;

class PingPayloadTest extends TestCase {

	private static function facts( array $changes = array() ) {
		return array_merge(
			array(
				'install_id'       => '3f1c2b8e-9a4d-4e6f-8b7a-1c2d3e4f5a6b',
				'plugin_version'   => '0.1.0',
				'wp_version'       => '6.7.1',
				'php_version'      => '8.3.14',
				'preset'           => 'balanced',
				'customized'       => false,
				'enforce'          => true,
				'coverage'         => 'ok',
				'bot_hits'         => 250,
				'registry_version' => '2026.12.11-1',
			),
			$changes
		);
	}

	public function test_builds_exactly_the_schema_keys_in_order() {
		$payload = Payload::build( self::facts() );
		$this->assertSame( Payload::KEYS, array_keys( $payload ) );
		$this->assertSame(
			array(
				'install_id'        => '3f1c2b8e-9a4d-4e6f-8b7a-1c2d3e4f5a6b',
				'plugin_version'    => '0.1.0',
				'wp_version'        => '6.7.1',
				'php_version'       => '8.3.14',
				'preset'            => 'balanced',
				'policy_customized' => false,
				'blocking'          => true,
				'coverage'          => 'ok',
				'bot_hits_bucket'   => '100-1k',
				'registry_version'  => '2026.12.11-1',
			),
			$payload
		);
	}

	public function test_keys_match_the_shared_schema() {
		$schema = json_decode( (string) file_get_contents( dirname( __DIR__, 4 ) . '/packages/shared/dist/schemas/ping.schema.json' ), true );
		$this->assertSame( $schema['required'], Payload::KEYS );
	}

	/** @dataProvider buckets */
	public function test_bucket_edges( $hits, $bucket ) {
		$this->assertSame( $bucket, Payload::bucket( $hits ) );
	}

	public function buckets() {
		return array(
			array( 0, '0' ),
			array( 1, '1-100' ),
			array( 100, '1-100' ),
			array( 101, '100-1k' ),
			array( 1000, '100-1k' ),
			array( 1001, '1k-10k' ),
			array( 10000, '1k-10k' ),
			array( 10001, '10k+' ),
		);
	}

	public function test_php_version_without_the_distribution_suffix() {
		$this->assertSame( '8.3.12', Payload::php_version( 8, 3, 12 ) );
	}

	public function test_unknown_registry_version() {
		$this->assertSame( 'unknown', Payload::build( self::facts( array( 'registry_version' => null ) ) )['registry_version'] );
	}

	public function test_booleans_are_strict() {
		$payload = Payload::build(
			self::facts(
				array(
					'customized' => 1,
					'enforce'    => 'yes',
				)
			)
		);
		$this->assertFalse( $payload['policy_customized'] );
		$this->assertFalse( $payload['blocking'] );
	}

	/** @dataProvider wrong */
	public function test_nothing_when_a_fact_is_wrong( $changes ) {
		$this->assertNull( Payload::build( self::facts( $changes ) ) );
	}

	public function wrong() {
		return array(
			'numbers unreadable' => array( array( 'bot_hits' => null ) ),
			'not a uuid'         => array( array( 'install_id' => 'example.com' ) ),
			'upper-case uuid'    => array( array( 'install_id' => '3F1C2B8E-9A4D-4E6F-8B7A-1C2D3E4F5A6B' ) ),
			'empty version'      => array( array( 'plugin_version' => '' ) ),
			'long version'       => array( array( 'wp_version' => str_repeat( '6', 65 ) ) ),
			'version not text'   => array( array( 'wp_version' => 6.7 ) ),
			'unknown preset'     => array( array( 'preset' => 'custom' ) ),
			'unknown coverage'   => array( array( 'coverage' => 'maybe' ) ),
			'long bot list'      => array( array( 'registry_version' => str_repeat( 'x', 65 ) ) ),
			'negative visits'    => array( array( 'bot_hits' => -1 ) ),
		);
	}

	public function test_json_has_only_the_schema_keys() {
		$decoded = json_decode( (string) json_encode( Payload::build( self::facts() ) ), true );
		$this->assertSame( Payload::KEYS, array_keys( $decoded ) );
	}
}
