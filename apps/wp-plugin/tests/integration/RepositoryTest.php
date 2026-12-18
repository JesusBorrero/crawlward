<?php
/**
 * Read queries over daily tables and recent events.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

use Crawlward\Data\Repository;
use WP_UnitTestCase;

class RepositoryTest extends WP_UnitTestCase {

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

	private function bot( $day, $bot, $operator, $v, $u = 0, $s = 0, $b = 0, $d = 0, $f = 0, $category = 'training' ) {
		global $wpdb;
		$wpdb->insert(
			$this->table( 'daily_bot' ),
			array(
				'day'          => $day,
				'bot_id'       => $bot,
				'operator_id'  => $operator,
				'category'     => $category,
				'verified'     => $v,
				'unverifiable' => $u,
				'spoofed'      => $s,
				'blocked'      => $b,
				'delivered'    => $d,
				'fake_blocked' => $f,
			)
		);
	}

	private function page( $day, $path, $category, $crawls ) {
		global $wpdb;
		$wpdb->insert(
			$this->table( 'daily_page' ),
			array(
				'day'       => $day,
				'path_hash' => md5( $path, true ),
				'path'      => $path,
				'category'  => $category,
				'crawls'    => $crawls,
			)
		);
	}

	private function seed_bots() {
		$this->bot( '2026-12-01', 'gptbot', 'openai', 100 );
		$this->bot( '2026-12-10', 'gptbot', 'openai', 2, 1, 0, 1, 2 );
		$this->bot( '2026-12-11', 'gptbot', 'openai', 1, 0, 1, 0, 1, 1 );
		$this->bot( '2026-12-11', 'googlebot', 'google', 6 );
		$this->bot( '2026-12-11', 'oai-searchbot', 'openai', 4 );
	}

	private function event_days_ago( $days, array $overrides ) {
		$this->insert_event( array_merge( array( 'ts' => gmdate( 'Y-m-d H:i:s', $this->now - $days * DAY_IN_SECONDS ) ), $overrides ) );
	}

	public function test_bot_totals() {
		$this->seed_bots();
		$this->assertSame(
			array(
				array(
					'bot_id'       => 'googlebot',
					'operator_id'  => 'google',
					'category'     => 'training',
					'verified'     => 6,
					'unverifiable' => 0,
					'spoofed'      => 0,
					'blocked'      => 0,
					'delivered'    => 0,
					'fake_blocked' => 0,
				),
				array(
					'bot_id'       => 'gptbot',
					'operator_id'  => 'openai',
					'category'     => 'training',
					'verified'     => 3,
					'unverifiable' => 1,
					'spoofed'      => 1,
					'blocked'      => 1,
					'delivered'    => 3,
					'fake_blocked' => 1,
				),
				array(
					'bot_id'       => 'oai-searchbot',
					'operator_id'  => 'openai',
					'category'     => 'training',
					'verified'     => 4,
					'unverifiable' => 0,
					'spoofed'      => 0,
					'blocked'      => 0,
					'delivered'    => 0,
					'fake_blocked' => 0,
				),
			),
			Repository::bot_totals( '2026-12-10', '2026-12-11' )
		);
		$this->assertSame( array(), Repository::bot_totals( '2026-11-01', '2026-11-30' ) );
	}

	public function test_operator_totals() {
		$this->seed_bots();
		$this->assertSame(
			array(
				array(
					'operator_id'  => 'openai',
					'verified'     => 7,
					'unverifiable' => 1,
					'spoofed'      => 1,
					'blocked'      => 1,
					'delivered'    => 3,
					'fake_blocked' => 1,
				),
				array(
					'operator_id'  => 'google',
					'verified'     => 6,
					'unverifiable' => 0,
					'spoofed'      => 0,
					'blocked'      => 0,
					'delivered'    => 0,
					'fake_blocked' => 0,
				),
			),
			Repository::operator_totals( '2026-12-10', '2026-12-11' )
		);
	}

	public function test_bot_series() {
		$this->seed_bots();
		$this->assertSame(
			array(
				array(
					'day'          => '2026-12-10',
					'verified'     => 2,
					'unverifiable' => 1,
					'spoofed'      => 0,
					'blocked'      => 1,
					'delivered'    => 2,
					'fake_blocked' => 0,
				),
				array(
					'day'          => '2026-12-11',
					'verified'     => 1,
					'unverifiable' => 0,
					'spoofed'      => 1,
					'blocked'      => 0,
					'delivered'    => 1,
					'fake_blocked' => 1,
				),
			),
			Repository::bot_series( 'gptbot', '2026-12-10', '2026-12-12' )
		);
		$this->assertSame( array(), Repository::bot_series( 'nobody', '2026-12-10', '2026-12-12' ) );
	}

	public function test_top_pages() {
		$this->page( '2026-12-10', '/a', 'training', 3 );
		$this->page( '2026-12-11', '/a', 'training', 2 );
		$this->page( '2026-12-11', '/a', 'ai_search', 4 );
		$this->page( '2026-12-11', '/b', 'training', 1 );
		$this->page( '2026-12-01', '/c', 'training', 50 );
		$a9 = array(
			'path'   => '/a',
			'crawls' => 9,
		);
		$b1 = array(
			'path'   => '/b',
			'crawls' => 1,
		);
		$this->assertSame( array( $a9, $b1 ), Repository::top_pages( '2026-12-10', '2026-12-11', 10 ) );
		$this->assertSame( array( $a9 ), Repository::top_pages( '2026-12-10', '2026-12-11', 1 ) );
		$this->assertSame(
			array(
				array(
					'path'   => '/a',
					'crawls' => 5,
				),
				$b1,
			),
			Repository::top_pages( '2026-12-10', '2026-12-11', 10, 'training' )
		);
		$this->assertSame( array(), Repository::top_pages( '2026-11-01', '2026-11-02', 10 ) );
	}

	public function test_top_pages_excludes_category() {
		$this->page( '2026-12-11', '/a', 'ai_search', 4 );
		$this->page( '2026-12-11', '/a', 'seo_search', 7 );
		$this->page( '2026-12-11', '/g', 'seo_search', 90 );
		$this->assertSame(
			array(
				array(
					'path'   => '/a',
					'crawls' => 4,
				),
			),
			Repository::top_pages( '2026-12-10', '2026-12-11', 10, null, 'seo_search' )
		);
	}

	public function test_verified_operators_since() {
		$this->event_days_ago( 2, array( 'operator_id' => 'openai' ) );
		$this->event_days_ago(
			8,
			array(
				'operator_id' => 'google',
				'bot_id'      => 'googlebot',
			)
		);
		$this->event_days_ago(
			1,
			array(
				'operator_id'  => 'anthropic',
				'bot_id'       => 'claudebot',
				'verification' => 2,
			)
		);
		$this->event_days_ago(
			3,
			array(
				'operator_id' => 'openai',
				'bot_id'      => 'oai-searchbot',
			)
		);
		$this->assertSame( array( 'openai' ), Repository::verified_operators_since( 7, $this->now ) );
		$this->assertSame( array( 'google', 'openai' ), Repository::verified_operators_since( 9, $this->now ) );
	}

	public function test_now_defaults_to_the_current_time() {
		$this->event_days_ago( 2, array( 'operator_id' => 'openai' ) );
		$this->assertSame( Repository::verified_operators_since( 7, time() ), Repository::verified_operators_since( 7 ) );
		$this->assertSame( Repository::proxy_share( 7, time() ), Repository::proxy_share( 7 ) );
	}

	public function test_last_verified_by_operator() {
		$this->event_days_ago( 1, array( 'operator_id' => 'google' ) );
		$this->insert_event(
			array(
				'operator_id' => 'google',
				'ts'          => gmdate( 'Y-m-d H:i:s', $this->now - 7200 ),
			)
		);
		$this->event_days_ago( 8, array( 'operator_id' => 'openai' ) );
		$this->insert_event(
			array(
				'operator_id'  => 'perplexity',
				'verification' => 2,
				'ts'           => gmdate( 'Y-m-d H:i:s', $this->now - 3600 ),
			)
		);
		$this->assertSame( array( 'google' => $this->now - 7200 ), Repository::last_verified_by_operator( 7, $this->now ) );
	}

	public function test_proxy_share() {
		$this->assertSame(
			array(
				'total'        => 0,
				'behind_proxy' => 0,
			),
			Repository::proxy_share( 7, $this->now )
		);
		$this->event_days_ago( 1, array( 'behind_proxy' => 1 ) );
		$this->event_days_ago( 2, array() );
		$this->event_days_ago( 3, array() );
		$this->event_days_ago( 8, array( 'behind_proxy' => 1 ) );
		$this->assertSame(
			array(
				'total'        => 3,
				'behind_proxy' => 1,
			),
			Repository::proxy_share( 7, $this->now )
		);
	}

	public function test_first_seen_bots() {
		$this->seed_bots();
		$this->bot( '2026-12-10', 'claudebot', 'anthropic', 0, 0, 5 );
		$this->bot( '2026-12-12', 'claudebot', 'anthropic', 0, 1 );
		$this->bot( '2026-12-11', 'bytespider', 'bytedance', 0, 0, 5 );
		$this->bot( '2026-12-11', 'bingbot', 'microsoft', 5, 0, 0, 0, 5, 0, 'seo_search' );
		$this->assertSame( array( 'googlebot', 'oai-searchbot' ), Repository::first_seen_bots( '2026-12-10', '2026-12-11' ), 'no fakes, no search engine' );
		$this->assertSame( array( 'claudebot' ), Repository::first_seen_bots( '2026-12-12', '2026-12-12' ), 'new with its first real visit' );
	}

	public function test_days_with_data() {
		$this->assertSame(
			array(
				'first' => null,
				'last'  => null,
			),
			Repository::days_with_data()
		);
		$this->seed_bots();
		$this->assertSame(
			array(
				'first' => '2026-12-01',
				'last'  => '2026-12-11',
			),
			Repository::days_with_data()
		);
	}

	private function referral( $day, $operator, $path, $visits ) {
		global $wpdb;
		$wpdb->insert(
			$this->table( 'daily_referral' ),
			array(
				'day'         => $day,
				'operator_id' => $operator,
				'path_hash'   => md5( $path, true ),
				'path'        => $path,
				'visits'      => $visits,
			)
		);
	}

	private function seed_referrals() {
		$this->referral( '2026-12-01', 'openai', '/old', 9 );
		$this->referral( '2026-12-10', 'openai', '/a', 2 );
		$this->referral( '2026-12-11', 'openai', '/a', 1 );
		$this->referral( '2026-12-11', 'perplexity', '/a', 1 );
		$this->referral( '2026-12-11', 'openai', '/A', 5 );
		$this->referral( '2026-12-11', 'openai', '', 20 );
	}

	public function test_referral_totals() {
		$this->assertSame( array(), Repository::referral_totals( '2026-12-10', '2026-12-11' ) );
		$this->seed_referrals();
		$this->assertSame(
			array(
				'openai'     => 28,
				'perplexity' => 1,
			),
			Repository::referral_totals( '2026-12-10', '2026-12-11' )
		);
	}

	public function test_page_visits() {
		$this->seed_referrals();
		$this->assertSame(
			array(
				'/a' => 4,
				'/A' => 5,
			),
			Repository::page_visits( '2026-12-10', '2026-12-11', array( '/a', '/A', '/none' ) )
		);
		$this->assertSame( array(), Repository::page_visits( '2026-12-10', '2026-12-11', array() ) );
	}

	public function test_referred_pages() {
		$this->seed_referrals();
		$this->assertSame(
			array(
				array(
					'path'   => '/A',
					'visits' => 5,
				),
				array(
					'path'   => '/a',
					'visits' => 4,
				),
			),
			Repository::referred_pages( '2026-12-10', '2026-12-11', 10 )
		);
		$this->assertCount( 1, Repository::referred_pages( '2026-12-10', '2026-12-11', 1 ) );
	}

	public function test_first_referral_day() {
		$this->assertNull( Repository::first_referral_day( '2026-12-01' ) );
		$this->seed_referrals();
		$this->assertSame( '2026-12-01', Repository::first_referral_day( '2026-12-01' ) );
		$this->assertSame( '2026-12-10', Repository::first_referral_day( '2026-12-02' ) );
		$this->assertNull( Repository::first_referral_day( '2026-12-12' ) );
	}

	public function test_failed_read_is_remembered() {
		$this->seed_bots();
		Repository::forget_failures();
		Repository::bot_totals( '2026-12-01', '2026-12-31' );
		$this->assertFalse( Repository::failed() );

		$repair = $this->break_table( 'daily_bot' );
		$this->assertSame( array(), Repository::bot_totals( '2026-12-01', '2026-12-31' ) );
		$this->assertTrue( Repository::failed() );
		Repository::top_pages( '2026-12-01', '2026-12-31', 5 );
		$this->assertTrue( Repository::failed(), 'A later good read must not hide it.' );
		$repair();
		Repository::forget_failures();
		$this->assertFalse( Repository::failed() );
	}

	public function test_every_read_reports_failure() {
		$repair = array_map( array( $this, 'break_table' ), array( 'events', 'daily_bot', 'daily_page', 'daily_referral' ) );
		$days   = array( '2026-12-01', '2026-12-31' );
		$reads  = array(
			'bot_totals'                => $days,
			'operator_totals'           => $days,
			'bot_series'                => array( 'gptbot', $days[0], $days[1] ),
			'top_pages'                 => array( $days[0], $days[1], 5 ),
			'verified_operators_since'  => array( 7, $this->now ),
			'last_verified_by_operator' => array( 7, $this->now ),
			'verification_by_operator'  => array( 7, $this->now ),
			'proxy_share'               => array( 7, $this->now ),
			'first_seen_bots'           => $days,
			'days_with_data'            => array(),
			'referral_totals'           => $days,
			'page_visits'               => array( $days[0], $days[1], array( '/a' ) ),
			'page_categories'           => array( $days[0], $days[1], array( '/a' ) ),
			'referred_pages'            => array( $days[0], $days[1], 5 ),
			'first_referral_day'        => array( $days[0] ),
		);
		foreach ( $reads as $method => $args ) {
			Repository::forget_failures();
			call_user_func_array( array( Repository::class, $method ), $args );
			$this->assertTrue( Repository::failed(), $method );
		}
		array_map( 'call_user_func', array_reverse( $repair ) );
		Repository::forget_failures();
	}

	public function test_page_categories() {
		$this->page( '2026-12-10', '/a', 'training', 3 );
		$this->page( '2026-12-11', '/a', 'training', 2 );
		$this->page( '2026-12-11', '/a', 'ai_search', 1 );
		$this->page( '2026-12-11', '/a', 'seo_search', 9 );
		$this->page( '2026-12-11', '/b', 'scraper', 4 );
		$this->page( '2026-12-20', '/a', 'training', 7 );
		$this->assertSame(
			array(
				'/a' => array(
					'ai_search' => 1,
					'training'  => 5,
				),
			),
			Repository::page_categories( '2026-12-10', '2026-12-12', array( '/a', '/none' ) )
		);
		$this->assertSame( array(), Repository::page_categories( '2026-12-10', '2026-12-12', array() ) );
	}

	public function test_verification_by_operator() {
		$this->event_days_ago( 1, array() );
		$this->event_days_ago( 2, array() );
		$this->event_days_ago( 1, array( 'verification' => 2 ) );
		$this->event_days_ago( 8, array( 'verification' => 2 ) );
		$google = array( 'operator_id' => 'google' );
		$this->event_days_ago( 1, $google + array( 'verification' => 2 ) );
		$this->event_days_ago( 8, $google );
		$this->assertSame(
			array(
				'google' => array(
					'verified'      => 0,
					'spoofed'       => 1,
					'last_verified' => null,
				),
				'openai' => array(
					'verified'      => 2,
					'spoofed'       => 1,
					'last_verified' => $this->now - DAY_IN_SECONDS,
				),
			),
			Repository::verification_by_operator( 7, $this->now )
		);
	}
}
