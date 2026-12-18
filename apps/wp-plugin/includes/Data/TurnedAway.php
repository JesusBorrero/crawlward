<?php
/**
 * Whose the visits were that Crawlward turned away.
 *
 * @package Crawlward
 */

namespace Crawlward\Data;

use Crawlward\Referrals\Ratio;

defined( 'ABSPATH' ) || exit;

/**
 * Pure. Used by the weekly email and the Overview; never holds a company responsible for bots that only use its name.
 */
class TurnedAway {

	/**
	 * Who was turned away, as far as one thing can be said about it.
	 *
	 * @param array[] $bots  Rows of Repository::bot_totals().
	 * @param array   $index Registry index.
	 * @return array{type: string, share: ?string, name: ?string, count: int}|null
	 */
	public static function whom( array $bots, array $index ) {
		$total = array_sum( array_column( $bots, 'blocked' ) );
		$fakes = array_sum( array_column( $bots, 'fake_blocked' ) );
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
		if ( 2 * $fakes > $total ) {
			$as = (int) reset( $fake );
			return 2 * $as > $total ? $say( 'fakes_as', (string) key( $fake ), $as ) : $say( 'fakes', null, $fakes );
		}
		$name   = (string) key( $real );
		$others = max( (int) next( $real ), $unidentified, $fakes );
		return $most > $others ? $say( 'top', $name, $most ) : null;
	}

	/**
	 * A company's name.
	 *
	 * @param string $id    Company.
	 * @param array  $index Registry index.
	 * @return string
	 */
	public static function company( $id, array $index ) {
		return isset( $index['operators'][ $id ]['name'] ) ? $index['operators'][ $id ]['name'] : $id;
	}
}
