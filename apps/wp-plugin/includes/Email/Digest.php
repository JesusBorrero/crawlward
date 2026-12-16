<?php
/**
 * What is true about a week, and what matters most.
 *
 * @package Crawlward
 */

namespace Crawlward\Email;

use Crawlward\Data\Days;
use Crawlward\Referrals\Ratio;

defined( 'ABSPATH' ) || exit;

/**
 * Pure: no WordPress, no words. Never states something that was not measured, and never holds a company responsible for
 * bots that only use its name.
 */
class Digest {

	/** Companies in the table. */
	const COMPANIES = 5;

	/** New bots mentioned by name. */
	const NEW_BOTS = 3;

	/**
	 * Sums up the facts.
	 *
	 * @param array    $facts     From Facts::collect().
	 * @param string[] $suggested Companies already suggested for blocking.
	 * @return array
	 */
	public static function from( array $facts, array $suggested ) {
		$codes     = array_column( $facts['warnings'], 'code' );
		$untrusted = in_array( 'only_fakes', $codes, true );
		$sums      = self::sums( $facts['bots'] );
		$rows      = self::rows( $facts, $untrusted );
		$named     = array_values(
			array_filter(
				$rows,
				function ( $row ) {
					return ! $row['unidentified'] && $row['read'] > 0;
				}
			)
		);
		usort(
			$named,
			function ( $a, $b ) {
				return $a['read'] === $b['read'] ? strcmp( $a['id'], $b['id'] ) : $b['read'] - $a['read'];
			}
		);
		$top      = isset( $named[0] ) ? $named[0] : null;
		$shown    = array_slice( $rows, 0, self::COMPANIES );
		$visitors = array_sum( $facts['visits'] );
		$lead     = self::lead( $facts['readable'], $untrusted, $sums, null !== $top, $visitors );
		$current  = array_column( $facts['suggestions'], null, 'operator_id' );
		$fresh    = array_values( array_diff_key( $current, array_flip( $suggested ) ) );
		$quiet    = in_array( $lead, array( 'unreadable', 'unchecked', 'quiet' ), true );

		return array(
			'from'             => $facts['from'],
			'to'               => $facts['to'],
			'partial'          => $facts['partial'],
			'untrusted'        => $untrusted,
			'lead'             => $lead,
			'quiet'            => $quiet,
			'quiet_kind'       => 'quiet' === $lead ? self::quiet_kind( $facts['ever'], $sums['came'] ) : null,
			'turned_away'      => array(
				'total'  => $sums['blocked'],
				'change' => self::change( $sums['blocked'], $facts['bots_before'] ),
				'whom'   => $untrusted ? null : self::whom( $facts['bots'], $facts['index'], $sums ),
			),
			'companies'        => array_map( array( __CLASS__, 'public_row' ), $shown ),
			'more'             => count( $rows ) - count( $shown ),
			'top'              => null === $top ? null : self::public_row( $top ),
			'top_is_most'      => null !== $top && self::is_most( $top, $rows ),
			'show_turned_away' => ! $untrusted && ( $sums['blocked'] > 0 || $facts['enforcement']['on'] ),
			'show_changes'     => array() !== array_filter( array_merge( array_column( $shown, 'read_change' ), array_column( $shown, 'visitors_change' ) ) ),
			'search_note'      => in_array( true, array_column( $shown, 'search_excluded' ), true ),
			'read'             => $sums['read'],
			'visitors'         => self::all_counted( $facts ) ? $visitors : null,
			'search_visits'    => $sums['search'],
			'fakes'            => $untrusted || 0 === $sums['fakes'] ? null : array(
				'total'   => $sums['fakes'],
				'blocked' => $sums['fake_blocked'],
			),
			'page'             => $facts['page'],
			'new_bots'         => self::new_bots( $facts['new_bots'], $facts['index'] ),
			'suggestion'       => ! $quiet && isset( $fresh[0] ) ? $fresh[0] : null,
			'suggested_now'    => array_keys( $current ),
			'blocking'         => in_array( 'policy_invalid', $codes, true ) ? null : self::blocking( $facts['enforcement'] ),
			'warnings'         => $facts['warnings'],
		);
	}

