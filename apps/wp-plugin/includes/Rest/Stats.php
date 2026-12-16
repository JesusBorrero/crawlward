<?php
/**
 * Overview, Operators, Bots and Pages routes.
 *
 * @package Crawlward
 */

namespace Crawlward\Rest;

use Crawlward\Cache\SelfTest;
use Crawlward\Data\Days;
use Crawlward\Data\Repository;
use Crawlward\Data\Rollup;
use Crawlward\Health\Warnings;
use Crawlward\Options;
use Crawlward\Policy\Policy;
use Crawlward\Policy\Writer;
use Crawlward\Referrals\Check;
use Crawlward\Referrals\Ratio;
use Crawlward\Referrals\Report;
use Crawlward\Registry\Index;

defined( 'ABSPATH' ) || exit;

/**
 * Opening a screen brings the totals up to date first. "AI" never includes search engines or fakes.
 */
class Stats {

	/** Companies on the Overview. */
	const TOP_OPERATORS = 5;

	/** Rows of each list on the Pages screen. */
	const PAGES = 50;

	/** Control characters, and those that change the reading direction and so can disguise an address. */
	const UNSAFE = '/[\x{00}-\x{1F}\x{7F}-\x{9F}\x{061C}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u';

	/**
	 * Registers the routes.
	 */
	public static function register() {
		foreach ( array(
			'/overview'                => 'overview',
			'/operators'               => 'operators',
			'/bots'                    => 'bots',
			'/bots/(?P<id>[a-z0-9-]+)' => 'bot',
			'/pages'                   => 'pages',
		) as $path => $method ) {
			Api::route(
				$path,
				\WP_REST_Server::READABLE,
				function ( $request ) use ( $method ) {
					$days = Input::days( $request->get_param( 'days' ) );
					if ( null === $days ) {
						return Api::invalid_input();
					}
					Rollup::refresh( Api::now() );
					return self::$method( self::meta( $days ), $request );
				},
				true
			);
		}
	}

	/**
	 * The Overview screen.
	 *
	 * @param array $meta See meta().
	 * @return array
	 */
	private static function overview( array $meta ) {
		$totals = array_fill_keys( array( 'ai_visits', 'ai_verified', 'ai_unverifiable', 'ai_read', 'search_visits', 'fake', 'blocked' ), 0 );
		foreach ( self::bot_totals( $meta ) as $bot ) {
			$totals['fake']    += $bot['spoofed'];
			$totals['blocked'] += $bot['blocked'];
			if ( Ratio::EXCLUDED_CATEGORY === $bot['category'] ) {
				$totals['search_visits'] += self::visits( $bot );
				continue;
			}
			$totals['ai_visits']       += self::visits( $bot );
			$totals['ai_verified']     += $bot['verified'];
			$totals['ai_unverifiable'] += $bot['unverifiable'];
			$totals['ai_read']         += $bot['delivered'];
		}
		$report   = Report::operators( $meta['period']['days'], Api::now() );
		$selftest = SelfTest::result();
		return array(
			'meta'         => $meta,
			'totals'       => $totals,
			'operators'    => array_slice( $report['operators'], 0, self::TOP_OPERATORS ),
			'ratio_period' => self::period( $report ),
			'suggestions'  => Suggestions::current( Api::now() ),
			'coverage'     => array(
				'result' => $selftest['result'],
				'time'   => $selftest['time'],
			),
			'warnings'     => Warnings::current( Api::now(), $_SERVER ),
		);
	}

