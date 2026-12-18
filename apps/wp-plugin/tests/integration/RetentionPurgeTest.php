<?php
/**
 * Daily purge of raw events older than the retention setting.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

use Crawlward\Data\Retention;
use Crawlward\Options;
use WP_UnitTestCase;

class RetentionPurgeTest extends WP_UnitTestCase {

	use Tables;

	private $now;

	public function set_up() {
		parent::set_up();
		$this->tables_set_up();
		$this->now = strtotime( '2026-12-12 18:00:00 UTC' );
	}

	public function tear_down() {
		$this->tables_tear_down();
		parent::tear_down();
	}

	private function retention( $days ) {
		update_option( Options::SETTINGS, array_merge( Options::settings(), array( 'retention_days' => $days ) ) );
	}

	private function event_days_ago( $days, $path = '/a' ) {
		$this->insert_event(
			array(
				'ts'   => gmdate( 'Y-m-d H:i:s', $this->now - $days * DAY_IN_SECONDS ),
				'path' => $path,
			)
		);
	}

	public function test_deletes_oldest_rows_first() {
		$seen = array();
		$spy  = function ( $query ) use ( &$seen ) {
			if ( 0 === stripos( ltrim( $query ), 'DELETE' ) ) {
				$seen[] = $query;
			}
			return $query;
		};
		add_filter( 'query', $spy );
		$this->event_days_ago( 40, '/old' );
		Retention::purge( $this->now );
		remove_filter( 'query', $spy );
		$this->assertNotEmpty( $seen );
		$this->assertMatchesRegularExpression( '/ORDER BY ts\b.*LIMIT/s', $seen[0] );
	}

	public function test_purges_older_than_retention() {
		$this->retention( 7 );
		$this->event_days_ago( 8, '/old' );
		$this->event_days_ago( 6, '/new' );
		$this->assertSame( 1, Retention::purge( $this->now ) );
		$this->assertSame( array( '/new' ), wp_list_pluck( $this->events(), 'path' ) );
	}

	public function test_clamp_applies() {
		$this->retention( 1 );
		$this->event_days_ago( 3 );
		$this->assertSame( 0, Retention::purge( $this->now ) );
		$this->assertCount( 1, $this->events() );
	}

	public function test_batches_loop() {
		$this->retention( 7 );
		for ( $i = 0; $i < 12; $i++ ) {
			$this->event_days_ago( 10 );
		}
		$this->assertSame( 12, Retention::purge( $this->now, 5 ) );
		$this->assertSame( array(), $this->events() );
	}

	public function test_constants() {
		$this->assertSame( array( 5000, 200 ), array( Retention::BATCH, Retention::MAX_BATCHES ) );
	}

	public function test_daily_tables_untouched() {
		global $wpdb;
		$this->retention( 7 );
		$wpdb->insert(
			$this->table( 'daily_bot' ),
			array(
				'day'         => '2020-01-01',
				'bot_id'      => 'gptbot',
				'operator_id' => 'openai',
				'category'    => 'training',
				'verified'    => 1,
			)
		);
		Retention::purge( $this->now );
		$this->assertSame( '1', $wpdb->get_var( 'SELECT COUNT(*) FROM ' . $this->table( 'daily_bot' ) ) );
	}
}
