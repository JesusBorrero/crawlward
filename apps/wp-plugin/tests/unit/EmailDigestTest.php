<?php
/**
 * @package Crawlward
 */

namespace Crawlward\Tests\Unit;

use Crawlward\Email\Digest;
use Crawlward\Registry\Compiler;
use PHPUnit\Framework\TestCase;

class EmailDigestTest extends TestCase {

	private static $compiled;

	public static function setUpBeforeClass(): void {
		self::$compiled = Compiler::compile( json_decode( file_get_contents( dirname( __DIR__, 2 ) . '/data/registry.snapshot.json' ), true ), '0.1.0' );
	}

	/** One row as Repository::bot_totals() returns it; `real` and `fake` are visits turned away. */
	private static function bot( $id, $read = 0, $real = 0, $fake = 0, array $more = array() ) {
		$bot = self::$compiled['index']['bots'][ $id ];
		return $more + array(
			'bot_id'       => $id,
			'operator_id'  => $bot['operator'],
			'category'     => $bot['category'],
			'verified'     => $read + $real,
			'unverifiable' => 0,
			'spoofed'      => $fake,
			'blocked'      => $real + $fake,
			'delivered'    => $read,
			'fake_blocked' => $fake,
		);
	}

	private static function warnings( ...$codes ) {
		return array_map(
			function ( $code ) {
				return array(
					'code' => $code,
					'data' => (object) array(),
				);
			},
			$codes
		);
	}

	private static function digest( array $facts = array(), array $suggested = array() ) {
		return Digest::from(
			$facts + array(
				'from'            => '2026-12-07',
				'to'              => '2026-12-13',
				'partial'         => false,
				'readable'        => true,
				'bots'            => array(),
				'bots_before'     => null,
				'visits'          => array(),
				'visits_before'   => null,
				'index'           => self::$compiled['index'],
				'sources'         => self::$compiled['matcher']['sources'],
				'counting'        => 'working',
				'counting_since'  => null,
				'companies_since' => array(),
				'ever'            => true,
				'page'            => null,
				'new_bots'        => array(),
				'suggestions'     => array(),
				'warnings'        => array(),
				'enforcement'     => array(
					'on'            => true,
					'dormant_rules' => false,
					'allows_all'    => false,
				),
			),
			$suggested
		);
	}

	/** @dataProvider leads */
	public function test_lead( $expected, $quiet_kind, array $make ) {
		$facts = array();
		foreach ( $make as $key => $value ) {
			$facts[ $key ] = 'bots' === $key ? array_map(
				function ( $args ) {
					return self::bot( ...$args );
				},
				$value
			) : $value;
		}
		$digest = self::digest( $facts );
		$this->assertSame( $expected, $digest['lead'] );
		$this->assertSame( $quiet_kind, $digest['quiet_kind'] );
		$this->assertSame( in_array( $expected, array( 'unreadable', 'unchecked', 'quiet' ), true ), $digest['quiet'] );
	}

	public function leads() {
		$only_fakes = self::warnings( 'only_fakes' );
		$robots     = array( 'verified' => 3 );
		return array(
			'data could not be read'     => array( 'unreadable', null, array( 'readable' => false ) ),
			'every visit looks fake'     => array(
				'unchecked',
				null,
				array(
					'bots'     => array( array( 'gptbot', 0, 0, 0, array( 'spoofed' => 41 ) ) ),
					'warnings' => $only_fakes,
				),
			),
			'the same, but blocked'      => array(
				'turned_away',
				null,
				array(
					'bots'     => array( array( 'gptbot', 0, 0, 320 ) ),
					'warnings' => $only_fakes,
				),
			),
			'looked fake, not last week' => array( 'quiet', 'not_visited', array( 'warnings' => $only_fakes ) ),
			'turned away beats reads'    => array( 'turned_away', null, array( 'bots' => array( array( 'gptbot', 500 ), array( 'bytespider', 0, 1 ) ) ) ),
			'nobody'                     => array( 'quiet', 'not_visited', array() ),
			'nobody, ever'               => array( 'quiet', 'never', array( 'ever' => false ) ),
			'only robots.txt'            => array( 'quiet', 'not_read', array( 'bots' => array( array( 'gptbot', 0, 0, 0, $robots ) ) ) ),
			'only a search engine'       => array( 'quiet', 'not_visited', array( 'bots' => array( array( 'googlebot', 64 ) ) ) ),
			'only fakes'                 => array( 'quiet', 'not_visited', array( 'bots' => array( array( 'gptbot', 0, 0, 0, array( 'spoofed' => 5 ) ) ) ) ),
			'a company'                  => array( 'company', null, array( 'bots' => array( array( 'gptbot', 1 ) ) ) ),
			'a company after unknown'    => array( 'company', null, array( 'bots' => array( array( 'brightbot', 90 ), array( 'gptbot', 1 ) ) ) ),
			'only unidentified'          => array( 'bots', null, array( 'bots' => array( array( 'brightbot', 90 ) ) ) ),
			'only visitors'              => array( 'visitors', null, array( 'visits' => array( 'openai' => 5 ) ) ),
		);
	}