	/**
	 * Totals over all bots. `came`: visits of AI bots, fakes left out.
	 *
	 * @param array[] $bots Rows of Repository::bot_totals().
	 * @return array<string,int>
	 */
	private static function sums( array $bots ) {
		$sums = array_fill_keys( array( 'read', 'came', 'search', 'blocked', 'fakes', 'fake_blocked' ), 0 );
		foreach ( $bots as $bot ) {
			$real = $bot['verified'] + $bot['unverifiable'];
			if ( Ratio::EXCLUDED_CATEGORY === $bot['category'] ) {
				$sums['search'] += $real;
			} else {
				$sums['came'] += $real;
				$sums['read'] += $bot['delivered'];
			}
			$sums['blocked']      += $bot['blocked'];
			$sums['fakes']        += $bot['spoofed'];
			$sums['fake_blocked'] += $bot['fake_blocked'];
		}
		return $sums;
	}

	/**
	 * What the email starts with: the first that applies.
	 *
	 * @param bool              $readable  Whether the numbers are complete.
	 * @param bool              $untrusted Whether every checked bot looks fake.
	 * @param array<string,int> $sums      See sums().
	 * @param bool              $company   Whether an identified company read pages.
	 * @param int               $visitors  Visitors sent by all companies.
	 * @return string
	 */
	private static function lead( $readable, $untrusted, array $sums, $company, $visitors ) {
		if ( ! $readable ) {
			return 'unreadable';
		}
		if ( $sums['blocked'] > 0 ) {
			return 'turned_away';
		}
		if ( 0 === $sums['read'] && $untrusted && $sums['fakes'] > 0 ) {
			return 'unchecked';
		}
		if ( $company ) {
			return 'company';
		}
		if ( $sums['read'] > 0 ) {
			return 'bots';
		}
		return $visitors > 0 ? 'visitors' : 'quiet';
	}

	/**
	 * Why a week was quiet.
	 *
	 * @param bool $ever Whether there was ever any data.
	 * @param int  $came Visits of AI bots, fakes left out.
	 * @return string
	 */
	private static function quiet_kind( $ever, $came ) {
		if ( ! $ever ) {
			return 'never';
		}
		return $came > 0 ? 'not_read' : 'not_visited';
	}

	/**
	 * Difference to the week before. Without anything turned away then, blocking was probably off: no comparison.
	 *
	 * @param int          $total  Turned away now.
	 * @param array[]|null $before Rows of the week before.
	 * @return int|null
	 */
	private static function change( $total, $before ) {
		$then = null === $before ? 0 : self::sums( $before )['blocked'];
		return 0 === $then ? null : $total - $then;
	}

	/**
	 * Who was turned away, as far as one thing can be said about it.
	 *
	 * @param array[]           $bots  Rows of Repository::bot_totals().
	 * @param array             $index Registry index.
	 * @param array<string,int> $sums  See sums().
	 * @return array{type: string, share: ?string, name: ?string, count: int}|null
	 */
	private static function whom( array $bots, array $index, array $sums ) {
		$total = $sums['blocked'];
		$real  = array();
		$fake  = array();
		foreach ( $bots as $bot ) {
			$id          = $bot['operator_id'];
			$real[ $id ] = ( isset( $real[ $id ] ) ? $real[ $id ] : 0 ) + $bot['blocked'] - $bot['fake_blocked'];
			$fake[ $id ] = ( isset( $fake[ $id ] ) ? $fake[ $id ] : 0 ) + $bot['fake_blocked'];
		}
		$unidentified = isset( $real[ Ratio::UNGROUPED ] ) ? $real[ Ratio::UNGROUPED ] : 0;
		unset( $real[ Ratio::UNGROUPED ], $fake[ Ratio::UNGROUPED ] );
		arsort( $real );
		arsort( $fake );
		$say = function ( $type, $id, $count ) use ( $total, $index ) {
			return array(
				'type'  => $type,
				'share' => 'top' === $type ? null : ( $count === $total ? 'all' : 'most' ),
				'name'  => null === $id ? null : self::company( $id, $index ),
				'count' => $count,
			);
		};

		$most = (int) reset( $real );
		if ( 2 * $most > $total ) {
			return $say( 'company', (string) key( $real ), $most );
		}
		if ( 2 * $sums['fake_blocked'] > $total ) {
			$as = (int) reset( $fake );
			return 2 * $as > $total ? $say( 'fakes_as', (string) key( $fake ), $as ) : $say( 'fakes', null, $sums['fake_blocked'] );
		}
		$name   = (string) key( $real );
		$others = max( (int) next( $real ), $unidentified, $sums['fake_blocked'] );
		return $most > $others ? $say( 'top', $name, $most ) : null;
	}