	/**
	 * The Operators screen: every company with a visit, a block or a visitor.
	 *
	 * @param array $meta See meta().
	 * @return array
	 */
	private static function operators( array $meta ) {
		$catalog = self::catalog();
		$report  = Report::operators( $meta['period']['days'], Api::now() );
		$ratios  = array_column( $report['operators'], null, 'operator_id' );
		$rows    = array();
		$visits  = array();
		$empty   = array(
			'ai_visits'     => 0,
			'search_visits' => 0,
			'fake'          => 0,
			'blocked'       => 0,
			'bots'          => array(),
		);
		foreach ( self::bot_totals( $meta ) as $bot ) {
			$id   = $bot['operator_id'];
			$row  = isset( $rows[ $id ] ) ? $rows[ $id ] : $empty;
			$kind = Ratio::EXCLUDED_CATEGORY === $bot['category'] ? 'search_visits' : 'ai_visits';

			$row[ $kind ]   += self::visits( $bot );
			$row['fake']    += $bot['spoofed'];
			$row['blocked'] += $bot['blocked'];

			$row['bots'][ $bot['bot_id'] ] = self::describe( $catalog, $bot );
			$visits[ $bot['bot_id'] ]      = self::visits( $bot );
			$rows[ $id ]                   = $row;
		}
		$rows += array_fill_keys( array_keys( $ratios ), $empty );
		foreach ( $catalog->bots() as $bot_id => $bot ) {
			if ( isset( $rows[ $bot['operator_id'] ] ) ) {
				$rows[ $bot['operator_id'] ]['bots'][ $bot_id ] = $bot;
			}
		}

		$out = array();
		foreach ( $rows as $id => $row ) {
			$bots = array();
			foreach ( $row['bots'] as $bot_id => $bot ) {
				$bots[] = array(
					'id'          => $bot['id'],
					'name'        => $bot['name'],
					'category'    => $bot['category'],
					'robots_only' => $bot['robots_only'],
					'in_registry' => isset( $catalog->bots()[ $bot_id ] ),
					'visits'      => isset( $visits[ $bot_id ] ) ? $visits[ $bot_id ] : 0,
					'rule'        => $catalog->rule( $bot_id, $bot['category'] ),
				);
			}
			$actions = array();
			$current = array_intersect_key( $row['bots'], $catalog->bots() ); // Bots that left the registry count only when no other is left.
			foreach ( array() === $current ? $row['bots'] : $current as $bot_id => $bot ) {
				$actions[ $catalog->rule( $bot_id, $bot['category'] )['action'] ] = true;
			}
			$id    = (string) $id;
			$out[] = array(
				'operator_id'   => $id,
				'name'          => $catalog->operator_name( $id ),
				'grouped'       => Ratio::UNGROUPED === $id,
				'ai_visits'     => $row['ai_visits'],
				'search_visits' => $row['search_visits'],
				'fake'          => $row['fake'],
				'blocked'       => $row['blocked'],
				'policy'        => isset( $actions['allow'], $actions['block'] ) ? 'mixed' : ( isset( $actions['block'] ) ? 'blocked' : 'allowed' ),
				'bots'          => self::sort( $bots, array( 'visits' ), 'id' ),
				'ratio'         => isset( $ratios[ $id ] ) ? $ratios[ $id ] : null,
			);
		}
		return array(
			'meta'         => $meta,
			'ratio_period' => self::period( $report ),
			'bot_list'     => array() !== $catalog->bots(),
			'operators'    => self::sort( $out, array( 'ai_visits' ), 'operator_id' ),
			'suggestions'  => Suggestions::current( Api::now() ),
		);
	}

	/**
	 * The Bots screen: every bot of the registry, and those with visits that have left it.
	 *
	 * @param array $meta See meta().
	 * @return array
	 */
	private static function bots( array $meta ) {
		$catalog = self::catalog();
		$totals  = array_column( self::bot_totals( $meta ), null, 'bot_id' );
		$rows    = array();
		foreach ( $totals + $catalog->bots() as $id => $bot ) {
			$rows[] = isset( $totals[ $id ] ) ? self::bot_row( $catalog, self::describe( $catalog, $bot ), $bot ) : self::bot_row( $catalog, $bot, null );
		}
		return array(
			'meta' => $meta,
			'bots' => self::sort( $rows, array( 'verified', 'unverifiable' ), 'id' ),
		);
	}