	/** The first sentence must not promise a number the table does not have. */
	public function test_visitors_in_the_lead_only_when_all_were_counted() {
		foreach ( array(
			'counted'                => array( 5, array() ),
			'switched off'           => array( null, array( 'counting' => 'off' ) ),
			'broken'                 => array( null, array( 'counting' => 'broken' ) ),
			'unconfirmed'            => array( null, array( 'counting' => 'unconfirmed' ) ),
			'counted since midweek'  => array( null, array( 'counting_since' => '2026-12-09' ) ),
			'counted since long ago' => array( 5, array( 'counting_since' => '2026-12-07' ) ),
			'one since midweek'      => array( null, array( 'companies_since' => array( 'openai' => '2026-12-09' ) ) ),
			'another since midweek'  => array( null, array( 'companies_since' => array( 'anthropic' => '2026-12-09' ) ) ),
		) as $case => list( $visitors, $facts ) ) {
			$digest = self::digest( $facts + array( 'visits' => array( 'openai' => 5 ) ) );
			$this->assertSame( array( 'visitors', $visitors ), array( $digest['lead'], $digest['visitors'] ), $case );
		}
	}

	/** "Read you most" is only true for who is ahead of everyone, unidentified bots included. */
	public function test_top_is_most_only_when_ahead_of_everyone() {
		foreach ( array(
			'alone'                   => array( true, 'OpenAI', array( self::bot( 'gptbot', 1 ) ) ),
			'ahead'                   => array( true, 'OpenAI', array( self::bot( 'gptbot', 21 ), self::bot( 'claudebot', 20 ), self::bot( 'brightbot', 20 ) ) ),
			'alike'                   => array( false, 'Anthropic', array( self::bot( 'gptbot', 20 ), self::bot( 'claudebot', 20 ) ) ),
			'unidentified read more'  => array( false, 'OpenAI', array( self::bot( 'gptbot', 1 ), self::bot( 'brightbot', 90 ) ) ),
			'unidentified read alike' => array( false, 'OpenAI', array( self::bot( 'gptbot', 5 ), self::bot( 'brightbot', 5 ) ) ),
		) as $case => list( $most, $name, $bots ) ) {
			$digest = self::digest( array( 'bots' => $bots ) );
			$this->assertSame( array( $most, $name ), array( $digest['top_is_most'], $digest['top']['name'] ), $case );
		}
	}

	public function test_unidentified_bot_of_the_fixture() {
		$this->assertSame( 'unknown', self::$compiled['index']['bots']['brightbot']['operator'] );
	}

	/** @dataProvider whoms */
	public function test_whom( $expected, array $bots ) {
		$digest = self::digest(
			array(
				'bots' => array_map(
					function ( $args ) {
						return self::bot( ...$args );
					},
					$bots
				),
			)
		);
		$this->assertSame( 320, $digest['turned_away']['total'] );
		$whom = $digest['turned_away']['whom'];
		$this->assertSame( $expected, null === $whom ? null : array_values( $whom ) );
	}

