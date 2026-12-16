<?php
/**
 * When to suggest blocking a company's training bots, and the policy that does it.
 *
 * @package Crawlward
 */

namespace Crawlward\Referrals;

use Crawlward\Policy\Evaluator;
use Crawlward\Policy\Policy;

defined( 'ABSPATH' ) || exit;

/**
 * Pure: no WordPress. Only ever names training bots that are allowed now and have read pages from this site.
 */
class Suggestion {

	/** Days looked at, whatever period the screen shows. */
	const WINDOW = 30;

	/** Pages read per visitor sent. */
	const MIN_RATIO = 100;

	/** Pages read when the company sent nobody, or its visitors cannot be recognised. */
	const MIN_READS = 50;

	/** Days of data needed. */
	const MIN_DAYS = 7;

	/**
	 * The suggestion for one company, or null.
	 *
	 * @param array   $row          Row of Ratio::rows() over WINDOW days.
	 * @param array[] $bots         Rows of Repository::bot_totals() for the same days.
	 * @param array   $index        Registry index.
	 * @param array   $policy       Valid policy.
	 * @param bool    $enforcing    Whether blocking is switched on.
	 * @param int     $covered_days Days of data.
	 * @param string  $status       Counting status.
	 * @return array|null operator_id, name, reason, read, visits, ratio, block, keep (bot ids).
	 */
	public static function evaluate( array $row, array $bots, array $index, array $policy, $enforcing, $covered_days, $status ) {
		if ( Ratio::UNGROUPED === $row['operator_id'] || $covered_days < self::MIN_DAYS || ! self::reached( $row, $status ) ) {
			return null;
		}
		$delivered = array_column( $bots, 'delivered', 'bot_id' );
		$block     = array();
		$keep      = array();
		$read      = 0;
		foreach ( isset( $index['bots'] ) ? $index['bots'] : array() as $id => $bot ) {
			$id = (string) $id;
			if ( $bot['operator'] !== $row['operator_id'] || ( $enforcing && Evaluator::by_rule( $policy, $id, $bot['category'] )['block'] ) ) {
				continue;
			}
			if ( 'training' === $bot['category'] ) {
				if ( isset( $policy['overrides'][ $id ] ) && 'allow' === $policy['overrides'][ $id ] ) {
					continue; // The owner allowed it by name.
				}
				$block[] = $id;
				$read   += isset( $delivered[ $id ] ) ? $delivered[ $id ] : 0;
			} elseif ( in_array( $bot['category'], array( 'ai_search', 'user_fetch' ), true ) ) {
				$keep[] = $id;
			}
		}
		if ( 0 === $read ) {
			return null; // Blocking its training bots would change nothing.
		}
		return array(
			'operator_id' => $row['operator_id'],
			'name'        => $row['name'],
			'reason'      => $row['state'],
			'read'        => $row['read'],
			'visits'      => $row['visits'],
			'ratio'       => $row['ratio'],
			'block'       => $block,
			'keep'        => $keep,
		);
	}

	/**
	 * The rules a one-bot change starts from: those in force, or those the owner saved earlier. The default nobody
	 * chose is not such a choice while blocking is off: it would also block bots the owner was never asked about.
	 *
	 * @param mixed $stored    Stored policy.
	 * @param bool  $enforcing Whether blocking is switched on.
	 * @param bool  $confirmed Whether the owner ever chose rules.
	 * @return array
	 */
	public static function base( $stored, $enforcing, $confirmed ) {
		$policy = Policy::effective( $stored );
		if ( ! $enforcing && ! $confirmed && Policy::preset( 'balanced' ) == $policy ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- key order does not matter.
			return Policy::preset( 'open' );
		}
		return $policy;
	}

	/**
	 * The policy to save (with blocking switched on) when the owner accepts: blocks exactly these bots on top of base().
	 *
	 * @param mixed    $stored    Stored policy.
	 * @param bool     $enforcing Whether blocking is switched on.
	 * @param string[] $bot_ids   Bots to block.
	 * @param bool     $confirmed Whether the owner ever chose rules.
	 * @return array
	 */
	public static function policy( $stored, $enforcing, array $bot_ids, $confirmed ) {
		$policy               = self::base( $stored, $enforcing, $confirmed );
		$policy['customized'] = true;
		$policy['overrides']  = array_replace( $policy['overrides'], array_fill_keys( $bot_ids, 'block' ) );
		return $policy;
	}

	/**
	 * Whether the numbers justify a suggestion.
	 *
	 * @param array  $row    Row of Ratio::rows().
	 * @param string $status Counting status.
	 * @return bool
	 */
	private static function reached( array $row, $status ) {
		if ( 'ratio' === $row['state'] ) {
			return 'broken' !== $status && $row['ratio'] >= self::MIN_RATIO; // Visitors may be missing while broken.
		}
		return in_array( $row['state'], array( 'no_visitors', 'not_measurable' ), true ) && $row['read'] >= self::MIN_READS;
	}
}
