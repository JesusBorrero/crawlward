<?php
/**
 * The usage report gathers its facts from the site.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

use Crawlward\Cache\SelfTest;
use Crawlward\Options;
use Crawlward\Ping\Payload;
use Crawlward\Policy\Policy;

class PingPayloadCollectTest extends RestCase {

	const ID = '3f1c2b8e-9a4d-4e6f-8b7a-1c2d3e4f5a6b';

	/** One day of one bot in the totals. */
	private function day( $day, $verified, $unverifiable = 0, $spoofed = 0, $bot = 'gptbot' ) {
		global $wpdb;
		$wpdb->insert(
			$this->table( 'daily_bot' ),
			array(
				'day'          => $day,
				'bot_id'       => $bot,
				'operator_id'  => 'openai',
				'category'     => 'training',
				'verified'     => $verified,
				'unverifiable' => $unverifiable,
				'spoofed'      => $spoofed,
				'blocked'      => $spoofed,
			)
		);
	}

	private function collect() {
		return Payload::collect( $this->now, self::ID );
	}

	public function test_counts_the_last_seven_complete_days() {
		// TODAY is 2026-12-12 (UTC site): the days counted are 12-05 … 12-11.
		$this->day( '2026-12-05', 40, 10 );
		$this->day( '2026-12-11', 30, 0, 20 );
		$this->day( '2026-12-12', 500 ); // Today: not complete.
		$this->day( '2026-12-04', 500 ); // Eight days ago.
		$this->assertSame( '1-100', $this->collect()['bot_hits_bucket'] );
		$this->day( '2026-12-08', 1, 0, 0, 'claudebot' );
		$this->assertSame( '100-1k', $this->collect()['bot_hits_bucket'] );
	}

	public function test_no_visits() {
		$this->assertSame( '0', $this->collect()['bot_hits_bucket'] );
	}

	public function test_reports_the_rules_and_blocking() {
		$policy               = Policy::preset( 'strict' );
		$policy['customized'] = true;
		update_option( Options::POLICY, $policy );
		$this->assertTrue( Options::update_settings( array( 'enforce' => false ) ) );
		$payload = $this->collect();
		$this->assertSame( 'strict', $payload['preset'] );
		$this->assertTrue( $payload['policy_customized'] );
		$this->assertFalse( $payload['blocking'] );
		$this->assertTrue( Options::update_settings( array( 'enforce' => true ) ) );
		$this->assertTrue( $this->collect()['blocking'] );
	}

	public function test_reports_the_cache_check_and_versions() {
		update_option( SelfTest::OPTION, array( 'result' => 'cached' ), false );
		$matcher = get_option( Options::MATCHER );
		$payload = $this->collect();
		$this->assertSame( 'cached', $payload['coverage'] );
		$this->assertSame( $matcher['registry_version'], $payload['registry_version'] );
		$this->assertSame( CRAWLWARD_VERSION, $payload['plugin_version'] );
		$this->assertSame( get_bloginfo( 'version' ), $payload['wp_version'] );
		$this->assertSame( PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . '.' . PHP_RELEASE_VERSION, $payload['php_version'] );
		$this->assertSame( self::ID, $payload['install_id'] );
		$this->assert_contract( 'ping', $payload );
	}

	public function test_unknown_bot_list() {
		delete_option( Options::MATCHER );
		$this->assertSame( 'unknown', $this->collect()['registry_version'] );
	}

	public function test_unreadable_totals_give_nothing() {
		$repair = $this->break_table( 'daily_bot' );
		try {
			$this->assertNull( $this->collect() );
		} finally {
			$repair();
		}
	}
}
