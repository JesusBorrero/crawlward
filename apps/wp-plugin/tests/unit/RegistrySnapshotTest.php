<?php
/**
 * @package Crawlward
 */

namespace Crawlward\Tests\Unit;

use Opis\JsonSchema\Validator;
use PHPUnit\Framework\TestCase;

class RegistrySnapshotTest extends TestCase {

	private static function snapshot() {
		return dirname( __DIR__, 2 ) . '/data/registry.snapshot.json';
	}

	public function test_snapshot_validates_against_registry_schema() {
		$validator = new Validator();
		$validator->setMaxErrors( 5 );
		$result = $validator->validate(
			json_decode( file_get_contents( self::snapshot() ) ),
			file_get_contents( dirname( __DIR__, 4 ) . '/packages/shared/dist/schemas/registry.schema.json' )
		);
		$this->assertTrue( $result->isValid(), $result->hasError() ? $result->error()->keyword() . ' at ' . implode( '/', $result->error()->data()->fullPath() ) : '' );
	}

	public function test_snapshot_matches_sha256() {
		$sidecar = trim( file_get_contents( self::snapshot() . '.sha256' ) );
		$this->assertSame( 'registry.snapshot.json', preg_split( '/\s+/', $sidecar )[1] );
		$this->assertSame( preg_split( '/\s+/', $sidecar )[0], hash_file( 'sha256', self::snapshot() ) );
	}
}