	/**
	 * Every company with pages read, visitors or visits turned away, the most active first.
	 *
	 * @param array $facts     Facts.
	 * @param bool  $untrusted Names nobody as turned away.
	 * @return array[]
	 */
	private static function rows( array $facts, $untrusted ) {
		$turned_away = array();
		$bots        = array();
		foreach ( $facts['bots'] as $bot ) {
			$bot['blocked']     = $untrusted ? 0 : $bot['blocked'] - $bot['fake_blocked'];
			$bots[]             = $bot;
			$id                 = $bot['operator_id'];
			$turned_away[ $id ] = ( isset( $turned_away[ $id ] ) ? $turned_away[ $id ] : 0 ) + $bot['blocked'];
		}
		$ratio = array_column( Ratio::rows( $bots, $facts['visits'], $facts['index'], $facts['sources'], $facts['counting'] ), null, 'operator_id' );

		$rows = array();
		foreach ( array_keys( array_filter( $turned_away ) + $ratio ) as $id ) {
			$id              = (string) $id;
			$row             = isset( $ratio[ $id ] ) ? $ratio[ $id ] : null;
			$read            = null === $row ? 0 : $row['read'];
			$visitors        = self::visitors( $id, $row, $facts );
			$comparable      = 'number' === $visitors['type'] && null !== $facts['visits_before'] && self::counted_since( $id, Days::add( $facts['from'], -7 ), $facts );
			$visitors_before = isset( $facts['visits_before'][ $id ] ) ? $facts['visits_before'][ $id ] : 0;
			$rows[]          = array(
				'id'              => $id,
				'name'            => self::company( $id, $facts['index'] ),
				'unidentified'    => Ratio::UNGROUPED === $id,
				'read'            => $read,
				'read_change'     => null === $facts['bots_before'] ? null : $read - self::read_by( $id, $facts['bots_before'] ),
				'visitors'        => $visitors,
				'visitors_change' => $comparable ? $visitors['n'] - $visitors_before : null,
				'turned_away'     => isset( $turned_away[ $id ] ) ? $turned_away[ $id ] : 0,
				'search_excluded' => null === $row || $row['search_excluded'],
			);
		}
		usort(
			$rows,
			function ( $a, $b ) {
				$more = $b['read'] + $b['turned_away'] - $a['read'] - $a['turned_away'];
				return 0 === $more ? strcmp( $a['id'], $b['id'] ) : $more;
			}
		);
		return $rows;
	}

