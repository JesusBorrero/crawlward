<?php
/**
 * Read queries for the dashboard, enforcement gate, ratio and weekly email.
 *
 * @package Crawlward
 */

namespace Crawlward\Data;

use Crawlward\Db\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Days are site-local `Y-m-d`, ranges inclusive. Results are plain arrays with integers cast.
 * phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names come from Schema.
 */
class Repository {

	const COUNTS = array( 'verified', 'unverifiable', 'spoofed', 'blocked', 'delivered', 'fake_blocked' );

	/**
	 * Whether a read failed since forget_failures().
	 *
	 * @var bool
	 */
	private static $failed = false;

	/**
	 * Starts watching for failed reads. A failed read returns "nothing", which must not be shown as "nobody came".
	 */
	public static function forget_failures() {
		self::$failed = false;
	}

	/**
	 * Marks a failure again, for code that watched its own reads in between.
	 */
	public static function remember_failure() {
		self::$failed = true;
	}

	/**
	 * Whether any read since forget_failures() failed.
	 *
	 * @return bool
	 */
	public static function failed() {
		return self::$failed;
	}

	/**
	 * Hits per bot from daily_bot, most hits first (hits = verified + unverifiable + spoofed).
	 *
	 * @param string $from First day.
	 * @param string $to   Last day.
	 * @return array[]
	 */
	public static function bot_totals( $from, $to ) {
		global $wpdb;
		$t = self::tables();
		return self::ints(
			self::checked(
				$wpdb->get_results(
					$wpdb->prepare(
						'SELECT bot_id, MAX(operator_id) AS operator_id, MAX(category) AS category, SUM(verified) AS verified,
						SUM(unverifiable) AS unverifiable, SUM(spoofed) AS spoofed, SUM(blocked) AS blocked,
						SUM(delivered) AS delivered, SUM(fake_blocked) AS fake_blocked
					FROM %i WHERE day BETWEEN %s AND %s
					GROUP BY bot_id ORDER BY SUM(verified + unverifiable + spoofed) DESC, bot_id',
						$t['daily_bot'],
						$from,
						$to
					),
					ARRAY_A
				)
			)
		);
	}

	/**
	 * Hits per operator from daily_bot, most hits first.
	 *
	 * @param string $from First day.
	 * @param string $to   Last day.
	 * @return array[]
	 */
	public static function operator_totals( $from, $to ) {
		global $wpdb;
		$t = self::tables();
		return self::ints(
			self::checked(
				$wpdb->get_results(
					$wpdb->prepare(
						'SELECT operator_id, SUM(verified) AS verified, SUM(unverifiable) AS unverifiable, SUM(spoofed) AS spoofed,
						SUM(blocked) AS blocked, SUM(delivered) AS delivered, SUM(fake_blocked) AS fake_blocked
					FROM %i WHERE day BETWEEN %s AND %s
					GROUP BY operator_id ORDER BY SUM(verified + unverifiable + spoofed) DESC, operator_id',
						$t['daily_bot'],
						$from,
						$to
					),
					ARRAY_A
				)
			)
		);
	}

	/**
	 * One row per day with data for a bot, oldest first.
	 *
	 * @param string $bot_id Bot.
	 * @param string $from   First day.
	 * @param string $to     Last day.
	 * @return array[]
	 */
	public static function bot_series( $bot_id, $from, $to ) {
		global $wpdb;
		$t = self::tables();
		return self::ints(
			self::checked(
				$wpdb->get_results(
					$wpdb->prepare(
						'SELECT day, verified, unverifiable, spoofed, blocked, delivered, fake_blocked FROM %i
					WHERE bot_id = %s AND day BETWEEN %s AND %s ORDER BY day',
						$t['daily_bot'],
						$bot_id,
						$from,
						$to
					),
					ARRAY_A
				)
			)
		);
	}

