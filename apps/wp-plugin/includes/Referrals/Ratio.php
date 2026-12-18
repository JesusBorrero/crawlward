<?php
/**
 * Per company: pages read by its bots against visitors it sent.
 *
 * @package Crawlward
 */

namespace Crawlward\Referrals;

defined( 'ABSPATH' ) || exit;

/**
 * Pure: no WordPress. Never states something that was not measured; `state` says what the numbers mean.
 */
class Ratio {

	/** The registry's operator for bots nobody claims: not one company. */
	const UNGROUPED = 'unknown';

	/** Search engines' own crawlers are left out: they read for a search engine, whose visitors are not counted. */
	const EXCLUDED_CATEGORY = 'seo_search';

	/**
	 * One row per company with any activity, most pages read first.
	 *
	 * @param array[]             $bots    Rows of Repository::bot_totals().
	 * @param array<string,int>   $visits  Repository::referral_totals().
	 * @param array               $index   Registry index (Compiler).
	 * @param array<string,mixed> $sources Source => operator (Sources::all()).
	 * @param string              $status  Counting status (Check::status()).
	 * @return array[] operator_id, name, read, blocked, visits, ratio, state, search_excluded.
	 */
	public static function rows( array $bots, array $visits, array $index, array $sources, $status ) {
		$totals = array();
		foreach ( $bots as $bot ) {
			if ( self::EXCLUDED_CATEGORY === $bot['category'] ) {
				continue;
			}
			$id            = $bot['operator_id'];
			$total         = isset( $totals[ $id ] ) ? $totals[ $id ] : array( 0, 0 );
			$totals[ $id ] = array( $total[0] + $bot['delivered'], $total[1] + $bot['blocked'] );
		}
		$totals += array_fill_keys( array_keys( $visits ), array( 0, 0 ) );

		$search = array();
		foreach ( isset( $index['bots'] ) ? $index['bots'] : array() as $bot ) {
			if ( self::EXCLUDED_CATEGORY === $bot['category'] ) {
				$search[ $bot['operator'] ] = true;
			}
		}

		$rows = array();
		foreach ( $totals as $id => $total ) {
			$id   = (string) $id;
			$sent = isset( $visits[ $id ] ) ? $visits[ $id ] : 0;
			if ( 0 === $total[0] && 0 === $total[1] && 0 === $sent ) {
				continue;
			}
			$measurable = self::UNGROUPED !== $id && ( $sent > 0 || in_array( $id, $sources, true ) );
			$state      = self::state( $total[0], $sent, $measurable, $status );
			$rows[]     = array(
				'operator_id'     => $id,
				'name'            => isset( $index['operators'][ $id ]['name'] ) ? $index['operators'][ $id ]['name'] : $id,
				'read'            => $total[0],
				'blocked'         => $total[1],
				'visits'          => in_array( $state, array( 'tracking_off', 'not_measurable', 'not_working' ), true ) ? null : $sent,
				// While counting is broken visitors are missing since it broke: a ratio would look worse than it is.
				'ratio'           => 'ratio' === $state && 'broken' !== $status ? $total[0] / $sent : null,
				'state'           => $state,
				'search_excluded' => isset( $search[ $id ] ),
			);
		}
		usort(
			$rows,
			function ( $a, $b ) {
				return $a['read'] === $b['read'] ? strcmp( $a['operator_id'], $b['operator_id'] ) : $b['read'] - $a['read'];
			}
		);
		return $rows;
	}

	/**
	 * What the numbers of a company mean.
	 *
	 * @param int    $read       Pages read.
	 * @param int    $visits     Visitors sent.
	 * @param bool   $measurable Whether its visitors can be recognised.
	 * @param string $status     Counting status.
	 * @return string
	 */
	private static function state( $read, $visits, $measurable, $status ) {
		if ( 'off' === $status ) {
			return 'tracking_off';
		}
		if ( ! $measurable ) {
			return 'not_measurable';
		}
		if ( 0 === $visits ) {
			$without = array(
				'broken'      => 'not_working',
				'unconfirmed' => 'unconfirmed',
			);
			return isset( $without[ $status ] ) ? $without[ $status ] : 'no_visitors';
		}
		return 0 === $read ? 'no_reads' : 'ratio';
	}
}
