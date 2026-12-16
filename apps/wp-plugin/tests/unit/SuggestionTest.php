<?php
/**
 * @package Crawlward
 */

namespace Crawlward\Tests\Unit;

use Crawlward\Policy\Evaluator;
use Crawlward\Policy\Policy;
use Crawlward\Referrals\Suggestion;
use Crawlward\Registry\Compiler;
use PHPUnit\Framework\TestCase;

class SuggestionTest extends TestCase {

	private static $index;

	public static function setUpBeforeClass(): void {
		self::$index = Compiler::compile( json_decode( file_get_contents( dirname( __DIR__, 2 ) . '/data/registry.snapshot.json' ), true ), '0.1.0' )['index'];
	}

	/** Evaluates a company; $with overrides the defaults: OpenAI, GPTBot read pages, Open policy, blocking on, 30 days. */
	private static function evaluate( array $row = array(), array $with = array() ) {
		$row  = array_merge(
			array(
				'operator_id'     => 'openai',
				'name'            => 'OpenAI',
				'read'            => 500,
				'blocked'         => 0,
				'visits'          => 2,
				'ratio'           => 250.0,
				'state'           => 'ratio',
				'search_excluded' => false,
			),
			$row
		);
		$with = array_merge(
			array(
				'delivered' => array( 'gptbot' => 10 ),
				'policy'    => Policy::preset( 'open' ),
				'enforcing' => true,
				'days'      => 30,
				'status'    => 'working',
			),
			$with
		);
		$bots = array();
		foreach ( $with['delivered'] as $id => $delivered ) {
			$bots[] = array(
				'bot_id'    => $id,
				'delivered' => $delivered,
			);
		}
		return Suggestion::evaluate( $row, $bots, self::$index, $with['policy'], $with['enforcing'], $with['days'], $with['status'] );
	}

	private static function nobody( $read ) {
		return array(
			'read'   => $read,
			'visits' => 0,
			'ratio'  => null,
			'state'  => 'no_visitors',
		);
	}

	private static function overriding( $action ) {
		$policy                        = Policy::preset( 'open' );
		$policy['overrides']['gptbot'] = $action;
		return $policy;
	}

	public function test_ratio_threshold() {
		$this->assertNull( self::evaluate( array( 'ratio' => 99.9 ) ) );
		$this->assertSame(
			array(
				'operator_id' => 'openai',
				'name'        => 'OpenAI',
				'reason'      => 'ratio',
				'read'        => 500,
				'visits'      => 2,
				'ratio'       => 100.0,
				'block'       => array( 'gptbot' ),
				'keep'        => array( 'chatgpt-agent', 'chatgpt-user', 'oai-searchbot' ),
			),
			self::evaluate( array( 'ratio' => 100.0 ) )
		);
	}

	public function test_nobody_sent_threshold() {
		$this->assertNull( self::evaluate( self::nobody( 49 ) ) );
		$this->assertSame( 'no_visitors', self::evaluate( self::nobody( 50 ) )['reason'] );
	}

	public function test_not_measurable() {
		$row    = array(
			'operator_id' => 'bytedance',
			'name'        => 'ByteDance',
			'visits'      => null,
			'ratio'       => null,
			'state'       => 'not_measurable',
		);
		$with   = array( 'delivered' => array( 'bytespider' => 50 ) );
		$result = self::evaluate( array( 'read' => 50 ) + $row, $with );
		$this->assertSame( 'not_measurable', $result['reason'] );
		$this->assertNull( $result['visits'] );
		$this->assertSame( array( 'bytespider' ), $result['block'] );
		$this->assertSame( array(), $result['keep'] );
		$this->assertNull( self::evaluate( array( 'read' => 49 ) + $row, $with ) );
	}

	public function test_needs_seven_days() {
		$this->assertNull( self::evaluate( array(), array( 'days' => 6 ) ) );
		$this->assertNotNull( self::evaluate( array(), array( 'days' => 7 ) ) );
	}

	public function test_already_blocked() {
		$this->assertNull( self::evaluate( array(), array( 'policy' => Policy::preset( 'balanced' ) ) ) );
		$this->assertNull( self::evaluate( array(), array( 'policy' => self::overriding( 'block' ) ) ) );
	}

	public function test_charge_counts_as_allowed() {
		$this->assertNotNull( self::evaluate( array(), array( 'policy' => self::overriding( 'charge' ) ) ) );
	}

	public function test_only_watching_counts_as_allowed() {
		$with = array(
			'policy'    => Policy::preset( 'balanced' ),
			'enforcing' => false,
		);
		$this->assertSame( array( 'gptbot' ), self::evaluate( array(), $with )['block'] );
	}

	public function test_blocked_search_bot_not_in_keep() {
		$policy                               = Policy::preset( 'open' );
		$policy['overrides']['oai-searchbot'] = 'block';
		$this->assertSame( array( 'chatgpt-agent', 'chatgpt-user' ), self::evaluate( array(), array( 'policy' => $policy ) )['keep'] );
	}