	public function whoms() {
		return array(
			'all from one'            => array( array( 'company', 'all', 'ByteDance', 320 ), array( array( 'bytespider', 0, 320 ) ) ),
			'more than half'          => array( array( 'company', 'most', 'ByteDance', 161 ), array( array( 'bytespider', 0, 161 ), array( 'gptbot', 0, 159 ) ) ),
			'exactly half'            => array( array( 'top', null, 'ByteDance', 160 ), array( array( 'bytespider', 0, 160 ), array( 'gptbot', 0, 100 ), array( 'claudebot', 0, 60 ) ) ),
			'two alike'               => array( null, array( array( 'bytespider', 0, 160 ), array( 'gptbot', 0, 160 ) ) ),
			'two bots of one company' => array( array( 'company', 'most', 'OpenAI', 200 ), array( array( 'oai-searchbot', 0, 100 ), array( 'gptbot', 0, 100 ), array( 'claudebot', 0, 120 ) ) ),
			'fakes of one name'       => array( array( 'fakes_as', 'all', 'Google', 320 ), array( array( 'googlebot', 0, 0, 320 ) ) ),
			'most as one name'        => array( array( 'fakes_as', 'most', 'OpenAI', 161 ), array( array( 'gptbot', 0, 100, 161 ), array( 'claudebot', 0, 59 ) ) ),
			'fakes of several names'  => array( array( 'fakes', 'most', null, 200 ), array( array( 'googlebot', 0, 0, 110 ), array( 'gptbot', 0, 0, 90 ), array( 'bytespider', 0, 120 ) ) ),
			'fakes are not a company' => array( null, array( array( 'gptbot', 0, 100, 120 ), array( 'claudebot', 0, 90 ), array( 'brightbot', 0, 10 ) ) ),
			'unidentified'            => array( null, array( array( 'brightbot', 0, 300 ), array( 'gptbot', 0, 20 ) ) ),
		);
	}

	public function test_addresses_not_trusted_accuses_nobody() {
		$digest = self::digest(
			array(
				'bots'     => array( self::bot( 'googlebot', 0, 0, 320 ) ),
				'warnings' => self::warnings( 'only_fakes' ),
			)
		);
		$this->assertTrue( $digest['untrusted'] );
		$this->assertSame( 320, $digest['turned_away']['total'] );
		$this->assertNull( $digest['turned_away']['whom'] );
		$this->assertNull( $digest['fakes'] );
		$this->assertFalse( $digest['show_turned_away'] );
	}

	public function test_change() {
		foreach ( array(
			array( 275, 45 ),
			array( 365, -45 ),
			array( 320, 0 ),
			array( 0, null ),
			array( null, null ),
		) as list( $before, $change ) ) {
			$digest = self::digest(
				array(
					'bots'          => array( self::bot( 'gptbot', 0, 320 ) ),
					'bots_before'   => null === $before ? null : array( self::bot( 'gptbot', 0, $before ) ),
					'visits_before' => null === $before ? null : array(),
				)
			);
			$this->assertSame( $change, $digest['turned_away']['change'] );
		}
	}

	public function test_rows() {
		$digest = self::digest(
			array(
				'bots' => array(
					self::bot( 'gptbot', 240 ),
					self::bot( 'bytespider', 0, 210 ),
					self::bot( 'googlebot', 0, 50 ),
					self::bot( 'brightbot', 38 ),
					self::bot( 'claudebot', 30 ),
					self::bot( 'ccbot', 20 ),
					self::bot( 'perplexitybot', 20 ),
					self::bot( 'bingbot', 0, 0, 900 ),
				),
			)
		);
		$this->assertSame( array( 'OpenAI', 'ByteDance', 'Google', null, 'Anthropic' ), array_column( array_map( array( __CLASS__, 'without_group' ), $digest['companies'] ), 'name' ) );
		$this->assertSame( 2, $digest['more'] );
		$this->assertTrue( $digest['show_turned_away'] );
		$this->assertFalse( $digest['show_changes'] );
		$this->assertSame(
			array(
				'name'            => 'Google',
				'unidentified'    => false,
				'read'            => 0,
				'read_change'     => null,
				'visitors'        => array(
					'type' => 'none',
					'n'    => 0,
				),
				'visitors_change' => null,
				'turned_away'     => 50,
			),
			$digest['companies'][2]
		);
		$this->assertSame( 'OpenAI', $digest['top']['name'] );
		$this->assertSame( 348, $digest['read'] );
	}

