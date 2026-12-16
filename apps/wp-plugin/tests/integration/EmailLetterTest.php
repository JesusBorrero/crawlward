<?php
/**
 * The weekly email in words.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

use Crawlward\Email\Letter;
use WP_UnitTestCase;

class EmailLetterTest extends WP_UnitTestCase {

	use Digests;

	const ON    = 'Nothing was turned away. Blocking is on.';
	const AGAIN = "We'll write again when one does.";

	public function set_up() {
		parent::set_up();
		add_filter( 'home_url', array( __CLASS__, 'public_address' ) );
		update_option( 'blogname', 'My Bakery Blog' );
	}

	public static function public_address( $url ) {
		return preg_replace( '#^https?://[^/]+#', 'https://example.org', $url );
	}

	/** A line as plain words. */
	private static function words( array $segments ) {
		return implode(
			'',
			array_map(
				function ( $segment ) {
					return is_array( $segment ) ? $segment['label'] : $segment;
				},
				$segments
			)
		);
	}

	private static function lines( array $digest, $problems = null ) {
		return array_map( array( __CLASS__, 'words' ), Letter::write( $digest, $problems, 'week' )['lines'] );
	}

	private static function blocked( ...$args ) {
		return self::digest(
			array(
				'lead'        => 'turned_away',
				'turned_away' => self::turned_away( ...$args ),
			)
		);
	}

	private static function top( array $company ) {
		return self::digest( array( 'top' => self::company( $company ) ) );
	}

	/** @dataProvider situations */
	public function test_subject_and_lead( $subject, array $lead, array $digest, $period = 'week' ) {
		$letter = Letter::write( $digest, $digest['quiet'] ? array() : null, $period );
		$this->assertSame( $subject . ' · My Bakery Blog', $letter['subject'] );
		$this->assertSame( $lead, $letter['lead'] );
	}

	public function situations() {
		return array_merge( self::turned_away_weeks(), self::quiet_weeks(), self::read_weeks() );
	}

	private static function turned_away_weeks() {
		$plain = 'Crawlward turned away 320 bot visits last week';
		$since = array(
			'from'    => '2026-12-10',
			'partial' => true,
		);
		return array(
			'turned away'           => array( '320 bot visits turned away', array( "$plain." ), self::blocked( 320 ) ),
			'one'                   => array( '1 bot visit turned away', array( 'Crawlward turned away 1 bot visit last week.' ), self::blocked( 1 ) ),
			'most from one'         => array(
				'320 bot visits turned away',
				array( "$plain, most of them from ByteDance.", 'That is 45 more than the week before.' ),
				self::blocked( 320, 'company', 'most', 'ByteDance', 200, 45 ),
			),
			'all from one, fewer'   => array(
				'1,320 bot visits turned away',
				array( 'Crawlward turned away 1,320 bot visits last week, all of them from ByteDance.', 'That is 45 fewer than the week before.' ),
				self::blocked( 1320, 'company', 'all', 'ByteDance', 1320, -45 ),
			),
			'a single one, as many' => array(
				'1 bot visit turned away',
				array( 'Crawlward turned away 1 bot visit last week, from ByteDance.', 'That is about as many as the week before.' ),
				self::blocked( 1, 'company', 'all', 'ByteDance', 1, 0 ),
			),
			'most are fakes'        => array( '320 bot visits turned away', array( "$plain, most of them fake bots." ), self::blocked( 320, 'fakes', 'most', null, 200 ) ),
			'all are fakes'         => array( '320 bot visits turned away', array( "$plain, all of them fake bots." ), self::blocked( 320, 'fakes', 'all', null, 320 ) ),
			'a single fake'         => array(
				'1 bot visit turned away',
				array( 'Crawlward turned away 1 bot visit last week, from a fake bot posing as Google.' ),
				self::blocked( 1, 'fakes_as', 'all', 'Google', 1 ),
			),
			'all pose as one'       => array( '320 bot visits turned away', array( "$plain, all of them fakes posing as Google." ), self::blocked( 320, 'fakes_as', 'all', 'Google', 320 ) ),
			'most pose as one'      => array( '320 bot visits turned away', array( "$plain, most of them fakes posing as Google." ), self::blocked( 320, 'fakes_as', 'most', 'Google', 200 ) ),
			'one ahead'             => array(
				'320 bot visits turned away',
				array( "$plain.", 'That is 45 more than the week before.', 'ByteDance was turned away most: 120 visits.' ),
				self::blocked( 320, 'top', null, 'ByteDance', 120, 45 ),
			),
			'turned away, partial'  => array(
				'320 bot visits turned away',
				array( 'Crawlward turned away 320 bot visits since 10 December, most of them from ByteDance.' ),
				array_merge( self::blocked( 320, 'company', 'most', 'ByteDance', 200 ), $since ),
			),
		);
	}

	private static function quiet_weeks() {
		$unread = self::quiet( null, array( 'lead' => 'unreadable' ) );
		$since  = array(
			'from'    => '2026-12-10',
			'partial' => true,
		);
		return array(
			'unreadable'           => array(
				'Visit data could not be read',
				array( 'Crawlward could not read its visit data, so there are no numbers for last week.' ),
				$unread,
			),
			'unreadable in a test' => array(
				'Test: Visit data could not be read',
				array( 'Crawlward could not read its visit data, so there are no numbers.' ),
				$unread,
				'test',
			),
			'could not be checked' => array(
				'Bot visits could not be checked',
				array( "Bots came last week, but we can't tell real ones from fakes." ),
				self::quiet( null, array( 'lead' => 'unchecked' ) ),
			),
			'quiet'                => array( 'No AI bot visited last week', array( 'No AI bot visited your site last week.', self::AGAIN ), self::quiet() ),
			'quiet, partial'       => array(
				'No AI bot visited since 10 December',
				array( 'No AI bot visited your site since 10 December.', self::AGAIN ),
				self::quiet( 'not_visited', $since ),
			),
			'quiet in a test'      => array(
				'Test: No AI bot visited in the last 7 days',
				array( 'No AI bot visited your site in the last 7 days.' ),
				self::quiet(),
				'test',
			),
			'came, read nothing'   => array( 'No AI bot read your pages last week', array( 'No AI bot read your pages last week.', self::AGAIN ), self::quiet( 'not_read' ) ),
			'never'                => array(
				'No AI bot visited last week',
				array( 'No AI bot has visited yet. That is normal in the first days.', self::AGAIN ),
				self::quiet( 'never' ),
			),
		);
	}

	private static function read_weeks() {
		return array(
			'a company'              => array(
				'OpenAI read 240 pages, sent 3 visitors',
				array( 'OpenAI read you most last week: 240 pages, and it sent you 3 visitors.', self::ON ),
				self::digest(),
			),
			'one page, one visitor'  => array(
				'OpenAI read 1 page, sent 1 visitor',
				array( 'OpenAI read you most last week: 1 page, and it sent you 1 visitor.', self::ON ),
				self::top( array( 'read' => 1 ) + self::visitors( 'number', 1 ) ),
			),
			'nobody sent'            => array(
				'OpenAI read 240 pages, sent no visitors',
				array( 'OpenAI read you most last week: 240 pages, and it sent you no visitors.', self::ON ),
				self::top( self::visitors( 'number' ) ),
			),
			'visitors not known'     => array( 'OpenAI read 240 pages', array( 'OpenAI read you most last week: 240 pages.', self::ON ), self::top( self::visitors( 'cant_tell' ) ) ),
			'visitors not all known' => array( 'OpenAI read 240 pages', array( 'OpenAI read you most last week: 240 pages.', self::ON ), self::top( self::visitors( 'at_least', 3 ) ) ),
			'others read as much'    => array(
				'OpenAI read 240 pages, sent 3 visitors',
				array( 'OpenAI read 240 pages last week, and it sent you 3 visitors.', self::ON ),
				self::digest( array( 'top_is_most' => false ) ),
			),
			'the same, not known'    => array(
				'OpenAI read 240 pages',
				array( 'OpenAI read 240 pages last week.', self::ON ),
				array( 'top_is_most' => false ) + self::top( self::visitors( 'cant_tell' ) ),
			),
			'visitors, not how many' => array(
				'AI companies sent visitors',
				array( 'AI companies sent you visitors last week.', self::ON ),
				self::digest(
					array(
						'lead'     => 'visitors',
						'top'      => null,
						'read'     => 0,
						'visitors' => null,
					)
				),
			),
			'a company in a test'    => array(
				'Test: OpenAI read 240 pages, sent 3 visitors',
				array( 'OpenAI read you most in the last 7 days: 240 pages, and it sent you 3 visitors.', self::ON ),
				self::digest(),
				'test',
			),
			'only unidentified'      => array(
				'AI bots read 38 pages',
				array( 'AI bots read 38 of your pages last week.', self::ON ),
				self::digest(
					array(
						'lead' => 'bots',
						'top'  => null,
						'read' => 38,
					)
				),
			),
			'only visitors'          => array(
				'AI companies sent 5 visitors',
				array( 'AI companies sent you 5 visitors last week.', self::ON ),
				self::digest(
					array(
						'lead'     => 'visitors',
						'top'      => null,
						'read'     => 0,
						'visitors' => 5,
					)
				),
			),
		);
	}

	public function test_blocking_sentence() {
		$second = function ( $blocking, $turned_away ) {
			$digest = $turned_away > 0 ? self::blocked( $turned_away ) : self::digest();
			$lead   = Letter::write( array_merge( $digest, array( 'blocking' => $blocking ) ), null, 'week' )['lead'];
			return isset( $lead[1] ) ? $lead[1] : null;
		};
		$this->assertSame( self::ON, $second( 'on', 0 ) );
		$this->assertSame( 'Your rules currently allow every bot.', $second( 'allows_all', 0 ) );
		$this->assertSame( 'Crawlward is only watching, so nothing is blocked.', $second( 'off', 0 ) );
		$this->assertNull( $second( null, 0 ) );
		$this->assertNull( $second( 'on', 5 ) );
		$this->assertSame( 'Nothing is being blocked at the moment.', $second( 'allows_all', 5 ) );
		$this->assertSame( 'Nothing is being blocked at the moment.', $second( 'off', 5 ) );
		$this->assertNull( $second( null, 5 ) );
	}

	public function test_fakes() {
		$line = function ( $total, $blocked ) {
			$fakes = array(
				'total'   => $total,
				'blocked' => $blocked,
			);
			return self::lines( self::digest( array( 'fakes' => $fakes ) ) )[0];
		};
		$this->assertSame( '41 visits came from bots using a false name; 30 of them were turned away.', $line( 41, 30 ) );
		$this->assertSame( '41 visits came from bots using a false name; 1 of them was turned away.', $line( 41, 1 ) );
		$this->assertSame( '41 visits came from bots using a false name. All were turned away.', $line( 41, 41 ) );
		$this->assertSame( '41 visits came from bots using a false name. None was turned away.', $line( 41, 0 ) );
		$this->assertSame( '1 visit came from a bot using a false name. It was turned away.', $line( 1, 1 ) );
		$this->assertSame( '1 visit came from a bot using a false name. It was not turned away.', $line( 1, 0 ) );
	}

	public function test_new_bots() {
		$bots = array(
			array(
				'bot'     => 'GPTBot',
				'company' => 'OpenAI',
			),
			array(
				'bot'     => 'Brightbot',
				'company' => null,
			),
			array(
				'bot'     => 'CCBot',
				'company' => 'Common Crawl',
			),
		);
		$line = function ( $count, $more ) use ( $bots ) {
			return self::lines(
				self::digest(
					array(
						'new_bots' => array(
							'names' => array_slice( $bots, 0, $count ),
							'more'  => $more,
						),
					)
				)
			);
		};
		$this->assertSame( array(), $line( 0, 0 ) );
		$this->assertSame( array( 'Here for the first time: GPTBot (OpenAI).' ), $line( 1, 0 ) );
		$this->assertSame( array( 'Here for the first time: GPTBot (OpenAI), Brightbot, and CCBot (Common Crawl).' ), $line( 3, 0 ) );
		$this->assertSame( array( 'Here for the first time: GPTBot (OpenAI), Brightbot, CCBot (Common Crawl), and 2 more.' ), $line( 3, 2 ) );
	}

	public function test_suggestion() {
		$line = function ( array $changes ) {
			return self::lines( self::digest( array( 'suggestion' => self::suggestion( $changes ) ) ) )[0];
		};
		$this->assertSame(
			'OpenAI read 1,240 pages and sent you 3 visitors. That is 1 visitor for every 413 pages, in the last 30 days. You can block its training bots. Those that can cite you stay allowed.',
			$line( array() )
		);
		$this->assertSame(
			'OpenAI read 1,240 pages and sent you no visitors. Counted since 3 December. You can block its training bots.',
			$line(
				array(
					'reason' => 'no_visitors',
					'visits' => 0,
					'ratio'  => null,
					'keep'   => array(),
					'period' => array(
						'from' => '2026-12-03',
						'to'   => '2026-12-14',
					),
				)
			)
		);
		$this->assertSame(
			"OpenAI read 1,240 pages. Counted in the last 30 days. We have no way to recognise visitors from OpenAI, so we can't tell if it sends any. Its search engine is not included. You can block its training bots.",
			$line(
				array(
					'reason'          => 'not_measurable',
					'visits'          => null,
					'ratio'           => null,
					'keep'            => array(),
					'search_excluded' => true,
				)
			)
		);

		$with = Letter::write( self::digest( array( 'suggestion' => self::suggestion() ) ), null, 'week' )['button'];
		$this->assertSame( 'Decide in Crawlward', $with['label'] );
		$this->assertSame( admin_url( 'admin.php?page=crawlward' ), $with['url'] );
		$this->assertSame( 'Open Crawlward', Letter::write( self::digest(), null, 'week' )['button']['label'] );
	}

	public function test_page_address() {
		$page = function ( $path, $crawls = 43 ) {
			$read   = array(
				'path'   => $path,
				'crawls' => $crawls,
			);
			$digest = self::digest( array( 'page' => $read ) );
			return array( self::lines( $digest )[0], Letter::write( $digest, null, 'week' )['lines'][0][1]['url'] );
		};
		$this->assertSame( array( 'The page AI read most: /guides/sourdough/ (43 times).', home_url( '/guides/sourdough/' ) ), $page( '/guides/sourdough/' ) );
		$this->assertSame( 'The page AI read most: /a (1 time).', $page( '/a', 1 )[0] );
		$this->assertSame( 'The page AI read most: Home page (/) (43 times).', $page( '/' )[0] );
		$bread = '/' . rawurlencode( 'хлеб' ) . '/';
		$this->assertSame( array( 'The page AI read most: /хлеб/ (43 times).', home_url( $bread ) ), $page( $bread ) );
		$this->assertSame( 'The page AI read most: /a%0Ab%E2%80%AE (43 times).', $page( '/a%0Ab%E2%80%AE' )[0] );
		$this->assertSame( 'The page AI read most: /{link} (43 times).', $page( '/%7Blink%7D' )[0] );
		$long = '/' . str_repeat( rawurlencode( 'ж' ), 399 );
		$this->assertSame( array( 'The page AI read most: /' . str_repeat( 'ж', 79 ) . '… (43 times).', home_url( $long ) ), $page( $long ) );
	}

	public function test_table() {
		$changed   = array(
			'read_change'     => 30,
			'visitors_change' => -1,
		);
		$unknown   = array(
			'name'         => 'Unknown',
			'unidentified' => true,
			'read'         => 38,
			'read_change'  => 0,
		);
		$search    = array(
			'name'        => 'Google',
			'read'        => 0,
			'turned_away' => 1210,
		);
		$companies = array(
			self::company( $changed ),
			self::company( $unknown + self::visitors( 'cant_tell' ) ),
			self::company( array( 'name' => 'A' ) + self::visitors( 'at_least', 3 ) ),
			self::company( array( 'name' => 'B' ) + self::visitors( 'not_confirmed' ) ),
			self::company( array( 'name' => 'C' ) + self::visitors( 'not_counted' ) ),
			self::company( $search + self::visitors( 'none' ) ),
		);
		$digest    = self::digest(
			array(
				'companies'    => $companies,
				'more'         => 3,
				'show_changes' => true,
				'search_note'  => true,
			)
		);
		$table     = Letter::write( $digest, null, 'week' )['table'];
		$this->assertSame( array( 'Company', 'Pages read', 'Visitors sent', 'Turned away' ), $table['head'] );
		$this->assertSame(
			array(
				array( 'OpenAI', '240 (+30)', '3 (−1)', '0' ),
				array( 'Unidentified bots', '38', "can't be told", '0' ),
				array( 'A', '240', 'at least 3', '0' ),
				array( 'B', '240', 'not confirmed', '0' ),
				array( 'C', '240', 'not counted', '0' ),
				array( 'Google', '0', '—', '1,210' ),
			),
			array_column( $table['rows'], 'cells' )
		);
		$this->assertSame(
			array(
				'OpenAI: 240 pages read (+30), 3 visitors sent (−1), 0 turned away',
				"Unidentified bots: 38 pages read, visitors can't be told, 0 turned away",
				'A: 240 pages read, at least 3 visitors sent, 0 turned away',
				'B: 240 pages read, visitors not confirmed, 0 turned away',
				'C: 240 pages read, visitors not counted, 0 turned away',
				'Google: 0 pages read, 1,210 turned away',
			),
			array_column( $table['rows'], 'text' )
		);
		$this->assertSame( array( 'and 3 more in Crawlward', 'In brackets: the change from the week before.', 'Search engines are not included in pages read.' ), $table['notes'] );

		$plain = Letter::write( self::digest( array( 'show_turned_away' => false ) ), null, 'week' )['table'];
		$this->assertSame( array( 'Company', 'Pages read', 'Visitors sent' ), $plain['head'] );
		$this->assertSame( array( 'OpenAI', '240', '3' ), $plain['rows'][0]['cells'] );
		$this->assertSame( 'OpenAI: 240 pages read, 3 visitors sent', $plain['rows'][0]['text'] );
		$this->assertSame( array(), $plain['notes'] );
		$this->assertNull( Letter::write( self::digest( array( 'companies' => array() ) ), null, 'week' )['table'] );
	}

	public function test_quiet() {
		$digest = self::quiet(
			'not_visited',
			array(
				'search_visits' => 64,
				'fakes'         => array(
					'total'   => 2,
					'blocked' => 0,
				),
				'warnings'      => array( self::warning( 'robots_file' ), self::warning( 'cron' ), self::warning( 'cache_cached' ), self::warning( 'policy_invalid' ) ),
			)
		);
		$letter = Letter::write( $digest, array( 'cache_cached', 'robots_file', 'unreadable' ), 'week' );
		$this->assertNull( $letter['table'] );
		$this->assertSame(
			array( 'Search engines came 64 times.', '2 visits came from bots using a false name. None was turned away.' ),
			array_map( array( __CLASS__, 'words' ), $letter['lines'] )
		);
		$this->assertSame( array( 'cache_cached', 'robots_file' ), array_column( $letter['problems'], 'code' ) );
		$this->assertNull( $letter['more_problems'] );
		$this->assertSame( array(), self::lines( self::quiet(), array() ) );
		$this->assertSame( array(), self::lines( array_merge( $digest, array( 'lead' => 'unreadable' ) ), array() ), 'no number can be trusted' );
	}

	public function test_problem_of_an_ordinary_week() {
		$warnings = array( self::warning( 'robots_file' ), self::warning( 'only_fakes' ), self::warning( 'cache_cached' ), self::warning( 'llms' ) );
		$letter   = Letter::write( self::digest( array( 'warnings' => $warnings ) ), null, 'week' );
		$this->assertSame( array( 'cache_cached' ), array_column( $letter['problems'], 'code' ) );
		$this->assertSame( 'and 2 more on the Health tab', $letter['more_problems'] );

		$untrusted = array(
			'warnings'  => $warnings,
			'untrusted' => true,
		);
		$letter    = Letter::write( self::digest( $untrusted ), null, 'week' );
		$this->assertSame( array( 'only_fakes' ), array_column( $letter['problems'], 'code' ), 'it explains why nobody is named' );

		$letter = Letter::write( self::digest( array( 'warnings' => array( $warnings[0] ) ) ), null, 'week' );
		$this->assertNull( $letter['more_problems'] );
	}

	/** @dataProvider names */
	public function test_site_name( $stored, $expected ) {
		add_filter(
			'pre_option_blogname',
			function () use ( $stored ) {
				return $stored;
			}
		);
		$letter = Letter::write( self::quiet(), array(), 'week' );
		$this->assertSame( $expected, $letter['site'] );
		$this->assertSame( 'No AI bot visited last week · ' . $expected, $letter['subject'] );
	}

	public function names() {
		return array(
			'entities and an emoji' => array( 'Tom &amp; Anna&#039;s 🍞', "Tom & Anna's 🍞" ),
			'quotes'                => array( '&quot;Quoted&quot;', '"Quoted"' ),
			'a line break'          => array( "A\r\nBcc: x@evil.test", 'A Bcc: x@evil.test' ),
			'a hidden line break'   => array( 'A&#13;&#10;Bcc: x', 'A Bcc: x' ),
			'none'                  => array( '', 'example.org' ),
			'only blanks'           => array( " \u{200E}\n", 'example.org' ),
			'broken'                => array( "\xC3\x28", 'example.org' ),
		);
	}

	public function test_dates_and_end() {
		$letter = Letter::write( self::digest(), null, 'week' );
		$this->assertSame( '7–13 December', $letter['dates'] );
		$this->assertSame(
			'You get this email because the weekly email is switched on in Crawlward at example.org. Change it in Settings.',
			self::words( $letter['end'] )
		);
		$this->assertSame( admin_url( 'admin.php?page=crawlward&tab=settings' ), $letter['end'][1]['url'] );
		$this->assertSame(
			'This is a test from Crawlward at example.org. The weekly email can be switched on and off in Settings.',
			self::words( Letter::write( self::digest(), null, 'test' )['end'] )
		);

		$dates = function ( $from, $to ) {
			$days = array(
				'from' => $from,
				'to'   => $to,
			);
			return Letter::write( self::digest( $days ), null, 'week' )['dates'];
		};
		$this->assertSame( '28 December – 3 January', $dates( '2026-12-28', '2027-01-03' ) );
		$this->assertSame( '13 December', $dates( '2026-12-13', '2026-12-13' ) );
	}

	public function test_numbers_are_text() {
		global $wp_locale;
		$before                                    = $wp_locale->number_format['thousands_sep'];
		$wp_locale->number_format['thousands_sep'] = '&nbsp;';
		$subject                                   = Letter::write( self::blocked( 1320 ), null, 'week' )['subject'];
		$wp_locale->number_format['thousands_sep'] = $before;
		$this->assertStringStartsWith( "1\u{A0}320 bot visits", $subject );
	}
}
