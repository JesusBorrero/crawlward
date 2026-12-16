<?php
/**
 * Crawls against visitors, for the dashboard (T11, T12) and the weekly email (T13).
 *
 * @package Crawlward
 */

namespace Crawlward\Referrals;

use Crawlward\Data\Days;
use Crawlward\Data\Repository;
use Crawlward\Options;
use Crawlward\Policy\Policy;

defined( 'ABSPATH' ) || exit;

/**
 * Every report covers the last N site-local days including today, but none before Tracking::since(), for reads and
 * visits alike. `status` is the counting status (Check::status()): with "off" or "broken", 0 visits means "not counted".
 */
class Report {

	/**
	 * One row per company (Ratio::rows()).
	 *
	 * @param int      $days Days.
	 * @param int|null $now  Unix time.
	 * @return array{from: string, to: string, status: string, operators: array[]}
	 */
	public static function operators( $days, $now = null ) {
		$report              = self::period( $days, $now );
		$report['operators'] = self::rows( $report, Repository::bot_totals( $report['from'], $report['to'] ) );
		return $report;
	}

	/**
	 * Pages AI bots read most, with the visitors AI companies sent to them.
	 *
	 * @param int      $days  Days.
	 * @param int|null $now   Unix time.
	 * @param int      $limit Rows.
	 * @return array{from: string, to: string, status: string, pages: array[]} Rows: path, reads, visits.
	 */
	public static function pages( $days, $now = null, $limit = 50 ) {
		$report          = self::period( $days, $now );
		$pages           = Repository::top_pages( $report['from'], $report['to'], $limit, null, Ratio::EXCLUDED_CATEGORY );
		$visits          = Repository::page_visits( $report['from'], $report['to'], array_column( $pages, 'path' ) );
		$report['pages'] = array();
		foreach ( $pages as $page ) {
			$report['pages'][] = array(
				'path'   => $page['path'],
				'reads'  => $page['crawls'],
				'visits' => isset( $visits[ $page['path'] ] ) ? $visits[ $page['path'] ] : 0,
			);
		}
		return $report;
	}

	/**
	 * Companies whose training bots are worth blocking (Suggestion::evaluate()), most pages read first.
	 *
	 * @param int|null $now Unix time.
	 * @return array[]
	 */
	public static function suggestions( $now = null ) {
		$report = self::period( Suggestion::WINDOW, $now );
		$first  = Repository::days_with_data()['first'];
		if ( null === $first ) {
			return array();
		}
		$first       = max( $first, (string) Tracking::since() );
		$covered     = (int) round( ( strtotime( $report['to'] . ' UTC' ) - strtotime( $first . ' UTC' ) ) / DAY_IN_SECONDS );
		$bots        = Repository::bot_totals( $report['from'], $report['to'] );
		$index       = self::index();
		$policy      = Policy::effective( get_option( Options::POLICY ) );
		$enforcing   = Options::enforcing( Options::settings() );
		$suggestions = array();
		foreach ( self::rows( $report, $bots ) as $row ) {
			$suggestions[] = Suggestion::evaluate( $row, $bots, $index, $policy, $enforcing, $covered, $report['status'] );
		}
		return array_values( array_filter( $suggestions ) );
	}

	/**
	 * Period and counting status.
	 *
	 * @param int      $days Days.
	 * @param int|null $now  Unix time.
	 * @return array{from: string, to: string, status: string}
	 */
	private static function period( $days, $now ) {
		$now = null === $now ? time() : (int) $now;
		$to  = Days::today( $now, wp_timezone() );
		return array(
			'from'   => min( $to, max( Days::add( $to, 1 - max( 1, (int) $days ) ), (string) Tracking::since() ) ),
			'to'     => $to,
			'status' => Check::status( $now ),
		);
	}

	/**
	 * Company rows for a period.
	 *
	 * @param array   $period See period().
	 * @param array[] $bots   Repository::bot_totals() for it.
	 * @return array[]
	 */
	private static function rows( array $period, array $bots ) {
		return Ratio::rows( $bots, Repository::referral_totals( $period['from'], $period['to'] ), self::index(), Sources::all(), $period['status'] );
	}

	/**
	 * Registry index, or an empty array.
	 *
	 * @return array
	 */
	private static function index() {
		$index = get_option( Options::REGISTRY_INDEX );
		return is_array( $index ) ? $index : array();
	}
}