	/** The owner decided about this bot; suggesting the opposite would only nag, also while blocking is paused. */
	public function test_never_a_bot_the_owner_allowed_by_name() {
		foreach ( array( true, false ) as $enforcing ) {
			$with = array(
				'policy'    => self::overriding( 'allow' ),
				'enforcing' => $enforcing,
			);
			$this->assertNull( self::evaluate( array(), $with ) );
		}
	}

	public function test_training_bot_must_have_read_something() {
		$this->assertNull( self::evaluate( array(), array( 'delivered' => array( 'gptbot' => 0 ) ) ) );
		$this->assertNull( self::evaluate( array(), array( 'delivered' => array( 'oai-searchbot' => 500 ) ) ) );
	}

	/** @dataProvider ineligible */
	public function test_never_for( $operator, array $delivered ) {
		$this->assertNull( self::evaluate( array( 'operator_id' => $operator ), array( 'delivered' => $delivered ) ) );
	}

	public static function ineligible() {
		return array(
			'training entry never visits' => array( 'google', array( 'googleother' => 500 ) ),
			'no training bots'            => array( 'perplexity', array( 'perplexitybot' => 500 ) ),
			'company not in the registry' => array( 'gone', array( 'gone-bot' => 500 ) ),
		);
	}

	public function test_never_for_the_catch_all_operator() {
		$delivered = array();
		foreach ( self::$index['bots'] as $id => $bot ) {
			if ( 'unknown' === $bot['operator'] ) {
				$delivered[ $id ] = 500;
			}
		}
		$this->assertNotSame( array(), $delivered );
		$this->assertNull(
			self::evaluate(
				array(
					'operator_id' => 'unknown',
					'state'       => 'not_measurable',
				),
				array( 'delivered' => $delivered )
			)
		);
	}

	public function test_ratio_held_back_while_counting_is_broken() {
		$this->assertNull( self::evaluate( array( 'ratio' => 500.0 ), array( 'status' => 'broken' ) ) );
	}

	/** @dataProvider silent_states */
	public function test_silent_states( $state ) {
		$this->assertNull( self::evaluate( array( 'state' => $state ) ) );
	}

	public static function silent_states() {
		return array( array( 'unconfirmed' ), array( 'not_working' ), array( 'no_reads' ), array( 'tracking_off' ) );
	}

	/** Bots a policy blocks by rule. */
	private static function blocked( array $policy ) {
		$ids = array();
		foreach ( self::$index['bots'] as $id => $bot ) {
			if ( Evaluator::by_rule( $policy, $id, $bot['category'] )['block'] ) {
				$ids[] = $id;
			}
		}
		return $ids;
	}

	/** @dataProvider starting_policies */
	public function test_policy( $stored, $enforcing, array $start ) {
		$policy = Suggestion::policy( $stored, $enforcing, array( 'gptbot' ), false );
		$this->assertTrue( Policy::is_valid( $policy ) );
		$expected                        = $start;
		$expected['customized']          = true;
		$expected['overrides']['gptbot'] = 'block';
		$this->assertSame( $expected, $policy );
		$this->assertSame( array( 'gptbot' ), array_values( array_diff( self::blocked( $policy ), array_diff( self::blocked( $start ), array( 'gptbot' ) ) ) ) );
	}

	public static function starting_policies() {
		$open                                     = Policy::preset( 'open' );
		$balanced                                 = Policy::preset( 'balanced' );
		$customised                               = $balanced;
		$customised['customized']                 = true;
		$customised['overrides']['perplexitybot'] = 'block';
		$allowing                                 = $customised;
		$allowing['overrides']['gptbot']          = 'allow';
		return array(
			'blocking, with an override'    => array( $customised, true, $customised ),
			'blocking, bot allowed by name' => array( $allowing, true, $allowing ),
			'blocking, untouched Balanced'  => array( $balanced, true, $balanced ),
			'watching, untouched Balanced'  => array( $balanced, false, $open ),
			'watching, customised'          => array( $customised, false, $customised ),
			'watching, Strict'              => array( Policy::preset( 'strict' ), false, Policy::preset( 'strict' ) ),
			'corrupt'                       => array( 'x', true, $open ),
			'corrupt, watching'             => array( null, false, $open ),
		);
	}

	public function test_confirmed_balanced_is_kept() {
		$balanced = Policy::preset( 'balanced' );
		$this->assertSame( $balanced, Suggestion::base( $balanced, false, true ) );
		$this->assertSame( Policy::preset( 'open' ), Suggestion::base( $balanced, false, false ) );
		$policy = Suggestion::policy( $balanced, false, array( 'perplexitybot' ), true );
		$this->assertSame( 'block', $policy['categories']['training'] );
		$this->assertSame( array( 'perplexitybot' => 'block' ), $policy['overrides'] );
	}
}
