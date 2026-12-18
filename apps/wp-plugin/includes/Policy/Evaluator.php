<?php
/**
 * The allow/block decision (SPEC §4.3, D1).
 *
 * @package Crawlward
 */

namespace Crawlward\Policy;

use Crawlward\Detection\Verifier;

defined( 'ABSPATH' ) || exit;

/**
 * Pure: no WordPress. The policy passed in must already be valid (see Policy::effective()).
 */
class Evaluator {

	const SPOOFED  = 'spoofed';
	const OVERRIDE = 'override';
	const CATEGORY = 'category';
	const SEO_RAIL = 'seo_rail';
	const ALLOWED  = 'allowed';

	/** Seven days: a verified visit this recent opens the spoof gate for its operator. */
	const GATE_WINDOW = 604800;

	/** Seconds a gate time may lie in the future (server clocks drift). */
	const GATE_SKEW = 3600;

	/**
	 * Decides one classified request.
	 *
	 * @param array  $policy       Valid policy.
	 * @param string $bot_id       Registry bot id.
	 * @param string $category     Bot category.
	 * @param string $operator_id  Bot operator.
	 * @param int    $verification Verifier code.
	 * @param mixed  $gate         Stored spoof gate (operator => Unix time of latest verified visit).
	 * @param int    $now          Unix time.
	 * @return array{block: bool, reason: string}
	 */
	public static function decide( array $policy, $bot_id, $category, $operator_id, $verification, $gate, $now ) {
		if ( Verifier::SPOOFED === (int) $verification && true === $policy['block_spoofed'] && self::gate_open( $gate, $operator_id, $now ) ) {
			return self::result( true, self::SPOOFED );
		}
		return self::by_rule( $policy, $bot_id, $category );
	}

	/**
	 * Category / override rule plus the SEO rail; verification plays no part (robots.txt uses this).
	 *
	 * @param array  $policy   Valid policy.
	 * @param string $bot_id   Registry bot id.
	 * @param string $category Bot category.
	 * @return array{block: bool, reason: string}
	 */
	public static function by_rule( array $policy, $bot_id, $category ) {
		$known = in_array( $category, Policy::CATEGORIES, true ) ? $category : 'ai_other';
		if ( isset( $policy['overrides'][ $bot_id ] ) ) {
			$action = $policy['overrides'][ $bot_id ];
			$reason = self::OVERRIDE;
		} else {
			$action = $policy['categories'][ $known ];
			$reason = self::CATEGORY;
		}
		if ( 'block' !== $action ) {
			return self::result( false, self::ALLOWED );
		}
		if ( 'seo_search' === $known && true !== $policy['allow_seo_block'] ) {
			return self::result( false, self::SEO_RAIL );
		}
		return self::result( true, $reason );
	}

	/**
	 * Whether the operator had a verified visit within GATE_WINDOW of $now.
	 *
	 * @param mixed  $gate        Stored spoof gate.
	 * @param string $operator_id Operator.
	 * @param int    $now         Unix time.
	 * @return bool
	 */
	public static function gate_open( $gate, $operator_id, $now ) {
		if ( ! is_array( $gate ) || ! isset( $gate[ $operator_id ] ) ) {
			return false;
		}
		$last = $gate[ $operator_id ];
		if ( is_string( $last ) && ctype_digit( $last ) ) {
			$last = (int) $last;
		}
		// A time far in the future (clock skew, tampering) would keep the gate open forever.
		return is_int( $last ) && $last >= $now - self::GATE_WINDOW && $last <= $now + self::GATE_SKEW;
	}

	/**
	 * Result array.
	 *
	 * @param bool   $block  Blocked.
	 * @param string $reason Reason constant.
	 * @return array{block: bool, reason: string}
	 */
	private static function result( $block, $reason ) {
		return array(
			'block'  => $block,
			'reason' => $reason,
		);
	}
}
