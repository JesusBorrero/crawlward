<?php
/**
 * CSV files.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

use Crawlward\Data\Csv;
use Crawlward\Options;
use WP_REST_Request;

class RestExportTest extends RestCase {

	const BOM = "\xEF\xBB\xBF";

	public function set_up() {
		parent::set_up();
		update_option( Options::ROLLUP_STATUS, array( 'finished' => $this->now ), false );
	}

	public function tear_down() {
		Csv::$batch = 5000;
		parent::tear_down();
	}

	private function insert( $table, array $row ) {
		global $wpdb;
		if ( isset( $row['path'] ) ) {
			$row['path_hash'] = md5( $row['path'], true );
		}
		$wpdb->insert( $this->table( $table ), $row );
	}

	private function bot( $day, $id, $visits = 1, $operator = 'openai' ) {
		$this->insert(
			'daily_bot',
			array(
				'day'          => $day,
				'bot_id'       => $id,
				'operator_id'  => $operator,
				'category'     => 'training',
				'verified'     => $visits,
				'unverifiable' => 2,
				'spoofed'      => 3,
				'blocked'      => 4,
				'delivered'    => 5,
			)
		);
	}

	private function request( $file, array $query = array(), $method = 'GET' ) {
		$request = new WP_REST_Request( $method, '/crawlward/v1/export/' . $file );
		$request->set_query_params( $query );
		$response = rest_do_request( $request );
		ob_start();
		$served = apply_filters( 'rest_pre_serve_request', false, $response, $request, rest_get_server() );
		return array( $response, $served, ob_get_clean() );
	}

	/** Lines of a file that was sent, without the byte-order mark. */
	private function lines( $file, array $query = array() ) {
		list( $response, $served, $body ) = $this->request( $file, $query );
		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$this->assertTrue( $served );
		$this->assertStringStartsWith( self::BOM, $body );
		$this->assertStringEndsWith( "\r\n", $body );
		return explode( "\r\n", substr( $body, 3, -2 ) );
	}

	public function test_bots() {
		$this->bot( '2026-12-10', 'gptbot', 10 );
		$this->bot( '2026-12-11', 'gone-bot', 1, 'gone' );
		$this->assertSame(
			array(
				'day,bot_id,bot,company_id,company,category,verified,unverifiable,fake,blocked,pages_read',
				'2026-12-10,gptbot,GPTBot,openai,OpenAI,training,10,2,3,4,5',
				'2026-12-11,gone-bot,gone-bot,gone,gone,training,1,2,3,4,5',
			),
			$this->lines( 'bots' )
		);
	}

	public function test_pages() {
		foreach ( array(
			array( '/a,b', 'training', 3 ),
			array( '/a,b', 'ai_search', 1 ),
		) as $row ) {
			$this->insert(
				'daily_page',
				array(
					'day'      => '2026-12-10',
					'path'     => $row[0],
					'category' => $row[1],
					'crawls'   => $row[2],
				)
			);
		}
		$this->assertSame( array( 'day,path,category,reads', '2026-12-10,"/a,b",ai_search,1', '2026-12-10,"/a,b",training,3' ), $this->lines( 'pages' ) );
	}

	public function test_visitors() {
		foreach ( array(
			array( 'openai', '' ),
			array( 'perplexity', '/a/' ),
		) as $row ) {
			$this->insert(
				'daily_referral',
				array(
					'day'         => '2026-12-10',
					'operator_id' => $row[0],
					'path'        => $row[1],
					'visits'      => 2,
				)
			);
		}
		$this->assertSame( array( 'day,company_id,company,path,visitors', '2026-12-10,openai,OpenAI,(other pages),2', '2026-12-10,perplexity,Perplexity,/a/,2' ), $this->lines( 'visitors' ) );
	}

	public function test_batches() {
		Csv::$batch = 2;
		$expected   = array();
		foreach ( array( '2026-12-10', '2026-12-11' ) as $day ) {
			foreach ( array( 'a', 'b', 'c', 'd', 'e' ) as $name ) {
				$this->bot( $day, $name );
				$expected[] = $day . $name;
				foreach ( array( 'ai_search', 'training' ) as $category ) {
					$this->insert(
						'daily_page',
						array(
							'day'      => $day,
							'path'     => '/' . $name,
							'category' => $category,
							'crawls'   => 1,
						)
					);
				}
				foreach ( array( 'openai', 'perplexity' ) as $operator ) {
					$this->insert(
						'daily_referral',
						array(
							'day'         => $day,
							'operator_id' => $operator,
							'path'        => '/' . $name,
							'visits'      => 1,
						)
					);
				}
			}
		}
		$got = array();
		foreach ( array_slice( $this->lines( 'bots' ), 1 ) as $line ) {
			$got[] = implode( '', array_slice( explode( ',', $line ), 0, 2 ) );
		}
		$this->assertSame( $expected, $got );
		foreach ( array( 'pages', 'visitors' ) as $file ) {
			$lines = array_slice( $this->lines( $file ), 1 );
			$this->assertCount( 20, $lines );
			$this->assertCount( 20, array_unique( $lines ) );
		}
	}

	public function test_dates() {
		foreach ( array( '2026-12-01', '2026-12-05', '2026-12-10' ) as $day ) {
			$this->bot( $day, 'gptbot' );
		}
		$days = function ( array $query ) {
			return array_map(
				function ( $line ) {
					return substr( $line, 0, 10 );
				},
				array_slice( $this->lines( 'bots', $query ), 1 )
			);
		};
		$this->assertSame( array( '2026-12-01', '2026-12-05', '2026-12-10' ), $days( array() ) );
		$this->assertSame( array( '2026-12-05', '2026-12-10' ), $days( array( 'from' => '2026-12-05' ) ) );
		$this->assertSame(
			array( '2026-12-05' ),
			$days(
				array(
					'from' => '2026-12-02',
					'to'   => '2026-12-05',
				)
			)
		);
		$this->assertSame( array(), $days( array( 'to' => '2026-11-01' ) ) );
		foreach ( array(
			array( 'from' => '2026-02-30' ),
			array( 'to' => 'today' ),
			array( 'to' => '' ),
			array(
				'from' => '2026-12-05',
				'to'   => '2026-12-04',
			),
		) as $query ) {
			$this->assert_error( 400, 'crawlward_invalid_input', $this->request( 'bots', $query )[0] );
		}
	}

	public function test_empty() {
		foreach ( array( 'bots', 'pages', 'visitors' ) as $file ) {
			$this->assertCount( 1, $this->lines( $file ) );
		}
	}

	public function test_headers_and_name() {
		$this->bot( '2026-12-10', 'gptbot' );
		$headers = $this->request( 'bots' )[0]->get_headers();
		$this->assertSame( 'text/csv; charset=utf-8', $headers['Content-Type'] );
		$this->assertSame( 'attachment; filename="crawlward-bots-2026-12-10-2026-12-12.csv"', $headers['Content-Disposition'] );
	}

	public function test_head_sends_no_body() {
		list( , $served, $body ) = $this->request( 'bots', array(), 'HEAD' );
		$this->assertTrue( $served );
		$this->assertSame( '', $body );
	}

	public function test_other_answers_are_left_alone() {
		$request = new WP_REST_Request( 'GET', '/crawlward/v1/settings' );
		$this->assertFalse( apply_filters( 'rest_pre_serve_request', false, rest_do_request( $request ), $request, rest_get_server() ) );
	}

	public function test_failure_in_second_batch() {
		Csv::$batch = 2;
		foreach ( array( 'a', 'b', 'c' ) as $id ) {
			$this->bot( '2026-12-10', $id );
		}
		$table  = $this->table( 'daily_bot' );
		$reads  = 0;
		$filter = function ( $query ) use ( $table, &$reads ) {
			return false !== strpos( $query, "FROM {$table}" ) && false !== strpos( $query, 'LIMIT' ) && 2 === ++$reads ? 'SELECT broken' : $query;
		};
		global $wpdb;
		$show = $wpdb->suppress_errors();
		add_filter( 'query', $filter );
		list( $response, $served, $body ) = $this->request( 'bots' );
		remove_filter( 'query', $filter );
		$wpdb->suppress_errors( $show );
		$this->assertSame( 2, $reads );
		$this->assert_error( 500, 'crawlward_database', $response );
		$this->assertFalse( $served );
		$this->assertSame( '', $body );
	}

	public function test_refreshes_first() {
		delete_option( Options::ROLLUP_STATUS );
		$this->insert_event( array( 'ts' => self::TODAY . ' 17:00:00' ) );
		$this->assertCount( 2, $this->lines( 'bots' ) );
	}

	public function test_editor_is_refused() {
		wp_set_current_user( self::$editor );
		list( $response, $served, $body ) = $this->request( 'bots' );
		$this->assertSame( 403, $response->get_status() );
		$this->assertFalse( $served );
		$this->assertSame( '', $body );
	}

	public function test_upper_case_name() {
		$this->bot( self::TODAY, 'gptbot' );
		list( $response, $served, $file ) = $this->request( 'BOTS' );
		$this->assertSame( 200, $response->get_status() );
		$this->assertTrue( $served );
		$this->assertStringContainsString( 'gptbot', $file );
		$this->assertStringContainsString( 'crawlward-bots-', $response->get_headers()['Content-Disposition'] );
	}
}
