<?php
/**
 * Daily counters of visitors sent by AI companies.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

use Crawlward\Data\Rollup;
use Crawlward\Logging\EventRow;
use Crawlward\Referrals\Counter;
use WP_UnitTestCase;

class ReferralCounterTest extends WP_UnitTestCase {

	use Tables;

	/** 2026-12-12 07:30:00 UTC: still 11 December in Los Angeles. */
	private $now;

	public function set_up() {
		parent::set_up();
		$this->tables_set_up();
		$this->now = strtotime( '2026-12-12 07:30:00 UTC' );
		update_option( 'timezone_string', 'UTC' );
	}

	public function tear_down() {
		global $wpdb;
		$wpdb->hide_errors();
		update_option( 'timezone_string', '' );
		$this->tables_tear_down();
		parent::tear_down();
	}

	/** [ 'operator path' => visits ], plus the day when asked. */
	private function visits() {
		global $wpdb;
		$out = array();
		foreach ( $wpdb->get_results( 'SELECT * FROM ' . $this->table( 'daily_referral' ) . ' WHERE visits > 0 ORDER BY operator_id, path', ARRAY_A ) as $row ) {
			$out[ $row['day'] . ' ' . $row['operator_id'] . ' ' . $row['path'] ] = (int) $row['visits'];
		}
		return $out;
	}

	public function test_first_and_second_visit() {
		$this->assertTrue( Counter::add( 'openai', '/a', $this->now ) );
		$this->assertSame( array( '2026-12-12 openai /a' => 1 ), $this->visits() );
		$this->assertTrue( Counter::add( 'openai', '/a', $this->now ) );
		$this->assertSame( array( '2026-12-12 openai /a' => 2 ), $this->visits() );
	}

	public function test_site_local_day() {
		update_option( 'timezone_string', 'America/Los_Angeles' );
		Counter::add( 'openai', '/a', $this->now );
		$this->assertSame( array( '2026-12-11 openai /a' => 1 ), $this->visits() );
	}

	public function test_same_key_as_crawled_path() {
		global $wpdb;
		$this->insert_event(
			array(
				'ts'   => '2026-12-12 07:00:00',
				'path' => EventRow::path( '/caf%c3%a9/' ), // As WordPress writes its links.
			)
		);
		Rollup::run( $this->now );
		Counter::add( 'openai', EventRow::path( '/caf%C3%A9/?utm_source=x' ), $this->now );
		$crawled = $wpdb->get_var( 'SELECT HEX(path_hash) FROM ' . $this->table( 'daily_page' ) );
		$this->assertNotEmpty( $crawled );
		$this->assertSame( $crawled, $wpdb->get_var( 'SELECT HEX(path_hash) FROM ' . $this->table( 'daily_referral' ) ) );
	}

	public function test_paths_differing_in_case_stay_apart() {
		Counter::add( 'openai', '/About', $this->now );
		Counter::add( 'openai', '/about', $this->now );
		$this->assertCount( 2, $this->visits() );
	}

	public function test_row_cap() {
		global $wpdb;
		$rows = array();
		for ( $i = 0; $i < Counter::MAX_ROWS; $i++ ) {
			$rows[] = "('2026-12-12','openai',UNHEX(MD5('/p{$i}')),'/p{$i}',0)";
		}
		$wpdb->query( 'INSERT INTO ' . $this->table( 'daily_referral' ) . ' (day,operator_id,path_hash,path,visits) VALUES ' . implode( ',', $rows ) );
		Counter::add( 'openai', '/new1', $this->now );
		Counter::add( 'openai', '/new2', $this->now );
		Counter::add( 'openai', '/p7', $this->now );
		Counter::add( 'perplexity', '/new1', $this->now );
		$this->assertSame(
			array(
				'2026-12-12 openai '     => 2,
				'2026-12-12 openai /p7'  => 1,
				'2026-12-12 perplexity ' => 1,
			),
			$this->visits()
		);
		Counter::add( 'openai', '/new1', $this->now + DAY_IN_SECONDS );
		$this->assertSame( 1, $this->visits()['2026-12-13 openai /new1'] );
	}

	public function test_write_failure_returns_false() {
		global $wpdb;
		$wpdb->query( 'DROP TABLE ' . $this->table( 'daily_referral' ) );
		$wpdb->show_errors();
		ob_start();
		$ok = Counter::add( 'openai', '/a', $this->now );
		$this->assertSame( '', ob_get_clean() );
		$this->assertFalse( $ok );
		$this->assertTrue( $wpdb->show_errors ); // Restored.
	}
}