	/**
	 * What can be said about a company's visitors.
	 *
	 * @param string     $id    Company.
	 * @param array|null $row   Its row from Ratio; null when only its search engine was here.
	 * @param array      $facts Facts.
	 * @return array{type: string, n: int}
	 */
	private static function visitors( $id, $row, array $facts ) {
		$n     = null === $row ? 0 : (int) $row['visits'];
		$types = array(
			'not_measurable' => 'cant_tell',
			'unconfirmed'    => 'not_confirmed',
			'not_working'    => 'not_counted',
			'tracking_off'   => 'not_counted',
		);
		if ( null === $row ) {
			$type = 'none';
		} elseif ( isset( $types[ $row['state'] ] ) ) {
			$type = $types[ $row['state'] ];
		} elseif ( 'working' === $facts['counting'] && self::counted_since( $id, $facts['from'], $facts ) ) {
			$type = 'number';
		} else {
			$type = $n > 0 ? 'at_least' : 'not_counted';
		}
		return array(
			'type' => $type,
			'n'    => $n,
		);
	}

	/**
	 * Whether a company's visitors were counted from a day on.
	 *
	 * @param string $id    Company.
	 * @param string $day   Day.
	 * @param array  $facts Facts.
	 * @return bool
	 */
	private static function counted_since( $id, $day, array $facts ) {
		$own = isset( $facts['companies_since'][ $id ] ) ? $facts['companies_since'][ $id ] : '';
		return max( (string) $facts['counting_since'], $own ) <= $day;
	}

	/**
	 * Whether the visitors of every company were counted during the whole period.
	 *
	 * @param array $facts Facts.
	 * @return bool
	 */
	private static function all_counted( array $facts ) {
		return 'working' === $facts['counting'] && max( array_merge( array( (string) $facts['counting_since'] ), array_values( $facts['companies_since'] ) ) ) <= $facts['from'];
	}

	/**
	 * Whether a company read more than everyone else, unidentified bots included.
	 *
	 * @param array   $top  Row.
	 * @param array[] $rows All rows.
	 * @return bool
	 */
	private static function is_most( array $top, array $rows ) {
		foreach ( $rows as $row ) {
			if ( $row['id'] !== $top['id'] && $row['read'] >= $top['read'] ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Pages a company's bots read, search engines left out.
	 *
	 * @param string  $id   Company.
	 * @param array[] $bots Rows of Repository::bot_totals().
	 * @return int
	 */
	private static function read_by( $id, array $bots ) {
		$read = 0;
		foreach ( $bots as $bot ) {
			$read += $id === $bot['operator_id'] && Ratio::EXCLUDED_CATEGORY !== $bot['category'] ? $bot['delivered'] : 0;
		}
		return $read;
	}

	/**
	 * A company's name.
	 *
	 * @param string $id    Company.
	 * @param array  $index Registry index.
	 * @return string
	 */
	private static function company( $id, array $index ) {
		return isset( $index['operators'][ $id ]['name'] ) ? $index['operators'][ $id ]['name'] : $id;
	}

	/**
	 * A row without the parts only needed here.
	 *
	 * @param array $row Row.
	 * @return array
	 */
	private static function public_row( array $row ) {
		unset( $row['id'], $row['search_excluded'] );
		return $row;
	}

	/**
	 * The first new bots by name. The group of unidentified bots is not a company.
	 *
	 * @param string[] $ids   Bots.
	 * @param array    $index Registry index.
	 * @return array{names: array[], more: int}
	 */
	private static function new_bots( array $ids, array $index ) {
		$names = array();
		foreach ( array_slice( $ids, 0, self::NEW_BOTS ) as $id ) {
			$bot     = isset( $index['bots'][ $id ] ) ? $index['bots'][ $id ] : null;
			$names[] = array(
				'bot'     => isset( $bot['name'] ) ? $bot['name'] : $id,
				'company' => null === $bot || Ratio::UNGROUPED === $bot['operator'] ? null : self::company( $bot['operator'], $index ),
			);
		}
		return array(
			'names' => $names,
			'more'  => count( $ids ) - count( $names ),
		);
	}

	/**
	 * Whether bots are being blocked now.
	 *
	 * @param array $enforcement Writer::enforcement().
	 * @return string
	 */
	private static function blocking( array $enforcement ) {
		if ( ! $enforcement['on'] ) {
			return 'off';
		}
		return $enforcement['allows_all'] ? 'allows_all' : 'on';
	}
}
