<?php
/**
 * What the dashboard and the weekly email read.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

use Crawlward\Data\Days;
use Crawlward\Data\Rollup;
use Crawlward\Options;
use Crawlward\Policy\Policy;
use Crawlward\Referrals\Counter;
use Crawlward\Referrals\Report;
use Crawlward\Referrals\Tracking;
use Crawlward\Registry\Store;
use WP_UnitTestCase;

class ReferralReportTest extends WP_UnitTestCase {

	use Tables;

	const TODAY = '2026-12-12';

	/** 2026-12-12 20:00 in Los Angeles, already the 13th in UTC. */
	private $now;

	public function set_up() {
		parent::set_up();
		$this->tables_set_up();
		Store::install( Store::bundled( CRAWLWARD_DIR . 'data/registry.snapshot.json' ) );
		update_option( 'timezone_string', 'America/Los_Angeles' );
		$this->now = strtotime( '2026-12-13 04:00:00 UTC' );
		$this->settings( array( 'enforce' => true ) );
		update_option( Options::POLICY, Policy::preset( 'open' ) );
		update_option( Options::REFERRAL_CHECK, array( 'result' => 'ok' ) );
	}

	public function tear_down() {
		update_option( 'timezone_string', '' ); // The rollup commits the suite's transaction.
		$this->tables_tear_down();
		parent::tear_down();
	}

	private function settings( array $settings ) {
		update_option( Options::SETTINGS, array_merge( Options::settings(), $settings ) );
	}

	private static function day( $ago ) {
		return Days::add( self::TODAY, -$ago );
	}

	/** Pages read by a bot on a day. */
	private function crawled( $ago, $delivered, $bot = 'gptbot', $operator = 'openai', $category = 'training' ) {
		global $wpdb;
		$wpdb->insert(
			$this->table( 'daily_bot' ),
			array(
				'day'         => self::day( $ago ),
				'bot_id'      => $bot,
				'operator_id' => $operator,
				'category'    => $category,
				'verified'    => $delivered,
				'delivered'   => $delivered,
			)
		);
		$this->assertSame( '', $wpdb->last_error );
	}

	private function visited( $ago, $times = 1, $path = '/a', $operator = 'openai' ) {
		for ( $i = 0; $i < $times; $i++ ) {
			$this->assertTrue( Counter::add( $operator, $path, $this->now - $ago * DAY_IN_SECONDS ) );
		}
	}

	private function page( $ago, $path, $crawls, $category = 'training' ) {
		global $wpdb;
		$wpdb->insert(
			$this->table( 'daily_page' ),
			array(
				'day'       => self::day( $ago ),
				'path_hash' => md5( $path, true ),
				'path'      => $path,
				'category'  => $category,
				'crawls'    => $crawls,
			)
		);
		$this->assertSame( '', $wpdb->last_error );
	}

	private function openai( $days = 7 ) {
		$rows = array_column( Report::operators( $days, $this->now )['operators'], null, 'operator_id' );
		return isset( $rows['openai'] ) ? array( $rows['openai']['read'], $rows['openai']['visits'] ) : null;
	}

	public function test_window_7_days() {
		foreach ( array( 0, 6, 7 ) as $ago ) {
			$this->crawled( $ago, 10 );
			$this->visited( $ago );
		}
		$report = Report::operators( 7, $this->now );
		$this->assertSame( array( self::day( 6 ), self::TODAY, 'working' ), array( $report['from'], $report['to'], $report['status'] ) );
		$this->assertSame( array( 20, 2 ), $this->openai() );
		$this->assertSame( array( 30, 3 ), $this->openai( 30 ) );
	}

	public function test_window_starts_at_since() {
		foreach ( array( 1, 2, 3 ) as $ago ) {
			$this->crawled( $ago, 10 );
			$this->visited( $ago );
		}
		Tracking::restart( self::day( 2 ) );
		$this->assertSame( self::day( 2 ), Report::operators( 7, $this->now )['from'] );
		$this->assertSame( array( 20, 2 ), $this->openai() );
		Tracking::restart( self::day( -1 ) ); // The site's timezone moved west since.
		$report = Report::operators( 7, $this->now );
		$this->assertSame( array( self::TODAY, self::TODAY, array() ), array( $report['from'], $report['to'], $report['operators'] ) );
	}

	public function test_operators_end_to_end() {
		foreach ( array( '/a', '/b', '/robots.txt' ) as $path ) {
			$this->insert_event(
				array(
					'ts'   => gmdate( 'Y-m-d H:i:s', $this->now ),
					'path' => $path,
				)
			);
		}
		$this->insert_event(
			array(
				'ts'     => gmdate( 'Y-m-d H:i:s', $this->now ),
				'action' => 1,
				'status' => 403,
			)
		);
		Rollup::run( $this->now );
		$this->visited( 0 );
		$this->assertSame(
			array(
				array(
					'operator_id'     => 'openai',
					'name'            => 'OpenAI',
					'read'            => 2,
					'blocked'         => 1,
					'visits'          => 1,
					'ratio'           => 2.0,
					'state'           => 'ratio',
					'search_excluded' => false,
					'since'           => null,
				),
			),
			array_map(
				function ( $row ) {
					$row['ratio'] = (float) $row['ratio'];
					return $row;
				},
				Report::operators( 7, $this->now )['operators']
			)
		);
	}

	public function test_pages() {
		$this->page( 0, '/a', 5 );
		$this->page( 1, '/a', 5, 'ai_search' );
		$this->page( 0, '/b', 8 );
		$this->page( 0, '/b', 90, 'seo_search' );
		$this->page( 7, '/old', 99 );
		$this->visited( 0, 2, '/a' );
		$this->visited( 1, 1, '/a', 'perplexity' );
		$this->visited( 7, 1, '/a' );
		$this->visited( 0, 1, '' );
		$pages = array(
			array(
				'path'   => '/a',
				'reads'  => 10,
				'visits' => 3,
			),
			array(
				'path'   => '/b',
				'reads'  => 8,
				'visits' => 0,
			),
		);
		$this->assertSame(
			array(
				'from'   => self::day( 6 ),
				'to'     => self::TODAY,
				'status' => 'working',
				'pages'  => $pages,
			),
			Report::pages( 7, $this->now )
		);
		$this->assertSame( array( $pages[0] ), Report::pages( 7, $this->now, 1 )['pages'] );
		Tracking::restart( self::TODAY );
		$this->assertSame( array( '/b', '/a' ), array_column( Report::pages( 7, $this->now )['pages'], 'path' ) );
	}

	public function test_suggestions_use_30_days() {
		$this->crawled( 30, 1000 );
		$this->crawled( 29, 49 );
		$this->assertSame( array(), Report::suggestions( $this->now ) );
		$this->crawled( 28, 1 );
		$suggestions = Report::suggestions( $this->now );
		$this->assertCount( 1, $suggestions );
		$this->assertSame( array( 'openai', 'no_visitors', 50, array( 'gptbot' ) ), array( $suggestions[0]['operator_id'], $suggestions[0]['reason'], $suggestions[0]['read'], $suggestions[0]['block'] ) );
	}

	public function test_covered_days() {
		$this->crawled( 6, 500 );
		$this->assertSame( array(), Report::suggestions( $this->now ) );
		$this->crawled( 7, 1 );
		$this->assertCount( 1, Report::suggestions( $this->now ) );
		$this->crawled( 2, 500 );
		Tracking::restart( self::day( 3 ) );
		$this->assertSame( array(), Report::suggestions( $this->now ) );
	}

	private function suggested_period( $operator ) {
		$suggestions = array_column( Report::suggestions( $this->now ), null, 'operator_id' );
		return $suggestions[ $operator ]['period'];
	}

	public function test_suggestion_period() {
		$this->install_with_bytedance_source( '2099.01.01' );
		$this->crawled( 10, 900 );
		$this->crawled( 1, 900, 'bytespider', 'bytedance' );
		$this->assertSame(
			array(
				'from' => self::day( 10 ),
				'to'   => self::TODAY,
			),
			$this->suggested_period( 'openai' ),
			'The first day with data.'
		);
		$this->crawled( 45, 1 );
		$this->assertSame( self::day( 29 ), $this->suggested_period( 'openai' )['from'] );
		update_option( Options::REFERRAL_OPERATORS_SINCE, array( 'bytedance' => self::day( 8 ) ) );
		$this->assertSame( self::day( 8 ), $this->suggested_period( 'bytedance' )['from'] );
		$this->assertSame( self::day( 29 ), $this->suggested_period( 'openai' )['from'] );
		Tracking::restart( self::day( 12 ) );
		$this->assertSame( self::day( 12 ), $this->suggested_period( 'openai' )['from'] );
		$this->assertFalse( Report::suggestions( $this->now )[0]['search_excluded'] );
	}

	public function test_suggestion_respects_enforce_and_policy() {
		$this->crawled( 8, 500 );
		update_option( Options::POLICY, Policy::preset( 'balanced' ) );
		$this->assertSame( array(), Report::suggestions( $this->now ) );
		$this->settings( array( 'enforce' => false ) );
		$this->assertCount( 1, Report::suggestions( $this->now ) );
		$this->settings( array( 'enforce' => true ) );
		update_option( Options::POLICY, 'corrupt' ); // Works as Open.
		$this->assertCount( 1, Report::suggestions( $this->now ) );
	}

	public function test_no_suggestion_while_counting_is_not_working() {
		$this->crawled( 8, 500 );
		update_option( Options::REFERRAL_CHECK, array( 'result' => 'no_script' ) );
		$this->assertSame( array(), Report::suggestions( $this->now ) );
		$this->assertSame( 'broken', Report::operators( 7, $this->now )['status'] );
	}

	/** Registry where ByteDance's visitors can be recognised, as a later registry update may bring. */
	private function install_with_bytedance_source( $version ) {
		$registry            = Store::bundled( CRAWLWARD_DIR . 'data/registry.snapshot.json' );
		$registry['version'] = $version;
		foreach ( $registry['operators'] as $i => $operator ) {
			if ( 'bytedance' === $operator['id'] ) {
				$registry['operators'][ $i ]['referral_domains'] = array( 'doubao.com' );
			}
		}
		Store::install( $registry, 'downloaded' );
	}

	private function bytedance( $days = 30 ) {
		$rows = array_column( Report::operators( $days, $this->now )['operators'], null, 'operator_id' );
		return isset( $rows['bytedance'] ) ? $rows['bytedance'] : null;
	}

	public function test_first_install_dates_no_company() {
		$this->assertFalse( get_option( Options::REFERRAL_OPERATORS_SINCE ) );
	}

	public function test_company_recognised_later_starts_that_day() {
		$today = Days::today( time(), wp_timezone() );
		$this->install_with_bytedance_source( '2099.01.01' );
		$this->assertSame( array( 'bytedance' => $today ), get_option( Options::REFERRAL_OPERATORS_SINCE ) );
		update_option( Options::REFERRAL_OPERATORS_SINCE, array( 'bytedance' => '2026-12-01' ) );
		$this->install_with_bytedance_source( '2099.01.02' ); // Already known: keeps its day.
		$this->assertSame( array( 'bytedance' => '2026-12-01' ), get_option( Options::REFERRAL_OPERATORS_SINCE ) );
	}

	public function test_reads_before_a_company_was_recognised_are_left_out() {
		$this->install_with_bytedance_source( '2099.01.01' );
		update_option( Options::REFERRAL_OPERATORS_SINCE, array( 'bytedance' => self::day( 2 ) ) );
		$this->crawled( 10, 900, 'bytespider', 'bytedance' );
		$this->crawled( 10, 900 );
		$this->assertNull( $this->bytedance() );
		$this->crawled( 1, 60, 'bytespider', 'bytedance' );
		$row = $this->bytedance();
		$this->assertSame( array( 60, 0, 'no_visitors', self::day( 2 ) ), array( $row['read'], $row['visits'], $row['state'], $row['since'] ) );
		$this->assertNull( $this->bytedance( 2 )['since'] ); // The whole period is covered.
		$this->assertSame( array( 900, 0 ), $this->openai( 30 ) );
		// 60 pages and nobody sent, but only 2 days of data for this company.
		$this->assertSame( array( 'openai' ), array_column( Report::suggestions( $this->now ), 'operator_id' ) );
		update_option( Options::REFERRAL_OPERATORS_SINCE, array( 'bytedance' => self::day( 7 ) ) );
		$this->assertSame( array( 'openai', 'bytedance' ), array_column( Report::suggestions( $this->now ), 'operator_id' ) );
	}

	public function test_empty_site() {
		delete_option( Options::REGISTRY_INDEX );
		delete_option( Options::MATCHER );
		$this->assertSame( array(), Report::operators( 30, $this->now )['operators'] );
		$this->assertSame( array(), Report::pages( 30, $this->now )['pages'] );
		$this->assertSame( array(), Report::suggestions( $this->now ) );
	}
}
