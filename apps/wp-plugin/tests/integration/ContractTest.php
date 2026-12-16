<?php
/**
 * The contract check itself must be able to fail.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

use PHPUnit\Framework\AssertionFailedError;
use WP_UnitTestCase;

class ContractTest extends WP_UnitTestCase {

	use Contract;

	private static function settings() {
		return array(
			'retention_days'    => 30,
			'email_enabled'     => false,
			'trusted_header'    => null,
			'usage_ping'        => false,
			'llms_txt'          => false,
			'registry_sync'     => true,
			'cache_autoconfig'  => false,
			'referral_tracking' => true,
		);
	}

	private function assert_refused( $name, $data ) {
		try {
			$this->assert_contract( $name, $data );
		} catch ( AssertionFailedError $e ) {
			$this->assertStringContainsString( $name, $e->getMessage() );
			return;
		}
		$this->fail( 'The contract check accepted a wrong body.' );
	}

	public function test_valid_body_passes() {
		$this->assert_contract( 'settings', self::settings() );
	}

	public function test_missing_key_is_refused() {
		$this->assert_refused( 'settings', array_diff_key( self::settings(), array( 'usage_ping' => 1 ) ) );
	}

	public function test_list_instead_of_map_is_refused() {
		$body = array(
			'preset'        => 'balanced',
			'categories'    => array_fill_keys( array( 'training', 'ai_search', 'user_fetch', 'seo_search', 'ai_other', 'scraper' ), 'allow' ),
			'overrides'     => new \stdClass(),
			'block_spoofed' => false,
			'enforce'       => true,
		);
		$this->assert_contract( 'request-rules-save', $body );
		$this->assert_refused( 'request-rules-save', array_merge( $body, array( 'overrides' => array() ) ) );
	}

	public function test_unknown_schema_is_refused() {
		$this->expectException( AssertionFailedError::class );
		$this->assert_contract( 'nothing', array() );
	}
}
