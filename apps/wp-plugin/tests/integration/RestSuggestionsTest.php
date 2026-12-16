<?php
/**
 * Accepting and dismissing suggestions.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

use Crawlward\Data\Days;
use Crawlward\Options;
use Crawlward\Policy\Policy;
use Crawlward\Policy\Writer;

class RestSuggestionsTest extends RestCase {

	public function set_up() {
		parent::set_up();
		update_option( Options::REFERRALS_SINCE, '2026-01-01', false );
		update_option( Options::REFERRAL_CHECK, array( 'result' => 'ok' ), false );
		$this->read( 'gptbot', 'openai' );
		$this->read( 'claudebot', 'anthropic' );
	}

	private function read( $bot, $operator ) {
		global $wpdb;
		$wpdb->insert(
			$this->table( 'daily_bot' ),
			array(
				'day'          => Days::add( self::TODAY, -20 ),
				'bot_id'       => $bot,
				'operator_id'  => $operator,
				'category'     => 'training',
				'verified'     => 500,
				'unverifiable' => 0,
				'spoofed'      => 0,
				'blocked'      => 0,
				'delivered'    => 500,
			)
		);
	}

	private static function stored() {
		return array( get_option( Options::POLICY ), get_option( Options::SETTINGS ), get_option( Options::DISMISSED ) );
	}

	/** Bot ids the Overview suggests to block for a company. */
	private function shown( $operator ) {
		$rows = array_column( $this->ok( 'overview', $this->get( '/overview' ) )['suggestions'], null, 'operator_id' );
		return array_column( $rows[ $operator ]['block'], 'id' );
	}

	private function accept( $operator, array $body ) {
		return $this->post( "/suggestions/$operator/accept", $body );
	}

	public function test_accept() {
		$block = $this->shown( 'openai' );
		$data  = $this->ok( 'suggestions', $this->accept( 'openai', array( 'block' => array_reverse( $block ) ) ) );
		$this->assertSame( array( 'anthropic' ), array_column( $data['suggestions'], 'operator_id' ) );
		$this->assertTrue( $data['enforcement']['on'] );
		$policy = get_option( Options::POLICY );
		$this->assertSame( array_fill_keys( $block, 'block' ), $policy['overrides'] );
		$this->assertSame( Policy::preset( 'open' )['categories'], $policy['categories'] );
	}

	public function test_accept_keeps_confirmed_rules() {
		$policy                          = Policy::preset( 'open' );
		$policy['categories']['scraper'] = 'block';
		Writer::save( $policy, true, array() );
		Writer::pause();
		$this->ok( 'suggestions', $this->accept( 'openai', array( 'block' => $this->shown( 'openai' ) ) ) );
		$this->assertSame( 'block', get_option( Options::POLICY )['categories']['scraper'] );
		$this->assertSame( 'block', get_option( Options::POLICY )['overrides']['gptbot'] );
	}

	public function test_accept_asks_before_search_engines_come_back_blocked() {
		$policy                           = Policy::preset( 'open' );
		$policy['overrides']['googlebot'] = 'block';
		Writer::save( $policy, true, array( 'googlebot' ) );
		Writer::pause();
		$body   = array( 'block' => $this->shown( 'openai' ) );
		$before = self::stored();
		$this->assert_error( 409, 'crawlward_confirm_seo_block', $this->accept( 'openai', $body ) );
		$this->assertSame( $before, self::stored() );
		$this->ok( 'suggestions', $this->accept( 'openai', $body + array( 'confirm_seo_block' => array( 'googlebot' ) ) ) );
	}

	public function test_accept_changed_list() {
		$block  = $this->shown( 'openai' );
		$before = self::stored();
		foreach ( array( array( 'ccbot' ), array_merge( $block, array( 'ccbot' ) ) ) as $other ) {
			$this->assert_error( 409, 'crawlward_suggestion_changed', $this->accept( 'openai', array( 'block' => $other ) ) );
		}
		$this->assert_error( 400, 'crawlward_invalid_input', $this->accept( 'openai', array() ) );
		$this->assertSame( $before, self::stored() );
	}

	public function test_gone() {
		$before = self::stored();
		$this->assert_error( 404, 'crawlward_no_suggestion', $this->accept( 'google', array( 'block' => array( 'gptbot' ) ) ) );
		$this->assert_error( 404, 'crawlward_no_suggestion', $this->post( '/suggestions/google/dismiss' ) );
		$this->assertSame( $before, self::stored() );
	}

	public function test_dismiss() {
		update_option( Options::DISMISSED, array( 'old' => $this->now - 91 * DAY_IN_SECONDS ) );
		$data = $this->ok( 'suggestions', $this->post( '/suggestions/openai/dismiss' ) );
		$this->assertSame( array( 'anthropic' ), array_column( $data['suggestions'], 'operator_id' ) );
		$this->assertFalse( $data['enforcement']['on'] );
		$this->assertSame( array( 'anthropic' ), array_column( $this->ok( 'overview', $this->get( '/overview' ) )['suggestions'], 'operator_id' ) );
		$this->assertSame( array( 'openai' => $this->now ), get_option( Options::DISMISSED ) );
	}

	public function test_nothing_saved_when_the_data_cannot_be_read() {
		$body   = array( 'block' => $this->shown( 'openai' ) );
		$before = self::stored();
		$repair = $this->break_table( 'daily_referral' );
		$accept = $this->accept( 'openai', $body );
		$hide   = $this->post( '/suggestions/openai/dismiss' );
		$repair();
		$this->assert_error( 500, 'crawlward_database', $accept );
		$this->assert_error( 500, 'crawlward_database', $hide );
		$this->assertSame( $before, self::stored() );
	}

	public function test_saved_but_the_rest_cannot_be_read() {
		$block  = $this->shown( 'openai' );
		$repair = null;
		$break  = function () use ( &$repair ) {
			$repair = null === $repair ? $this->break_table( 'daily_bot' ) : $repair;
		};
		add_action( 'update_option_' . Options::SETTINGS, $break );
		$answer = $this->accept( 'openai', array( 'block' => $block ) );
		$repair();
		$this->assert_error( 500, 'crawlward_saved', $answer );
		$this->assertTrue( Options::enforcing( Options::settings() ) );

		$repair = null;
		add_action( 'add_option_' . Options::DISMISSED, $break );
		add_action( 'update_option_' . Options::DISMISSED, $break );
		$answer = $this->post( '/suggestions/anthropic/dismiss' );
		$repair();
		$this->assert_error( 500, 'crawlward_saved', $answer );
	}
}
