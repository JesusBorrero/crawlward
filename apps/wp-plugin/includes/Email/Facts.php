<?php
/**
 * Reads everything the weekly email can talk about.
 *
 * @package Crawlward
 */

namespace Crawlward\Email;

use Crawlward\Data\Days;
use Crawlward\Data\Repository;
use Crawlward\Data\Rollup;
use Crawlward\Health\Warnings;
use Crawlward\Policy\Writer;
use Crawlward\Referrals\Check;
use Crawlward\Referrals\Ratio;
use Crawlward\Referrals\Sources;
use Crawlward\Referrals\Tracking;
use Crawlward\Registry\Index;
use Crawlward\Rest\Suggestions;

defined( 'ABSPATH' ) || exit;

/**
 * Only collects; Digest decides what the numbers mean.
 */
class Facts {

	/**
	 * The numbers of a period and the current state of the site.
	 *
	 * @param string $from         First day.
	 * @param string $to           Last day; may be today.
	 * @param string $active_since First day the plugin was watching; earlier days are left out.
	 * @param int    $now          Unix time.
	 * @param bool   $compare      Whether to read the 7 days before, too.
	 * @return array See Digest::from().
	 */
	public static function collect( $from, $to, $active_since, $now, $compare ) {
		Rollup::refresh( $now );
		Repository::forget_failures();

		$partial = $active_since > $from;
		$from    = $partial ? min( $active_since, $to ) : $from;
		$before  = Days::add( $from, -7 );
		$compare = $compare && ! $partial && $active_since <= $before;
		$first   = Repository::days_with_data()['first'];

		$facts = array(
			'from'            => $from,
			'to'              => $to,
			'partial'         => $partial,
			'bots'            => Repository::bot_totals( $from, $to ),
			'bots_before'     => $compare ? Repository::bot_totals( $before, Days::add( $from, -1 ) ) : null,
			'visits'          => Repository::referral_totals( $from, $to ),
			'visits_before'   => $compare ? Repository::referral_totals( $before, Days::add( $from, -1 ) ) : null,
			'index'           => Index::read(),
			'sources'         => Sources::all(),
			'counting'        => Check::status( $now ),
			'counting_since'  => Tracking::since(),
			'companies_since' => Tracking::operators_since(),
			'ever'            => null !== $first,
			'page'            => self::page( $from, $to ),
			'new_bots'        => $partial || null === $first || $first >= $from ? array() : Repository::first_seen_bots( $from, $to ),
			'suggestions'     => Suggestions::current( $now ),
			'warnings'        => Warnings::current( $now, array() ),
			'enforcement'     => Writer::enforcement(),
		);

		// Last: every read above counts.
		$facts['readable'] = ! Repository::failed() && self::totals_complete( $to, $now );
		return $facts;
	}

	/**
	 * Whether the totals were rebuilt after the period ended, or within the last hour when it has not ended yet.
	 *
	 * @param string $to  Last day.
	 * @param int    $now Unix time.
	 * @return bool
	 */
	private static function totals_complete( $to, $now ) {
		$updated = Rollup::updated_at();
		$end     = strtotime( Days::bounds( $to, wp_timezone() )['end'] . ' UTC' );
		return null !== $updated && $updated >= min( $end, $now - HOUR_IN_SECONDS );
	}

	/**
	 * The page AI bots read most. '' stands for "other pages".
	 *
	 * @param string $from First day.
	 * @param string $to   Last day.
	 * @return array{path: string, crawls: int}|null
	 */
	private static function page( $from, $to ) {
		foreach ( Repository::top_pages( $from, $to, 2, null, Ratio::EXCLUDED_CATEGORY ) as $page ) {
			if ( '' !== $page['path'] ) {
				return $page;
			}
		}
		return null;
	}
}