	/**
	 * Most-crawled delivered pages. Approximate over several days: each day keeps only its top 500.
	 *
	 * @param string      $from     First day.
	 * @param string      $to       Last day.
	 * @param int         $limit    Rows.
	 * @param string|null $category         Only this category.
	 * @param string|null $exclude_category Leave this category out.
	 * @return array[] `path`, `crawls`.
	 */
	public static function top_pages( $from, $to, $limit, $category = null, $exclude_category = null ) {
		global $wpdb;
		$t      = self::tables();
		$filter = null === $category ? '' : $wpdb->prepare( ' AND category = %s', $category );
		if ( null !== $exclude_category ) {
			$filter .= $wpdb->prepare( ' AND category <> %s', $exclude_category );
		}
		return self::ints(
			self::checked(
				$wpdb->get_results(
					$wpdb->prepare(
						"SELECT MAX(path) AS path, SUM(crawls) AS crawls FROM %i
					WHERE day BETWEEN %s AND %s{$filter}
					GROUP BY path_hash ORDER BY SUM(crawls) DESC, MAX(path) LIMIT %d",
						$t['daily_page'],
						$from,
						$to,
						(int) $limit
					),
					ARRAY_A
				)
			)
		);
	}

	/**
	 * Operators with at least one verified event in the last $days days (exact, from events).
	 *
	 * @param int $days Window.
	 * @param int|null $now  Unix time (default: now).
	 * @return string[]
	 */
	public static function verified_operators_since( $days, $now = null ) {
		global $wpdb;
		$now = null === $now ? time() : (int) $now;
		$t   = self::tables();
		return self::checked(
			$wpdb->get_col(
				$wpdb->prepare(
					'SELECT DISTINCT operator_id FROM %i WHERE verification = 1 AND ts >= %s ORDER BY operator_id',
					$t['events'],
					self::since( $days, $now )
				)
			)
		);
	}

