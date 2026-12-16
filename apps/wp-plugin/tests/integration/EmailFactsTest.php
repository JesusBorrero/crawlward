<?php
/**
 * What the weekly email reads.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

use Crawlward\Data\Retention;
use Crawlward\Data\Rollup;
use Crawlward\Email\Facts;
use Crawlward\Options;

class EmailFactsTest extends RestCase {

	const MONDAY = '2026-12-14 08:00:00 UTC';

	private function day( $day, $bot, array $more = array() ) {
		global $wpdb;
		$wpdb->insert(
			$this->table( 'daily_bot' ),
			$more + array(
				'day'         => $day,
				'bot_id'      => $bot,
				'operator_id' => 'openai',
				'category'    => 'training',
				'verified'    => 1,
				'delivered'   => 1,
			)
		);
	}

	private function collect( $active_since = '2026-01-01', $compare = true, $now = self::MONDAY ) {
		return Facts::collect( '2026-12-07', '2026-12-13', $active_since, strtotime( $now ), $compare );
	}

	public function test_period_and_before() {
		$this->day( '2026-12-01', 'gptbot' );
		$this->day( '2026-12-08', 'gptbot' );
		$this->day( '2026-12-10', 'oai-searchbot' );

		$facts = $this->collect();
		$this->assertTrue( $facts['readable'] );
		$this->assertSame( array( '2026-12-07', '2026-12-13', false ), array( $facts['from'], $facts['to'], $facts['partial'] ) );
		$this->assertSame( array( 'gptbot', 'oai-searchbot' ), array_column( $facts['bots'], 'bot_id' ) );
		$this->assertSame( array( 'gptbot' ), array_column( $facts['bots_before'], 'bot_id' ) );
		$this->assertSame( array(), $facts['visits_before'] );
		$this->assertSame( array( 'oai-searchbot' ), $facts['new_bots'] );

		$facts = $this->collect( '2026-12-09' );
		$this->assertSame( array( '2026-12-09', true ), array( $facts['from'], $facts['partial'] ) );
		$this->assertSame( array( 'oai-searchbot' ), array_column( $facts['bots'], 'bot_id' ), 'one period for every number' );
		$this->assertNull( $facts['bots_before'] );
		$this->assertNull( $facts['visits_before'] );
		$this->assertSame( array(), $facts['new_bots'] );

		$this->assertNotNull( $this->collect( '2026-11-30' )['bots_before'] );
		$this->assertNull( $this->collect( '2026-12-01' )['bots_before'] );
		$this->assertNull( $this->collect( '2026-01-01', false )['bots_before'] );
	}

	public function test_first_week_has_no_new_bots() {
		$this->day( '2026-12-08', 'gptbot' );
		$this->assertSame( array(), $this->collect()['new_bots'] );
	}

	public function test_unreadable() {
		$repair = $this->break_table( 'daily_page' );
		$this->assertFalse( $this->collect()['readable'] );
		$repair();
		update_option(
			Options::ROLLUP_STATUS,
			array(
				'finished'  => strtotime( '2026-12-13 12:00:00 UTC' ),
				'attempted' => strtotime( self::MONDAY ) - 10,
			)
		);
		$this->assertFalse( $this->collect()['readable'], 'the totals miss Sunday afternoon' );
		update_option( Options::ROLLUP_STATUS, array() );
		$this->assertTrue( $this->collect()['readable'] );
	}

	public function test_today_included() {
		$now = strtotime( '2026-12-12 18:00:00 UTC' );
		$this->insert_event( array( 'ts' => '2026-12-12 17:59:00' ) );
		$facts = Facts::collect( '2026-12-06', '2026-12-12', '2026-12-12', $now, false );
		$this->assertTrue( $facts['readable'] );
		$this->assertSame( 1, $facts['bots'][0]['delivered'] );
	}

	public function test_page_skips_search_and_other() {
		global $wpdb;
		foreach ( array(
			array( '/search', 'seo_search', 50 ),
			array( '', 'training', 40 ),
			array( '/guide', 'training', 5 ),
			array( '/guide', 'ai_search', 4 ),
			array( '/b', 'training', 8 ),
		) as list( $path, $category, $crawls ) ) {
			$wpdb->insert(
				$this->table( 'daily_page' ),
				array(
					'day'       => '2026-12-08',
					'path_hash' => md5( $path, true ),
					'path'      => $path,
					'category'  => $category,
					'crawls'    => $crawls,
				)
			);
		}
		$this->assertSame(
			array(
				'path'   => '/guide',
				'crawls' => 9,
			),
			$this->collect()['page']
		);
	}

	public function test_seven_day_retention_keeps_monday() {
		$this->settings( array( 'retention_days' => 7 ) );
		$this->insert_event( array( 'ts' => '2026-12-07 06:00:00' ) );
		Rollup::run( strtotime( '2026-12-08 09:00:00 UTC' ) );
		Retention::purge( strtotime( self::MONDAY ) );
		$this->assertSame( array(), $this->events() );
		$this->assertSame( 1, $this->collect()['bots'][0]['delivered'] );
	}

	public function test_nothing_ever() {
		$facts = $this->collect();
		$this->assertFalse( $facts['ever'] );
		$this->assertNull( $facts['page'] );
		$this->assertSame( array( 'counting_unconfirmed' ), array_values( array_intersect( array( 'counting_unconfirmed' ), array_column( $facts['warnings'], 'code' ) ) ) );
	}
}