	/**
	 * One bot, with its numbers per day.
	 *
	 * @param array            $meta    See meta().
	 * @param \WP_REST_Request $request Request.
	 * @return array|\WP_Error
	 */
	private static function bot( array $meta, $request ) {
		$id      = $request->get_url_params()['id'];
		$catalog = self::catalog();
		$known   = $catalog->bots();
		$totals  = array_column( self::bot_totals( $meta ), null, 'bot_id' );
		$total   = isset( $totals[ $id ] ) ? $totals[ $id ] : null;
		if ( isset( $known[ $id ] ) ) {
			$bot = $known[ $id ];
		} else {
			$ever = null === $total ? array_column( Repository::bot_totals( '0001-01-01', $meta['period']['to'] ), null, 'bot_id' ) : $totals;
			if ( ! isset( $ever[ $id ] ) ) {
				return Api::error( 'crawlward_unknown_bot', __( 'Crawlward does not know this bot.', 'crawlward' ), 404 );
			}
			$bot = self::describe( $catalog, $ever[ $id ] );
		}
		return array(
			'meta'   => $meta,
			'bot'    => self::bot_row( $catalog, $bot, $total ),
			'series' => self::series( $id, $meta ),
		);
	}

	/**
	 * The Pages screen. It covers the report's days: both lists start when counting visitors started.
	 *
	 * @param array $meta See meta().
	 * @return array
	 */
	private static function pages( array $meta ) {
		$report     = Report::pages( $meta['period']['days'], Api::now(), self::PAGES );
		$categories = Repository::page_categories( $report['from'], $report['to'], array_column( $report['pages'], 'path' ) );
		$empty      = array_fill_keys( array_diff( Policy::CATEGORIES, array( Ratio::EXCLUDED_CATEGORY ) ), 0 );
		$pages      = array();
		foreach ( $report['pages'] as $page ) {
			$reads = $empty;
			foreach ( isset( $categories[ $page['path'] ] ) ? $categories[ $page['path'] ] : array() as $category => $count ) {
				$reads[ Catalog::category( $category ) ] += $count;
			}
			$uncounted = 'off' === $report['status'] || ( 'broken' === $report['status'] && 0 === $page['visits'] );
			$pages[]   = self::address( $page['path'] ) + array(
				'reads'       => $page['reads'],
				'visits'      => $uncounted ? null : $page['visits'],
				'by_category' => $reads,
			);
		}
		$visited = array();
		foreach ( 'off' === $report['status'] ? array() : Repository::referred_pages( $report['from'], $report['to'], self::PAGES ) as $page ) {
			$visited[] = self::address( $page['path'] ) + array( 'visits' => $page['visits'] );
		}
		return array(
			'meta'          => $meta,
			'report_period' => self::period( $report ),
			'pages'         => $pages,
			'visited'       => $visited,
		);
	}

	/**
	 * What every screen says about its numbers.
	 *
	 * @param int $days Days.
	 * @return array
	 */
	private static function meta( $days ) {
		$today = Days::today( Api::now(), wp_timezone() );
		return array(
			'period'      => array(
				'from' => Days::add( $today, 1 - $days ),
				'to'   => $today,
				'days' => $days,
			),
			'updated_at'  => Rollup::updated_at(),
			'data_since'  => Repository::days_with_data()['first'],
			'counting'    => Check::status( Api::now() ),
			'enforcement' => Writer::enforcement(),
		);
	}

	/**
	 * Totals per bot in the period.
	 *
	 * @param array $meta See meta().
	 * @return array[]
	 */
	private static function bot_totals( array $meta ) {
		return Repository::bot_totals( $meta['period']['from'], $meta['period']['to'] );
	}

	/**
	 * Real visits of a totals row: fakes left out, blocked ones included.
	 *
	 * @param array $bot Row.
	 * @return int
	 */
	private static function visits( array $bot ) {
		return $bot['verified'] + $bot['unverifiable'];
	}

	/**
	 * The registry with the effective rules.
	 *
	 * @return Catalog
	 */
	private static function catalog() {
		return new Catalog( Index::read(), Policy::effective( get_option( Options::POLICY ) ) );
	}