	public function test_top_with_equal_reads() {
		$digest = self::digest( array( 'bots' => array( self::bot( 'gptbot', 20 ), self::bot( 'claudebot', 20, 5 ), self::bot( 'ccbot', 20, 9 ) ) ) );
		$this->assertSame( 'Anthropic', $digest['top']['name'], 'by id, not by what was turned away' );
	}

	public static function without_group( array $row ) {
		return array( 'name' => $row['unidentified'] ? null : $row['name'] );
	}

	public function test_turned_away_column() {
		$off  = array(
			'on'            => false,
			'dormant_rules' => true,
			'allows_all'    => false,
		);
		$read = array( self::bot( 'gptbot', 240 ) );
		$this->assertTrue( self::digest( array( 'bots' => $read ) )['show_turned_away'] );
		$this->assertFalse(
			self::digest(
				array(
					'bots'        => $read,
					'enforcement' => $off,
				)
			)['show_turned_away']
		);
		$this->assertTrue(
			self::digest(
				array(
					'bots'        => array( self::bot( 'gptbot', 0, 3 ) ),
					'enforcement' => $off,
				)
			)['show_turned_away']
		);
	}

	public function test_changes_per_company() {
		$facts = array(
			'bots'          => array( self::bot( 'gptbot', 240 ), self::bot( 'claudebot', 10 ) ),
			'bots_before'   => array( self::bot( 'gptbot', 210 ) ),
			'visits'        => array( 'openai' => 3 ),
			'visits_before' => array( 'openai' => 4 ),
		);
		$row   = function ( array $changes ) use ( $facts ) {
			$row = self::digest( $changes + $facts )['companies'][0];
			return array( $row['read_change'], $row['visitors_change'] );
		};
		$this->assertSame( array( 30, -1 ), $row( array() ) );
		$this->assertTrue( self::digest( $facts )['show_changes'] );
		$this->assertSame( 10, self::digest( $facts )['companies'][1]['read_change'], 'not there the week before' );
		$this->assertSame( array( 30, -1 ), $row( array( 'counting_since' => '2026-11-30' ) ) );
		$this->assertSame( array( 30, null ), $row( array( 'counting_since' => '2026-12-01' ) ) );
		$this->assertSame( array( 30, null ), $row( array( 'companies_since' => array( 'openai' => '2026-12-01' ) ) ) );
		$this->assertSame( array( 30, null ), $row( array( 'counting' => 'broken' ) ) );
	}

	/** @dataProvider visitors */
	public function test_visitors( $type, $n, $bot, array $facts ) {
		$digest = self::digest( $facts + array( 'bots' => array( self::bot( $bot, 100 ) ) ) );
		$this->assertSame(
			array(
				'type' => $type,
				'n'    => $n,
			),
			$digest['top']['visitors']
		);
	}

	public function visitors() {
		$three = array( 'openai' => 3 );
		return array(
			'counted'                   => array( 'number', 3, 'gptbot', array( 'visits' => $three ) ),
			'nobody came'               => array( 'number', 0, 'gptbot', array() ),
			'counting since Monday'     => array( 'number', 0, 'gptbot', array( 'counting_since' => '2026-12-07' ) ),
			'restarted on Wednesday'    => array(
				'at_least',
				3,
				'gptbot',
				array(
					'visits'         => $three,
					'counting_since' => '2026-12-09',
				),
			),
			'restarted, nobody'         => array( 'not_counted', 0, 'gptbot', array( 'counting_since' => '2026-12-09' ) ),
			'company known since later' => array(
				'at_least',
				3,
				'gptbot',
				array(
					'visits'          => $three,
					'companies_since' => array( 'openai' => '2026-12-11' ),
				),
			),
			'the same, nobody'          => array( 'not_counted', 0, 'gptbot', array( 'companies_since' => array( 'openai' => '2026-12-11' ) ) ),
			'broken'                    => array(
				'at_least',
				3,
				'gptbot',
				array(
					'visits'   => $three,
					'counting' => 'broken',
				),
			),
			'broken, nobody'            => array( 'not_counted', 0, 'gptbot', array( 'counting' => 'broken' ) ),
			'switched off'              => array(
				'not_counted',
				0,
				'gptbot',
				array(
					'visits'   => $three,
					'counting' => 'off',
				),
			),
			'no way to tell'            => array( 'cant_tell', 0, 'bytespider', array() ),
			'not confirmed'             => array( 'not_confirmed', 0, 'gptbot', array( 'counting' => 'unconfirmed' ) ),
		);
	}

