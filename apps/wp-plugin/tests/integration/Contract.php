<?php
/**
 * Checks admin API bodies against the JSON Schemas made from @crawlward/shared (copied here by scripts/wp.mjs).
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;

trait Contract {

	/** Encodes the data as WordPress would and validates it; a missing schema is a failure, not a skip. */
	protected function assert_contract( $name, $data ) {
		$file = __DIR__ . '/schemas/' . $name . '.schema.json';
		$this->assertFileExists( $file, 'Run the tests through pnpm test:php:wp, which copies the schemas.' );
		$json = wp_json_encode( $data );
		$this->assertIsString( $json, json_last_error_msg() );
		$result = ( new Validator() )->validate( json_decode( $json ), file_get_contents( $file ) );
		$this->assertTrue( $result->isValid(), $result->hasError() ? $name . ': ' . wp_json_encode( ( new ErrorFormatter() )->format( $result->error() ), JSON_UNESCAPED_SLASHES ) : '' );
	}
}
