<?php
/**
 * Hourly rollup of events into daily_bot and daily_page.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

use Crawlward\Data\Rollup;
use Crawlward\Options;
use WP_UnitTestCase;

class RollupTest extends WP_UnitTestCase {

	use Tables;

	/** 2026-12-12 18:00:00 UTC. */
	private $now;

	private $saved_tz;

	public function set_up() {
		parent::set_up();
		$this->tables_set_up();
		$this->now      = strtotime( '2026-12-12 18:00:00 UTC' );
		$this->saved_tz = array( get_option( 'timezone_string' ), get_option( 'gmt_offset' ) );
		update_option( 'timezone_string', 'UTC' );
		update_option( 'gmt_offset', 0 );
	}

	public function tear_down() {
		// The rollup commits the suite's transaction, so restore what the tests changed.
		update_option( 'timezone_string', $this->saved_tz[0] );
		update_option( 'gmt_offset', $this->saved_tz[1] );
		$this->tables_tear_down();
		parent::tear_down();
	}

	private function rows( $short, $order ) {
		global $wpdb;
		return $wpdb->get_results( 'SELECT * FROM ' . $this->table( $short ) . ' ORDER BY ' . $order, ARRAY_A );
	}

	private function bot_row( $day, $bot ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . $this->table( 'daily_bot' ) . ' WHERE day = %s AND bot_id = %s', $day, $bot ), ARRAY_A );
	}

	private function days_in_daily_bot() {
		global $wpdb;
		return $wpdb->get_col( 'SELECT DISTINCT day FROM ' . $this->table( 'daily_bot' ) . ' ORDER BY day' );
	}

	public function test_daily_bot_counts() {
		$ts = array( 'ts' => '2026-12-12 10:00:00' );
		for ( $i = 0; $i < 3; $i++ ) {
			$this->insert_event( $ts );
		}
		$this->insert_event( $ts + array( 'verification' => 0 ) );
		$this->insert_event( $ts + array( 'verification' => 2 ) );
		$this->insert_event(
			$ts + array(
				'verification' => 2,
				'action'       => 1,
			)
		);
		$this->insert_event(
			$ts + array(
				'bot_id'      => 'googlebot',
				'operator_id' => 'google',
				'category'    => 'seo_search',
			)
		);
		$this->assertTrue( Rollup::run( $this->now ) );
		$this->assertSame(
			array(
				'day'          => '2026-12-12',
				'bot_id'       => 'gptbot',
				'operator_id'  => 'openai',
				'category'     => 'training',
				'verified'     => '3',
				'unverifiable' => '1',
				'spoofed'      => '2',
				'blocked'      => '1',
				'delivered'    => '4',
				'fake_blocked' => '1',
			),
			$this->bot_row( '2026-12-12', 'gptbot' )
		);
		$this->assertSame( '1', $this->bot_row( '2026-12-12', 'googlebot' )['verified'] );
	}

	public function test_idempotent() {
		$this->insert_event( array( 'ts' => '2026-12-12 10:00:00' ) );
		$this->insert_event(
			array(
				'ts'   => '2026-12-11 10:00:00',
				'path' => '/b',
			)
		);
		Rollup::run( $this->now );
		$bot  = $this->rows( 'daily_bot', 'day, bot_id' );
		$page = $this->rows( 'daily_page', 'day, path_hash, category' );
		Rollup::run( $this->now );
		$this->assertSame( $bot, $this->rows( 'daily_bot', 'day, bot_id' ) );
		$this->assertSame( $page, $this->rows( 'daily_page', 'day, path_hash, category' ) );
		$this->assertCount( 2, $bot );
	}

	/** Eight visits, two of them pages the bot really got. */
	private function mixed_visits() {
		$ts = array( 'ts' => '2026-12-12 10:00:00' );
		foreach (
			array(
				array( 'path' => '/a' ),
				array(
					'path'   => '/b',
					'status' => 204,
				),
				array( 'action' => 1 ),
				array( 'verification' => 2 ),
				array( 'status' => 404 ),
				array( 'status' => 301 ),
				array( 'status' => 0 ),
				array( 'path' => '/robots.txt' ),
			) as $visit
		) {
			$this->insert_event( $ts + $visit );
		}
	}

	public function test_fake_blocked() {
		foreach ( array( array( 1, 0, 1 ), array( 1, 1, 2 ), array( 2, 0, 1 ), array( 2, 1, 3 ) ) as list( $verification, $action, $times ) ) {
			for ( $i = 0; $i < $times; $i++ ) {
				$this->insert_event(
					array(
						'ts'           => '2026-12-12 10:00:00',
						'verification' => $verification,
						'action'       => $action,
					)
				);
			}
		}
		Rollup::run( $this->now );
		$row = $this->bot_row( '2026-12-12', 'gptbot' );
		$this->assertSame( array( '5', '3', '4' ), array( $row['blocked'], $row['fake_blocked'], $row['spoofed'] ) );
	}

	public function test_delivered_counts_only_read_pages() {
		$this->mixed_visits();
		Rollup::run( $this->now );
		$row = $this->bot_row( '2026-12-12', 'gptbot' );
		$this->assertSame( '2', $row['delivered'] );
		$this->assertSame( 8, $row['verified'] + $row['unverifiable'] + $row['spoofed'] );
	}

	public function test_delivered_matches_daily_page() {
		global $wpdb;
		$this->mixed_visits();
		Rollup::run( $this->now );
		$this->assertSame( array( '/a', '/b' ), $wpdb->get_col( 'SELECT path FROM ' . $this->table( 'daily_page' ) . ' ORDER BY path' ) );
		$this->assertSame(
			$wpdb->get_var( 'SELECT SUM(crawls) FROM ' . $this->table( 'daily_page' ) ),
			$wpdb->get_var( 'SELECT SUM(delivered) FROM ' . $this->table( 'daily_bot' ) )
		);
	}

	public function test_daily_page_only_delivered() {
		$ts = array( 'ts' => '2026-12-12 10:00:00' );
		$this->insert_event(
			$ts + array(
				'path'   => '/blocked',
				'action' => 1,
			)
		);
		$this->insert_event(
			$ts + array(
				'path'         => '/spoofed',
				'verification' => 2,
			)
		);
		foreach ( array( 404, 301, 304, 0 ) as $status ) {
			$this->insert_event(
				$ts + array(
					'path'   => '/s' . $status,
					'status' => $status,
				)
			);
		}
		$this->insert_event(
			$ts + array(
				'path'         => '/ok',
				'verification' => 0,
			)
		);
		$this->insert_event(
			$ts + array(
				'path'   => '/ok',
				'status' => 206,
			)
		);
		Rollup::run( $this->now );
		$rows = $this->rows( 'daily_page', 'path' );
		$this->assertCount( 1, $rows );
		$this->assertSame( '/ok', $rows[0]['path'] );
		$this->assertSame( '2', $rows[0]['crawls'] );
		$this->assertSame( md5( '/ok', true ), $rows[0]['path_hash'] );
		$this->assertSame( 'training', $rows[0]['category'] );
	}

	public function test_paths_differing_only_in_case_stay_distinct() {
		$this->insert_event(
			array(
				'ts'   => '2026-12-12 10:00:00',
				'path' => '/About',
			)
		);
		$this->insert_event(
			array(
				'ts'   => '2026-12-12 10:00:00',
				'path' => '/about',
			)
		);
		Rollup::run( $this->now );
		$this->assertCount( 2, $this->rows( 'daily_page', 'path_hash' ) );
	}

	public function test_top_500() {
		global $wpdb;
		$values = array();
		for ( $n = 0; $n < 600; $n++ ) {
			$hits = $n < 100 ? 2 : 1;
			for ( $h = 0; $h < $hits; $h++ ) {
				$values[] = $wpdb->prepare( "('2026-12-12 10:00:00','gptbot','openai','training',1,0,%s,200)", '/p' . $n );
			}
		}
		$wpdb->query( 'INSERT INTO ' . $this->table( 'events' ) . ' (ts,bot_id,operator_id,category,verification,action,path,status) VALUES ' . implode( ',', $values ) );
		Rollup::run( $this->now );
		$paths = wp_list_pluck( $this->rows( 'daily_page', 'path' ), 'path' );
		$this->assertCount( Rollup::TOP_PAGES, $paths );
		$this->assertSame( 500, Rollup::TOP_PAGES );
		for ( $n = 0; $n < 100; $n++ ) {
			$this->assertContains( '/p' . $n, $paths );
		}
	}

	public function test_events_bucket_by_site_timezone() {
		update_option( 'timezone_string', 'America/Los_Angeles' );
		$this->insert_event( array( 'ts' => '2026-12-12 07:30:00' ) );
		Rollup::run( $this->now );
		$this->assertSame( array( '2026-12-11' ), $this->days_in_daily_bot() );
	}

	public function test_fixed_offset_timezone() {
		update_option( 'timezone_string', '' );
		update_option( 'gmt_offset', 5.5 );
		$this->insert_event( array( 'ts' => '2026-12-11 19:00:00' ) );
		Rollup::run( $this->now );
		$this->assertSame( array( '2026-12-12' ), $this->days_in_daily_bot() );
	}

	public function test_late_yesterday_event_picked_up() {
		$this->insert_event( array( 'ts' => '2026-12-12 20:00:00' ) );
		Rollup::run( strtotime( '2026-12-12 23:30:00 UTC' ) );
		$this->insert_event( array( 'ts' => '2026-12-12 23:50:00' ) );
		Rollup::run( strtotime( '2026-12-13 00:30:00 UTC' ) );
		$this->assertSame( '2', $this->bot_row( '2026-12-12', 'gptbot' )['verified'] );
		// Written after the first run past midnight: yesterday is rebuilt on every run.
		$this->insert_event( array( 'ts' => '2026-12-12 23:59:59' ) );
		Rollup::run( strtotime( '2026-12-13 01:30:00 UTC' ) );
		$this->assertSame( '3', $this->bot_row( '2026-12-12', 'gptbot' )['verified'] );
	}

	public function test_catch_up_missed_days() {
		update_option( Options::ROLLUP_LAST_DAY, '2026-12-05', false );
		for ( $d = 6; $d <= 12; $d++ ) {
			$this->insert_event( array( 'ts' => sprintf( '2026-12-%02d 10:00:00', $d ) ) );
		}
		Rollup::run( $this->now );
		$this->assertCount( 7, $this->days_in_daily_bot() );
		$this->assertSame( '2026-12-11', get_option( Options::ROLLUP_LAST_DAY ) );
	}

	public function test_catch_up_floored_at_retention() {
		update_option( Options::SETTINGS, array_merge( Options::settings(), array( 'retention_days' => 7 ) ) );
		update_option( Options::ROLLUP_LAST_DAY, '2026-11-01', false );
		foreach ( array( '04', '05', '06' ) as $d ) {
			$this->insert_event( array( 'ts' => "2026-12-{$d} 10:00:00" ) );
		}
		Rollup::run( $this->now );
		$this->assertSame( array( '2026-12-06' ), $this->days_in_daily_bot() );
	}

	public function test_garbage_last_day_falls_back_to_yesterday() {
		update_option( Options::ROLLUP_LAST_DAY, 'nonsense', false );
		$this->insert_event( array( 'ts' => '2026-12-05 10:00:00' ) );
		$this->insert_event( array( 'ts' => '2026-12-11 10:00:00' ) );
		Rollup::run( $this->now );
		$this->assertSame( array( '2026-12-11' ), $this->days_in_daily_bot() );
	}

	public function test_recategorised_bot_gives_one_row() {
		$this->insert_event( array( 'ts' => '2026-12-12 10:00:00' ) );
		$this->insert_event(
			array(
				'ts'       => '2026-12-12 11:00:00',
				'category' => 'ai_other',
			)
		);
		Rollup::run( $this->now );
		$this->assertCount( 1, $this->rows( 'daily_bot', 'bot_id' ) );
		$this->assertSame( '2', $this->bot_row( '2026-12-12', 'gptbot' )['verified'] );
	}

	public function test_lock_held_is_noop() {
		global $wpdb;
		$this->insert_event( array( 'ts' => '2026-12-12 10:00:00' ) );
		$other = self::second_connection();
		$name  = $other->real_escape_string( Rollup::lock_name( DB_NAME, $wpdb->prefix ) );
		$this->assertSame( '1', (string) $other->query( "SELECT GET_LOCK('{$name}', 0)" )->fetch_row()[0] );
		try {
			$this->assertFalse( Rollup::run( $this->now ) );
			$this->assertSame( array(), $this->rows( 'daily_bot', 'day' ) );
		} finally {
			$other->query( "SELECT RELEASE_LOCK('{$name}')" );
			$other->close();
		}
		$this->assertTrue( Rollup::run( $this->now ) );
		$this->assertCount( 1, $this->rows( 'daily_bot', 'day' ) );
	}

	private function visit_now() {
		$this->insert_event( array( 'ts' => '2026-12-12 17:59:00' ) );
	}

	private function visit_yesterday() {
		$this->insert_event( array( 'ts' => '2026-12-11 12:00:00' ) );
	}

	public function test_refresh_does_not_wait_while_there_is_no_data() {
		Rollup::refresh( $this->now );
		$this->visit_now();
		Rollup::refresh( $this->now + 10 );
		$this->assertSame( '1', $this->bot_row( '2026-12-12', 'gptbot' )['verified'] );
		$this->assertSame( $this->now + 10, Rollup::updated_at() );
	}

	public function test_failed_refresh_without_data_still_waits() {
		Rollup::run( $this->now - 1000 );
		$repair = $this->break_table( 'events' );
		Rollup::refresh( $this->now );
		$repair();
		$this->visit_now();
		Rollup::refresh( $this->now + 10 );
		$this->assertNull( $this->bot_row( '2026-12-12', 'gptbot' ) );
		Rollup::refresh( $this->now + 301 );
		$this->assertNotNull( $this->bot_row( '2026-12-12', 'gptbot' ) );
	}

	public function test_refresh_waits_300_seconds() {
		$this->visit_yesterday();
		$this->assertNull( Rollup::updated_at() );
		Rollup::refresh( $this->now );
		$this->assertSame( $this->now, Rollup::updated_at() );
		$this->visit_now();
		Rollup::refresh( $this->now + 300 );
		$this->assertNull( $this->bot_row( '2026-12-12', 'gptbot' ) );
		$this->assertSame( $this->now, Rollup::updated_at() );
		Rollup::refresh( $this->now + 301 );
		$this->assertSame( '1', $this->bot_row( '2026-12-12', 'gptbot' )['verified'] );
		$this->assertSame( $this->now + 301, Rollup::updated_at() );
	}

	public function test_refresh_when_the_stored_time_is_in_the_future() {
		Rollup::run( $this->now + DAY_IN_SECONDS );
		$this->visit_now();
		Rollup::refresh( $this->now );
		$this->assertSame( $this->now, Rollup::updated_at() );
		$this->assertNotNull( $this->bot_row( '2026-12-12', 'gptbot' ) );
	}

	public function test_damaged_status_counts_as_never() {
		update_option( Options::ROLLUP_STATUS, 'x' );
		$this->assertNull( Rollup::updated_at() );
		Rollup::refresh( $this->now );
		$this->assertSame( $this->now, Rollup::updated_at() );
	}

	public function test_cron_run_counts() {
		$this->visit_yesterday();
		Rollup::run( $this->now );
		$this->assertSame( $this->now, Rollup::updated_at() );
		$this->visit_now();
		Rollup::refresh( $this->now + 10 );
		$this->assertNull( $this->bot_row( '2026-12-12', 'gptbot' ) );
	}

	public function test_failed_refresh_is_not_repeated() {
		Rollup::run( $this->now - 1000 );
		$repair = $this->break_table( 'events' );
		Rollup::refresh( $this->now );
		$repair();
		$this->assertSame( $this->now - 1000, Rollup::updated_at() );

		$this->visit_now();
		Rollup::refresh( $this->now + 300 );
		$this->assertNull( $this->bot_row( '2026-12-12', 'gptbot' ) );
		Rollup::refresh( $this->now + 301 );
		$this->assertNotNull( $this->bot_row( '2026-12-12', 'gptbot' ) );
	}

	public function test_refresh_while_locked() {
		global $wpdb;
		Rollup::run( $this->now - 1000 );
		$other = self::second_connection();
		$lock  = Rollup::lock_name( DB_NAME, $wpdb->prefix );
		$other->query( "SELECT GET_LOCK( '{$lock}', 0 )" );
		Rollup::refresh( $this->now );
		$this->assertSame( $this->now - 1000, Rollup::updated_at() );
		$other->query( "SELECT RELEASE_LOCK( '{$lock}' )" );
		$other->close();
		Rollup::refresh( $this->now + 1 );
		$this->assertSame( $this->now + 1, Rollup::updated_at() );
	}
}