	public function test_reads_ignore_a_counting_restart() {
		$digest = self::digest(
			array(
				'bots'           => array( self::bot( 'gptbot', 240 ) ),
				'counting_since' => '2026-12-14',
			)
		);
		$this->assertSame( array( 'company', 240 ), array( $digest['lead'], $digest['top']['read'] ) );
	}

	public function test_suggestion_once_per_company() {
		$suggestions = array(
			array( 'operator_id' => 'openai' ),
			array( 'operator_id' => 'bytedance' ),
		);
		$facts       = array(
			'suggestions' => $suggestions,
			'bots'        => array( self::bot( 'gptbot', 5 ) ),
		);
		$this->assertSame( $suggestions[0], self::digest( $facts )['suggestion'] );
		$this->assertSame( $suggestions[1], self::digest( $facts, array( 'openai' ) )['suggestion'] );
		$this->assertNull( self::digest( $facts, array( 'openai', 'bytedance' ) )['suggestion'] );
		$this->assertSame( array( 'openai', 'bytedance' ), self::digest( $facts, array( 'openai' ) )['suggested_now'] );
		$quiet = self::digest( array( 'suggestions' => $suggestions ) );
		$this->assertNull( $quiet['suggestion'], 'a quiet email suggests nothing' );
		$this->assertSame( array( 'openai', 'bytedance' ), $quiet['suggested_now'] );
	}

	public function test_new_bots() {
		$new = self::digest( array( 'new_bots' => array( 'gptbot', 'brightbot', 'left-the-list', 'claudebot', 'ccbot' ) ) )['new_bots'];
		$this->assertSame( 2, $new['more'] );
		$this->assertSame(
			array(
				'bot'     => 'GPTBot',
				'company' => 'OpenAI',
			),
			$new['names'][0]
		);
		$this->assertNull( $new['names'][1]['company'], 'unidentified bots are not one company' );
		$this->assertSame(
			array(
				'bot'     => 'left-the-list',
				'company' => null,
			),
			$new['names'][2]
		);
	}

	public function test_blocking() {
		$enforcement = function ( $on, $allows_all ) {
			return array(
				'enforcement' => array(
					'on'            => $on,
					'dormant_rules' => false,
					'allows_all'    => $allows_all,
				),
			);
		};
		$this->assertSame( 'on', self::digest( $enforcement( true, false ) )['blocking'] );
		$this->assertSame( 'allows_all', self::digest( $enforcement( true, true ) )['blocking'] );
		$this->assertSame( 'off', self::digest( $enforcement( false, false ) )['blocking'] );
		$this->assertNull( self::digest( $enforcement( true, true ) + array( 'warnings' => self::warnings( 'policy_invalid' ) ) )['blocking'] );
	}

	public function test_warnings_are_passed_on() {
		$warnings = self::warnings( 'cron', 'proxy' );
		$this->assertSame( array( 'cron', 'proxy' ), array_column( self::digest( compact( 'warnings' ) )['warnings'], 'code' ) );
	}

	public function test_side_numbers() {
		$digest = self::digest(
			array(
				'bots' => array( self::bot( 'googlebot', 64, 0, 30, array( 'spoofed' => 41 ) ), self::bot( 'bingbot', 6 ) ),
			)
		);
		$this->assertSame( 70, $digest['search_visits'] );
		$this->assertSame(
			array(
				'total'   => 41,
				'blocked' => 30,
			),
			$digest['fakes']
		);
		$this->assertNull( self::digest()['fakes'] );
	}
}