	/**
	 * The registry's description of a bot with visits, or what the visits tell about one that has left it.
	 *
	 * @param Catalog $catalog Catalog.
	 * @param array   $total   Totals row.
	 * @return array See Catalog::bots().
	 */
	private static function describe( Catalog $catalog, array $total ) {
		$known = $catalog->bots();
		return isset( $known[ $total['bot_id'] ] ) ? $known[ $total['bot_id'] ] : array(
			'id'            => (string) $total['bot_id'],
			'name'          => (string) $total['bot_id'],
			'operator_id'   => $total['operator_id'],
			'operator_name' => $catalog->operator_name( $total['operator_id'] ),
			'category'      => Catalog::category( $total['category'] ),
			'docs_url'      => null,
			'robots_only'   => false,
			'verifiable'    => false,
		);
	}

	/**
	 * A row of the Bots screen.
	 *
	 * @param Catalog    $catalog Catalog.
	 * @param array      $bot     Description.
	 * @param array|null $total   Totals row; null without visits.
	 * @return array
	 */
	private static function bot_row( Catalog $catalog, array $bot, $total ) {
		return $bot + array( 'in_registry' => isset( $catalog->bots()[ $bot['id'] ] ) ) + self::counts( $total ) + array( 'rule' => $catalog->rule( $bot['id'], $bot['category'] ) );
	}

	/**
	 * The counts of a row under the names the screens use.
	 *
	 * @param array|null $row Row; null = nothing happened.
	 * @return array
	 */
	private static function counts( $row ) {
		return array(
			'verified'     => null === $row ? 0 : $row['verified'],
			'unverifiable' => null === $row ? 0 : $row['unverifiable'],
			'fake'         => null === $row ? 0 : $row['spoofed'],
			'blocked'      => null === $row ? 0 : $row['blocked'],
			'read'         => null === $row ? 0 : $row['delivered'],
		);
	}

	/**
	 * One entry per day from the first day with data. A day the totals do not cover yet is null, not zero.
	 *
	 * @param string $bot_id Bot.
	 * @param array  $meta   See meta().
	 * @return array[]
	 */
	private static function series( $bot_id, array $meta ) {
		if ( null === $meta['data_since'] ) {
			return array();
		}
		$to     = $meta['period']['to'];
		$rows   = array_column( Repository::bot_series( $bot_id, $meta['period']['from'], $to ), null, 'day' );
		$last   = null === $meta['updated_at'] ? '' : Days::today( $meta['updated_at'], wp_timezone() );
		$series = array();
		for ( $day = max( $meta['period']['from'], $meta['data_since'] ); $day <= $to; $day = Days::add( $day, 1 ) ) {
			$row      = isset( $rows[ $day ] ) ? $rows[ $day ] : null;
			$series[] = array(
				'day'    => $day,
				'counts' => null === $row && $day > $last ? null : self::counts( $row ),
			);
		}
		return $series;
	}

	/**
	 * A page's stored path, a readable form of it and its link.
	 *
	 * @param string $path Stored path (ASCII, includes a subdirectory install's directory).
	 * @return array{path: string, label: string, url: string}
	 */
	private static function address( $path ) {
		$label = rawurldecode( $path );
		$home  = wp_parse_url( home_url() );
		return array(
			'path'  => $path,
			'label' => 0 === preg_match( self::UNSAFE, $label ) ? $label : $path, // False for invalid UTF-8.
			'url'   => $home['scheme'] . '://' . $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' ) . $path,
		);
	}

	/**
	 * A report's own first and last day.
	 *
	 * @param array $report Report.
	 * @return array{from: string, to: string}
	 */
	private static function period( array $report ) {
		return array(
			'from' => $report['from'],
			'to'   => $report['to'],
		);
	}

	/**
	 * Rows with the highest sum of some counts first; ties in order of their id.
	 *
	 * @param array[]  $rows   Rows.
	 * @param string[] $counts Keys to add up.
	 * @param string   $id     Id key.
	 * @return array[]
	 */
	private static function sort( array $rows, array $counts, $id ) {
		$sum = function ( $row ) use ( $counts ) {
			return array_sum( array_intersect_key( $row, array_flip( $counts ) ) );
		};
		usort(
			$rows,
			function ( $a, $b ) use ( $sum, $id ) {
				$order = $sum( $b ) - $sum( $a );
				return 0 === $order ? strcmp( $a[ $id ], $b[ $id ] ) : $order;
			}
		);
		return $rows;
	}
}
