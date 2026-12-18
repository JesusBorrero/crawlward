<?php
/**
 * Numbers on the Overview, Operators, Bots and Pages screens.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

use Crawlward\Data\Days;
use Crawlward\Data\Rollup;
use Crawlward\Options;
use Crawlward\Policy\Policy;
use Crawlward\Policy\Writer;
use Crawlward\Referrals\Dismissals;

class RestStatsTest extends RestCase {

	const SCREENS = array( 'overview', 'operators', 'bots', 'pages' );

	public function set_up() {
		parent::set_up();
		update_option( Options::REFERRALS_SINCE, '2026-01-01', false );
		update_option(
			Options::REFERRAL_CHECK,
			array(
				'result' => 'ok',
				'time'   => $this->now,
				'broken' => null,
			),
			false
		);
		$this->updated( $this->now );
	}

	/** Totals as if last built at a given time, so that rows put in by hand stay. */
	private function updated( $time ) {
		update_option(
			Options::ROLLUP_STATUS,
			array(
				'finished'  => $time,
				'attempted' => $this->now,
			),
			false
		);
	}

	private static function day( $ago ) {
		return Days::add( self::TODAY, -$ago );
	}

	private function bot( $ago, $id, $operator, $category, array $counts ) {
		global $wpdb;
		$wpdb->insert(
			$this->table( 'daily_bot' ),
			array_merge(
				array(
					'day'          => self::day( $ago ),
					'bot_id'       => $id,
					'operator_id'  => $operator,
					'category'     => $category,
					'verified'     => 0,
					'unverifiable' => 0,
					'spoofed'      => 0,
					'blocked'      => 0,
					'delivered'    => 0,
				),
				$counts
			)
		);
	}

	private function page( $path, $category, $reads, $ago = 0 ) {
		global $wpdb;
		$wpdb->insert(
			$this->table( 'daily_page' ),
			array(
				'day'       => self::day( $ago ),
				'path_hash' => md5( $path, true ),
				'path'      => $path,
				'category'  => $category,
				'crawls'    => $reads,
			)
		);
	}

	private function visitors( $operator, $path, $visits, $ago = 0 ) {
		global $wpdb;
		$wpdb->insert(
			$this->table( 'daily_referral' ),
			array(
				'day'         => self::day( $ago ),
				'operator_id' => $operator,
				'path_hash'   => md5( $path, true ),
				'path'        => $path,
				'visits'      => $visits,
			)
		);
	}

	private function fill() {
		$this->bot(
			1,
			'gptbot',
			'openai',
			'training',
			array(
				'verified'     => 5,
				'unverifiable' => 3,
				'spoofed'      => 2,
				'blocked'      => 1,
				'delivered'    => 6,
			)
		);
		$this->bot(
			1,
			'googlebot',
			'google',
			'seo_search',
			array(
				'verified'  => 7,
				'delivered' => 7,
			)
		);
		$this->bot( 2, 'duckduckbot', 'duckduckgo', 'seo_search', array( 'verified' => 4 ) );
		$this->bot( 2, 'gone-bot', 'gone-company', 'scraper', array( 'unverifiable' => 1 ) );
		$this->visitors( 'openai', '/a/', 2, 1 );
		$this->visitors( 'openai', '', 9, 1 );
		$this->page( '/a/', 'training', 4, 1 );
		$this->page( '/a/', 'ai_search', 2, 1 );
		$this->page( '/a/', 'seo_search', 50, 1 );
		$this->page( '/b/', 'scraper', 1, 1 );
	}

	/** Enough reads of OpenAI's training bot to suggest blocking it. */
	private function make_suggestion() {
		$this->bot( 20, 'gptbot', 'openai', 'training', array( 'delivered' => 500 ) );
	}

	private function screen( $name, array $query = array() ) {
		return $this->ok( $name, $this->get( '/' . $name, $query ) );
	}

	private static function by_id( array $rows, $key = 'id' ) {
		return array_column( $rows, null, $key );
	}

	public function test_empty_site() {
		foreach ( self::SCREENS as $name ) {
			$data = $this->screen( $name );
			$this->assertNull( $data['meta']['data_since'] );
		}
		$this->assertSame( array(), $this->ok( 'bot', $this->get( '/bots/gptbot' ) )['series'] );
	}

	public function test_meta() {
		$this->fill();
		foreach ( self::SCREENS as $name ) {
			$this->assertSame(
				array(
					'period'      => array(
						'from' => '2026-11-13',
						'to'   => self::TODAY,
						'days' => 30,
					),
					'updated_at'  => $this->now,
					'data_since'  => self::day( 2 ),
					'counting'    => 'working',
					'enforcement' => array(
						'on'            => false,
						'dormant_rules' => false,
						'allows_all'    => false,
					),
				),
				$this->screen( $name, array( 'days' => '30' ) )['meta']
			);
		}
		$this->assertSame( '2026-12-06', $this->screen( 'bots' )['meta']['period']['from'] );
	}

	public function test_bad_days() {
		foreach ( array( '/overview', '/operators', '/bots', '/bots/gptbot', '/pages' ) as $path ) {
			$this->assert_error( 400, 'crawlward_invalid_input', $this->get( $path, array( 'days' => '14' ) ) );
		}
	}

	public function test_totals() {
		$this->fill();
		$this->bot( 7, 'gptbot', 'openai', 'training', array( 'verified' => 100 ) );
		$this->assertSame(
			array(
				'ai_visits'       => 9,
				'ai_verified'     => 5,
				'ai_unverifiable' => 4,
				'ai_read'         => 6,
				'search_visits'   => 11,
				'fake'            => 2,
				'blocked'         => 1,
			),
			$this->screen( 'overview' )['totals']
		);
	}

	public function test_turned_away() {
		$this->assertNull( $this->screen( 'overview' )['turned_away'] );
		$this->bot( 1, 'gptbot', 'openai', 'training', array( 'blocked' => 8 ) );
		$this->bot( 2, 'bytespider', 'bytedance', 'training', array( 'blocked' => 1 ) );
		$this->bot( 10, 'bytespider', 'bytedance', 'training', array( 'blocked' => 90 ) );
		$this->assertSame(
			array(
				'type'  => 'company',
				'share' => 'most',
				'name'  => 'OpenAI',
				'count' => 8,
			),
			$this->screen( 'overview' )['turned_away']
		);
		$this->assertSame( 'ByteDance', $this->screen( 'overview', array( 'days' => '30' ) )['turned_away']['name'] );
	}

	public function test_turned_away_names_nobody_when_every_checked_bot_looks_fake() {
		for ( $i = 0; $i < 10; $i++ ) {
			$this->insert_event(
				array(
					'ts'           => self::TODAY . ' 17:00:00',
					'verification' => 2,
					'action'       => 1,
				)
			);
		}
		delete_option( Options::ROLLUP_STATUS );
		$data = $this->screen( 'overview' );
		$this->assertContains( 'only_fakes', array_column( $data['warnings'], 'code' ) );
		$this->assertSame( 10, $data['totals']['blocked'] );
		$this->assertNull( $data['turned_away'] );
	}

	public function test_overview_lists_five_companies() {
		foreach ( array( 'openai', 'google', 'anthropic', 'meta', 'amazon', 'apple' ) as $i => $operator ) {
			$this->bot( 0, 'bot-' . $i, $operator, 'training', array( 'delivered' => 10 - $i ) );
		}
		$data = $this->screen( 'overview' );
		$this->assertSame( array( 'openai', 'google', 'anthropic', 'meta', 'amazon' ), array_column( $data['operators'], 'operator_id' ) );
		$this->assertSame( 'unknown', $data['coverage']['result'] );
	}

	public function test_opening_refreshes() {
		$this->insert_event( array( 'ts' => self::TODAY . ' 17:00:00' ) );
		foreach ( array( '/overview', '/operators', '/bots', '/bots/gptbot', '/pages' ) as $path ) {
			delete_option( Options::ROLLUP_STATUS );
			$this->assertSame( $this->now, $this->get( $path )->get_data()['meta']['updated_at'], $path );
		}
		$this->assertSame( 1, $this->screen( 'overview' )['totals']['ai_visits'] );
	}

	public function test_failed_refresh_shows_older_numbers() {
		$this->fill();
		update_option( Options::ROLLUP_STATUS, array( 'finished' => $this->now - 5000 ), false );
		$repair = $this->break_table( 'events' );
		Rollup::refresh( $this->now );
		$repair();
		$data = $this->screen( 'overview' );
		$this->assertSame( $this->now - 5000, $data['meta']['updated_at'] );
		$this->assertSame( 9, $data['totals']['ai_visits'] );
	}

	public function test_operators() {
		$this->fill();
		$this->bot( 1, 'some-bot', 'unknown', 'ai_other', array( 'verified' => 1 ) );
		$data = $this->screen( 'operators' );
		$rows = self::by_id( $data['operators'], 'operator_id' );
		$this->assertSame( 'openai', $data['operators'][0]['operator_id'] );

		$openai = $rows['openai'];
		$this->assertSame( array( 8, 0, 2, 1 ), array( $openai['ai_visits'], $openai['search_visits'], $openai['fake'], $openai['blocked'] ) );
		$this->assertSame( 'mixed', $openai['policy'] );
		$this->assertSame( 'ratio', $openai['ratio']['state'] );
		$this->assertSame( 11, $openai['ratio']['visits'] );
		$this->assertSame( 8, self::by_id( $openai['bots'] )['gptbot']['visits'] );
		$this->assertSame( 0, self::by_id( $openai['bots'] )['oai-searchbot']['visits'] );
		$this->assertFalse( $openai['grouped'] );

		$this->assertNull( $rows['duckduckgo']['ratio'] );
		$this->assertSame( 4, $rows['duckduckgo']['search_visits'] );
		$this->assertTrue( $rows['unknown']['grouped'] );
		$this->assertSame( 'gone-company', $rows['gone-company']['name'] );
		$this->assertSame( 'gone-bot', $rows['gone-company']['bots'][0]['name'] );
		$this->assertArrayNotHasKey( 'anthropic', $rows );
	}

	public function test_operator_bots_say_what_they_are() {
		$this->fill();
		$rows   = self::by_id( $this->screen( 'operators' )['operators'], 'operator_id' );
		$google = self::by_id( $rows['google']['bots'] );
		$this->assertSame( array( true, true ), array( $google['google-extended']['robots_only'], $google['google-extended']['in_registry'] ) );
		$this->assertFalse( $google['googlebot']['robots_only'] );
		$gone = $rows['gone-company']['bots'][0];
		$this->assertSame( array( false, false ), array( $gone['robots_only'], $gone['in_registry'] ) );
	}

	public function test_company_with_only_visitors() {
		$this->visitors( 'perplexity', '/a/', 3 );
		$rows = self::by_id( $this->screen( 'operators' )['operators'], 'operator_id' );
		$this->assertSame( 3, $rows['perplexity']['ratio']['visits'] );
		$this->assertSame( 0, $rows['perplexity']['ai_visits'] );
	}

	public function test_bots() {
		$this->fill();
		$data = $this->screen( 'bots' )['bots'];
		$this->assertCount( count( get_option( Options::REGISTRY_INDEX )['bots'] ), $data, 'All but our own test bot, and one that left the list.' );
		$this->assertSame( array( 'gptbot', 'googlebot', 'duckduckbot', 'gone-bot' ), array_column( array_slice( $data, 0, 4 ), 'id' ) );
		$rows = self::by_id( $data );
		$this->assertEquals(
			array(
				'id'            => 'gptbot',
				'name'          => 'GPTBot',
				'operator_id'   => 'openai',
				'operator_name' => 'OpenAI',
				'category'      => 'training',
				'docs_url'      => 'https://platform.openai.com/docs/bots',
				'in_registry'   => true,
				'robots_only'   => false,
				'verifiable'    => true,
				'verified'      => 5,
				'unverifiable'  => 3,
				'fake'          => 2,
				'blocked'       => 1,
				'read'          => 6,
				'rule'          => array(
					'action'   => 'block',
					'reason'   => 'category',
					'override' => null,
				),
			),
			$rows['gptbot']
		);
		$this->assertFalse( $rows['gone-bot']['in_registry'] );
		$this->assertSame( 0, $rows['ccbot']['verified'] );
	}

	public function test_series() {
		$this->fill();
		$data   = $this->ok( 'bot', $this->get( '/bots/gptbot' ) );
		$counts = array_column( $data['series'], 'counts', 'day' );
		$this->assertSame( array( self::day( 2 ), self::day( 1 ), self::day( 0 ) ), array_keys( $counts ) );
		$this->assertSame(
			array(
				'verified'     => 5,
				'unverifiable' => 3,
				'fake'         => 2,
				'blocked'      => 1,
				'read'         => 6,
			),
			$counts[ self::day( 1 ) ]
		);
		$this->assertSame( 0, $counts[ self::day( 0 ) ]['verified'] );
		$this->assertSame( 5, $data['bot']['verified'] );
	}

	public function test_series_has_no_zeros_for_days_not_covered() {
		$this->fill();
		$this->updated( $this->now - DAY_IN_SECONDS );
		$counts = array_column( $this->ok( 'bot', $this->get( '/bots/ccbot' ) )['series'], 'counts', 'day' );
		$this->assertSame( 0, $counts[ self::day( 1 ) ]['verified'] );
		$this->assertNull( $counts[ self::day( 0 ) ] );
	}

	public function test_bot_that_left_the_registry() {
		$this->bot( 60, 'gone-bot', 'gone-company', 'scraper', array( 'unverifiable' => 1 ) );
		$data = $this->ok( 'bot', $this->get( '/bots/gone-bot' ) );
		$this->assertFalse( $data['bot']['in_registry'] );
		$this->assertSame( 'gone-company', $data['bot']['operator_id'] );
		$this->assertSame( 0, $data['bot']['unverifiable'], 'None in this period.' );
		$this->assertCount( 7, $data['series'] );
		$this->assert_error( 404, 'crawlward_unknown_bot', $this->get( '/bots/nobody' ) );
	}

	public function test_pages() {
		$this->fill();
		$data = $this->screen( 'pages' );
		$this->assertSame(
			array(
				'path'        => '/a/',
				'label'       => '/a/',
				'url'         => home_url( '/a/' ),
				'reads'       => 6,
				'visits'      => 2,
				'by_category' => array(
					'training'   => 4,
					'ai_search'  => 2,
					'user_fetch' => 0,
					'ai_other'   => 0,
					'scraper'    => 0,
				),
			),
			$data['pages'][0]
		);
		$this->assertSame( 0, $data['pages'][1]['visits'] );
		$this->assertSame( array( '/a/' ), array_column( $data['visited'], 'path' ) );
		$this->assertSame( self::TODAY, $data['report_period']['to'] );
	}

	public function test_page_visits_not_counted() {
		$this->bot( 0, 'gptbot', 'openai', 'training', array() );
		$this->page( '/a/', 'training', 4 );
		$this->page( '/b/', 'training', 3 );
		$this->visitors( 'openai', '/a/', 2, 10 );
		update_option( Options::REFERRAL_CHECK, array( 'result' => 'no_script' ), false );
		$data = $this->screen( 'pages', array( 'days' => 30 ) );
		$this->assertSame( 'broken', $data['meta']['counting'] );
		$this->assertSame( array( 2, null ), array_column( $data['pages'], 'visits' ) );

		$this->settings( array( 'referral_tracking' => false ) );
		$data = $this->screen( 'pages', array( 'days' => 30 ) );
		$this->assertSame( array( null, null ), array_column( $data['pages'], 'visits' ) );
		$this->assertSame( array(), $data['visited'] );
	}

	public function test_page_labels() {
		$this->bot( 0, 'gptbot', 'openai', 'training', array() );
		$labels = array(
			'/caf%C3%A9'    => '/café',
			'/%FF'          => '/%FF',
			'/%00'          => '/%00',
			'/%E2%80%AEgpj' => '/%E2%80%AEgpj',
			'/a%20b'        => '/a b',
		);
		foreach ( array_keys( $labels ) as $path ) {
			$this->page( $path, 'training', 1 );
		}
		$pages = self::by_id( $this->screen( 'pages' )['pages'], 'path' );
		foreach ( $labels as $path => $label ) {
			$this->assertSame( $label, $pages[ $path ]['label'] );
			$this->assertSame( home_url() . $path, $pages[ $path ]['url'] );
		}
	}

	public function test_page_url_in_subdirectory() {
		$this->bot( 0, 'gptbot', 'openai', 'training', array() );
		add_filter(
			'home_url',
			function () {
				return 'https://example.org:8443/blog';
			}
		);
		$this->page( '/blog/a/', 'training', 1 );
		$this->assertSame( 'https://example.org:8443/blog/a/', $this->screen( 'pages' )['pages'][0]['url'] );
	}

	public function test_failed_read_is_500() {
		$this->fill();
		foreach ( array(
			'/overview'    => 'daily_referral',
			'/operators'   => 'daily_referral',
			'/bots'        => 'daily_bot',
			'/bots/gptbot' => 'daily_bot',
			'/pages'       => 'daily_page',
		) as $path => $table ) {
			$repair = $this->break_table( $table );
			$answer = $this->get( $path );
			$repair();
			$this->assert_error( 500, 'crawlward_database', $answer );
		}
	}

	public function test_without_registry() {
		$this->fill();
		$this->assertTrue( $this->screen( 'operators' )['bot_list'] );
		delete_option( Options::REGISTRY_INDEX );
		$this->assertFalse( $this->screen( 'operators' )['bot_list'] );
		foreach ( self::SCREENS as $name ) {
			$this->screen( $name );
		}
		$this->assertCount( 4, $this->screen( 'bots' )['bots'] );
	}

	public function test_suggestion() {
		$this->make_suggestion();
		foreach ( array( 'overview', 'operators' ) as $name ) {
			$suggestions = $this->screen( $name )['suggestions'];
			$this->assertSame( array( 'openai' ), array_column( $suggestions, 'operator_id' ) );
			$this->assertSame(
				array(
					array(
						'id'   => 'gptbot',
						'name' => 'GPTBot',
					),
				),
				$suggestions[0]['block']
			);
			$this->assertContains( 'oai-searchbot', array_column( $suggestions[0]['keep'], 'id' ) );
		}
	}

	public function test_dismissed_for_90_days() {
		$this->make_suggestion();
		foreach ( array(
			89 => array(),
			91 => array( 'openai' ),
		) as $ago => $shown ) {
			update_option( Options::DISMISSED, array( 'openai' => $this->now - $ago * DAY_IN_SECONDS ) );
			$this->assertSame( $shown, array_column( $this->screen( 'overview' )['suggestions'], 'operator_id' ) );
		}
	}

	public function test_dismissals_forget_old_ones() {
		update_option(
			Options::DISMISSED,
			array(
				'old'    => $this->now - 91 * DAY_IN_SECONDS,
				'recent' => $this->now - 5,
				'bad'    => 'x',
			)
		);
		$this->assertTrue( Dismissals::add( 'openai', $this->now ) );
		$this->assertSame( array( 'openai', 'recent' ), Dismissals::active( $this->now ) );
		$this->assertSame( array( 'openai', 'recent' ), array_keys( get_option( Options::DISMISSED ) ) );
		update_option( Options::DISMISSED, 'x' );
		$this->assertSame( array(), Dismissals::active( $this->now ) );
	}

	public function test_keep_under_dormant_rules() {
		$this->make_suggestion();
		$policy                            = Policy::preset( 'open' );
		$policy['categories']['ai_search'] = 'block';
		Writer::save( $policy, true, array() );
		Writer::pause();
		$suggestion = $this->screen( 'overview' )['suggestions'][0];
		$this->assertSame( 'openai', $suggestion['operator_id'] );
		$keep = array_column( $suggestion['keep'], 'id' );
		$this->assertNotContains( 'oai-searchbot', $keep );
		$this->assertContains( 'chatgpt-user', $keep );
	}

	public function test_company_label_ignores_bots_that_left_the_registry() {
		$this->bot( 1, 'gone-bot', 'openai', 'training', array( 'unverifiable' => 1 ) );
		$this->bot( 1, 'old-bot', 'gone-company', 'training', array( 'unverifiable' => 1 ) );
		$policy              = Policy::preset( 'strict' );
		$policy['overrides'] = array( 'gone-bot' => 'allow' );
		foreach ( get_option( Options::REGISTRY_INDEX )['bots'] as $id => $bot ) {
			if ( 'openai' === $bot['operator'] ) {
				$policy['overrides'][ $id ] = 'block';
			}
		}
		Writer::save( $policy, true, array() );
		$rows = self::by_id( $this->screen( 'operators' )['operators'], 'operator_id' );
		$this->assertSame( 'blocked', $rows['openai']['policy'] );
		$this->assertContains( 'gone-bot', array_column( $rows['openai']['bots'], 'id' ) );
		$this->assertSame( 'blocked', $rows['gone-company']['policy'], 'Only bots we have seen are left to go by.' );
	}
}
