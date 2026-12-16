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
use Crawlward\Registry\Index;

defined( 'ABSPATH' ) || exit;

/**
 * Every report covers the last N site-local days including today, but none before Tracking::since(), for reads and
 * visits alike. `status` is the counting status (Check::status()): with "off" or "broken", 0 visits means "not counted".
 */
class Report {

	/**
	 * One row per company (Ratio::rows()), plus `since`: the day its numbers start when that is later than `from`,
	 * because a registry update made its visitors recognisable only then; else null.
	 *
	 * @param int      $days Days.
	 * @param int|null $now  Unix time.
	 * @return array{from: string, to: string, status: string, operators: array[]}
	 */
	public static function operators( $days, $now = null ) {
		$report              = self::period( $days, $now );
		$report['operators'] = self::rows( $report )[0];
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
		$index       = Index::read();
		$policy      = Policy::effective( get_option( Options::POLICY ) );
		$enforcing   = Options::enforcing( Options::settings() );
		$suggestions = array();

		list( $rows, $bots ) = self::rows( $report );
		foreach ( $rows as $row ) {
			$start      = max( $first, (string) $row['since'] );
			$covered    = (int) round( ( strtotime( $report['to'] . ' UTC' ) - strtotime( $start . ' UTC' ) ) / DAY_IN_SECONDS );
			$suggestion = Suggestion::evaluate( $row, $bots, $index, $policy, $enforcing, $covered, $report['status'] );
			if ( null !== $suggestion ) {
				$suggestion['period']          = array(
					'from' => max( $report['from'], $start ),
					'to'   => $report['to'],
				);
				$suggestion['search_excluded'] = $row['search_excluded'];
				$suggestions[]                 = $suggestion;
			}
		}
		return $suggestions;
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
	 * Company rows for a period, and the bot totals behind them.
	 *
	 * @param array $period See period().
	 * @return array{0: array[], 1: array[]}
	 */
	private static function rows( array $period ) {
		$bots    = Repository::bot_totals( $period['from'], $period['to'] );
		$visits  = Repository::referral_totals( $period['from'], $period['to'] );
		$sources = Sources::all();
		$late    = array();
		foreach ( Tracking::operators_since() as $operator => $day ) {
			if ( $day <= $period['from'] || ! in_array( $operator, $sources, true ) ) {
				continue;
			}
			$late[ $operator ]   = min( $day, $period['to'] );
			$own_visits          = Repository::referral_totals( $late[ $operator ], $period['to'] );
			$visits[ $operator ] = isset( $own_visits[ $operator ] ) ? $own_visits[ $operator ] : 0;
			$bots                = array_merge(
				array_filter(
					$bots,
					function ( $bot ) use ( $operator ) {
						return $operator !== $bot['operator_id'];
					}
				),
				array_filter(
					Repository::bot_totals( $late[ $operator ], $period['to'] ),
					function ( $bot ) use ( $operator ) {
						return $operator === $bot['operator_id'];
					}
				)
			);
		}
		$rows = Ratio::rows( $bots, $visits, Index::read(), $sources, $period['status'] );
		foreach ( $rows as $i => $row ) {
			$rows[ $i ]['since'] = isset( $late[ $row['operator_id'] ] ) ? $late[ $row['operator_id'] ] : null;
		}
		return array( $rows, $bots );
	}
}
