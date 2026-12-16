<?php
/**
 * Suggestions to block a company's training bots.
 *
 * @package Crawlward
 */

namespace Crawlward\Rest;

use Crawlward\Options;
use Crawlward\Referrals\Dismissals;
use Crawlward\Referrals\Report;
use Crawlward\Referrals\Suggestion;

defined( 'ABSPATH' ) || exit;

/**
 * Shown on the Overview and Operators screens.
 */
class Suggestions {

	/**
	 * The suggestions to show now, dismissed ones left out. `keep` names only bots that stay allowed if the owner
	 * accepts: saved rules that come back with it may block some.
	 *
	 * @param int $now Unix time.
	 * @return array[]
	 */
	public static function current( $now ) {
		$stored    = get_option( Options::POLICY );
		$settings  = Options::settings();
		$index     = get_option( Options::REGISTRY_INDEX );
		$dismissed = Dismissals::active( $now );
		$out       = array();
		foreach ( Report::suggestions( $now ) as $suggestion ) {
			if ( in_array( $suggestion['operator_id'], $dismissed, true ) ) {
				continue;
			}
			$after = new Catalog( $index, Suggestion::policy( $stored, Options::enforcing( $settings ), $suggestion['block'], Options::flag( $settings, 'rules_confirmed' ) ) );
			$bots  = $after->bots();
			$keep  = array_filter(
				$suggestion['keep'],
				function ( $id ) use ( $after, $bots ) {
					return isset( $bots[ $id ] ) && 'allow' === $after->rule( $id, $bots[ $id ]['category'] )['action'];
				}
			);

			$suggestion['block'] = $after->refs( $suggestion['block'] );
			$suggestion['keep']  = $after->refs( $keep );
			$out[]               = $suggestion;
		}
		return $out;
	}
}