	/**
	 * Per operator, the Unix time of its latest verified event in the last $days days (spoof gate, D1).
	 *
	 * @param int $days Window.
	 * @param int $now  Unix time.
	 * @return array<string,int>
	 */
	public static function last_verified_by_operator( $days, $now ) {
		global $wpdb;
		$t    = self::tables();
		$rows = self::checked(
			$wpdb->get_results(
				$wpdb->prepare(
					'SELECT operator_id, MAX(ts) AS last_ts FROM %i WHERE verification = 1 AND ts >= %s GROUP BY operator_id ORDER BY operator_id',
					$t['events'],
					self::since( $days, $now )
				),
				ARRAY_A
			)
		);
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$out[ (string) $row['operator_id'] ] = (int) strtotime( $row['last_ts'] . ' UTC' );
		}
		return $out;
	}

	/**
	 * Per operator, verified and spoofed visits in the last $days days and the latest verified one.
	 *
	 * @param int $days Window.
	 * @param int $now  Unix time.
	 * @return array<string,array{verified: int, spoofed: int, last_verified: ?int}>
	 */
	public static function verification_by_operator( $days, $now ) {
		global $wpdb;
		$t    = self::tables();
		$rows = self::checked(
			$wpdb->get_results(
				$wpdb->prepare(
					'SELECT operator_id, SUM(verification = 1) AS verified, SUM(verification = 2) AS spoofed,
						MAX(CASE WHEN verification = 1 THEN ts END) AS last_ts
					FROM %i WHERE ts >= %s GROUP BY operator_id ORDER BY operator_id',
					$t['events'],
					self::since( $days, $now )
				),
				ARRAY_A
			)
		);
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$out[ (string) $row['operator_id'] ] = array(
				'verified'      => (int) $row['verified'],
				'spoofed'       => (int) $row['spoofed'],
				'last_verified' => null === $row['last_ts'] ? null : (int) strtotime( $row['last_ts'] . ' UTC' ),
			);
		}
		return $out;
	}

	/**
	 * Events in the last $days days, and how many came through an unrecognised proxy.
	 *
	 * @param int $days Window.
	 * @param int|null $now  Unix time (default: now).
	 * @return array{total: int, behind_proxy: int}
	 */
	public static function proxy_share( $days, $now = null ) {
		global $wpdb;
		$now = null === $now ? time() : (int) $now;
		$t   = self::tables();
		$row = self::checked(
			$wpdb->get_row(
				$wpdb->prepare( 'SELECT COUNT(*) AS total, SUM(behind_proxy) AS behind_proxy FROM %i WHERE ts >= %s', $t['events'], self::since( $days, $now ) ),
				ARRAY_A
			)
		);
		return array(
			'total'        => (int) ( isset( $row['total'] ) ? $row['total'] : 0 ),
			'behind_proxy' => (int) ( isset( $row['behind_proxy'] ) ? $row['behind_proxy'] : 0 ),
		);
	}

	/**
	 * Bots whose first visit falls within the range. Fakes only use a name, so they do not count; search engines are left out.
	 *
	 * @param string $from First day.
	 * @param string $to   Last day.
	 * @return string[]
	 */
	public static function first_seen_bots( $from, $to ) {
		global $wpdb;
		$t = self::tables();
		return self::checked(
			$wpdb->get_col(
				$wpdb->prepare(
					"SELECT bot_id FROM %i WHERE verified + unverifiable > 0 AND category <> 'seo_search'
				GROUP BY bot_id HAVING MIN(day) BETWEEN %s AND %s ORDER BY bot_id",
					$t['daily_bot'],
					$from,
					$to
				)
			)
		);
	}

	/**
	 * First and last day present in daily_bot.
	 *
	 * @return array{first: ?string, last: ?string}
	 */
	public static function days_with_data() {
		global $wpdb;
		$t   = self::tables();
		$row = self::checked( $wpdb->get_row( $wpdb->prepare( 'SELECT MIN(day) AS first, MAX(day) AS last FROM %i', $t['daily_bot'] ), ARRAY_A ) );
		return array(
			'first' => isset( $row['first'] ) ? $row['first'] : null,
			'last'  => isset( $row['last'] ) ? $row['last'] : null,
		);
	}

	/**
	 * Visitors sent per operator, most first.
	 *
	 * @param string $from First day.
	 * @param string $to   Last day.
	 * @return array<string,int>
	 */
	public static function referral_totals( $from, $to ) {
		global $wpdb;
		$t    = self::tables();
		$rows = self::checked(
			$wpdb->get_results(
				$wpdb->prepare(
					'SELECT operator_id, SUM(visits) AS visits FROM %i WHERE day BETWEEN %s AND %s
				GROUP BY operator_id ORDER BY SUM(visits) DESC, operator_id',
					$t['daily_referral'],
					$from,
					$to
				),
				ARRAY_A
			)
		);
		return array_map( 'intval', array_column( (array) $rows, 'visits', 'operator_id' ) );
	}

	/**
	 * Visitors sent by AI companies to given pages; pages without any are absent.
	 *
	 * @param string   $from  First day.
	 * @param string   $to    Last day.
	 * @param string[] $paths Stored paths (EventRow::path() form).
	 * @return array<string,int>
	 */
	public static function page_visits( $from, $to, array $paths ) {
		global $wpdb;
		if ( array() === $paths ) {
			return array();
		}
		$t      = self::tables();
		$hashes = array_map( 'md5', $paths );
		$in     = implode( ',', array_fill( 0, count( $hashes ), 'UNHEX(%s)' ) );
		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders -- one placeholder per path.
		$rows = self::checked(
			$wpdb->get_results(
				$wpdb->prepare(
					"SELECT LOWER(HEX(path_hash)) AS hash, SUM(visits) AS visits FROM %i
				WHERE day BETWEEN %s AND %s AND path_hash IN ({$in}) GROUP BY path_hash",
					array_merge( array( $t['daily_referral'], $from, $to ), $hashes )
				),
				ARRAY_A
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQLPlaceholders
		$visits = array_column( (array) $rows, 'visits', 'hash' );
		$out    = array();
		foreach ( $paths as $path ) {
			if ( isset( $visits[ md5( $path ) ] ) ) {
				$out[ $path ] = (int) $visits[ md5( $path ) ];
			}
		}
		return $out;
	}

	/**
	 * Reads per category of given pages, search engines left out; pages without any are absent.
	 *
	 * @param string   $from  First day.
	 * @param string   $to    Last day.
	 * @param string[] $paths Stored paths.
	 * @return array<string,array<string,int>>
	 */
	public static function page_categories( $from, $to, array $paths ) {
		global $wpdb;
		if ( array() === $paths ) {
			return array();
		}
		$t       = self::tables();
		$by_hash = array_combine( array_map( 'md5', $paths ), $paths );
		$in      = implode( ',', array_fill( 0, count( $by_hash ), 'UNHEX(%s)' ) );
		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders -- one placeholder per path.
		$rows = self::checked(
			$wpdb->get_results(
				$wpdb->prepare(
					"SELECT LOWER(HEX(path_hash)) AS hash, category, SUM(crawls) AS crawls FROM %i
					WHERE day BETWEEN %s AND %s AND category <> 'seo_search' AND path_hash IN ({$in})
					GROUP BY path_hash, category ORDER BY category",
					array_merge( array( $t['daily_page'], $from, $to ), array_keys( $by_hash ) )
				),
				ARRAY_A
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQLPlaceholders
		$out = array();
		foreach ( (array) $rows as $row ) {
			$out[ $by_hash[ $row['hash'] ] ][ $row['category'] ] = (int) $row['crawls'];
		}
		return $out;
	}

	/**
	 * Pages with most visitors from AI companies. Leaves out the '' rows ("other pages", see Counter::MAX_ROWS).
	 *
	 * @param string $from  First day.
	 * @param string $to    Last day.
	 * @param int    $limit Rows.
	 * @return array[] `path`, `visits`.
	 */
	public static function referred_pages( $from, $to, $limit ) {
		global $wpdb;
		$t = self::tables();
		return self::ints(
			self::checked(
				$wpdb->get_results(
					$wpdb->prepare(
						"SELECT MAX(path) AS path, SUM(visits) AS visits FROM %i
					WHERE day BETWEEN %s AND %s AND path <> ''
					GROUP BY path_hash ORDER BY SUM(visits) DESC, MAX(path) LIMIT %d",
						$t['daily_referral'],
						$from,
						$to,
						(int) $limit
					),
					ARRAY_A
				)
			)
		);
	}

	/**
	 * First day from $from on with a visitor from an AI company.
	 *
	 * @param string $from First day to look at.
	 * @return string|null
	 */
	public static function first_referral_day( $from ) {
		global $wpdb;
		$t = self::tables();
		return self::checked( $wpdb->get_var( $wpdb->prepare( 'SELECT MIN(day) FROM %i WHERE day >= %s AND visits > 0', $t['daily_referral'], $from ) ) );
	}

	/**
	 * Table names.
	 *
	 * @return array<string,string>
	 */
	private static function tables() {
		global $wpdb;
		return Schema::table_names( $wpdb->prefix );
	}

	/**
	 * Passes a read's result through and remembers when the query failed.
	 *
	 * @param mixed $result Result of the $wpdb read just made.
	 * @return mixed
	 */
	private static function checked( $result ) {
		global $wpdb;
		if ( '' !== (string) $wpdb->last_error ) {
			self::$failed = true;
		}
		return $result;
	}

	/**
	 * UTC start of a trailing window.
	 *
	 * @param int $days Window.
	 * @param int $now  Unix time.
	 * @return string
	 */
	private static function since( $days, $now ) {
		return gmdate( 'Y-m-d H:i:s', (int) $now - (int) $days * DAY_IN_SECONDS );
	}

	/**
	 * Casts count columns to int.
	 *
	 * @param array[]|null $rows Query rows.
	 * @return array[]
	 */
	private static function ints( $rows ) {
		if ( ! is_array( $rows ) ) {
			return array();
		}
		foreach ( $rows as &$row ) {
			foreach ( array_merge( self::COUNTS, array( 'crawls', 'visits' ) ) as $key ) {
				if ( isset( $row[ $key ] ) ) {
					$row[ $key ] = (int) $row[ $key ];
				}
			}
		}
		unset( $row );
		return $rows;
	}
}
