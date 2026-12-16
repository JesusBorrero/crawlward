<?php
/**
 * Suggestions to block a company's training bots.
 *
 * @package Crawlward
 */

namespace Crawlward\Rest;

use Crawlward\Data\Repository;
use Crawlward\Options;
use Crawlward\Policy\Writer;
use Crawlward\Referrals\Dismissals;
use Crawlward\Referrals\Report;
use Crawlward\Referrals\Suggestion;
use Crawlward\Registry\Index;

defined( 'ABSPATH' ) || exit;

/**
 * Shown on the Overview and Operators screens.
 */
class Suggestions {

	/**
	 * Registers the routes.
	 */
	public static function register() {
		Api::route( '/suggestions/(?P<operator>[a-z0-9-]+)/accept', \WP_REST_Server::EDITABLE, array( __CLASS__, 'accept' ), true );
		Api::route( '/suggestions/(?P<operator>[a-z0-9-]+)/dismiss', \WP_REST_Server::EDITABLE, array( __CLASS__, 'dismiss' ), true );
	}

	/**
	 * Blocks the bots that were shown and turns blocking on. The suggestion is worked out again: other bots than the
	 * person saw are never blocked.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array|\WP_Error
	 */
	public static function accept( $request ) {
		$body = Input::body( 'accept', $request->get_json_params() );
		if ( null === $body ) {
			return Api::invalid_input();
		}
		$suggestion = self::find( $request->get_url_params()['operator'] );
		if ( is_wp_error( $suggestion ) ) {
			return $suggestion;
		}
		$block = array_column( $suggestion['block'], 'id' );
		$shown = array_values( array_unique( array_map( 'strval', $body['block'] ) ) );
		if ( array() !== array_diff( $block, $shown ) || array() !== array_diff( $shown, $block ) ) {
			return Api::error( 'crawlward_suggestion_changed', __( 'This suggestion has changed. Please look at it again. Nothing was changed.', 'crawlward' ), 409 );
		}
		$settings = Options::settings();
		$policy   = Suggestion::policy( get_option( Options::POLICY ), Options::enforcing( $settings ), $block, Options::flag( $settings, 'rules_confirmed' ) );
		$saved    = Writer::save( $policy, true, isset( $body['confirm_seo_block'] ) ? $body['confirm_seo_block'] : array() );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		Api::saved();
		return self::response();
	}

	/**
	 * "Not now".
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array|\WP_Error
	 */
	public static function dismiss( $request ) {
		$suggestion = self::find( $request->get_url_params()['operator'] );
		if ( is_wp_error( $suggestion ) ) {
			return $suggestion;
		}
		if ( ! Dismissals::add( $suggestion['operator_id'], Api::now() ) ) {
			return Writer::not_saved();
		}
		Api::saved();
		return self::response();
	}

	/**
	 * A company's current suggestion. With a failed read it is as good as none: the guard then reports the failure.
	 *
	 * @param string $operator_id Company.
	 * @return array|\WP_Error
	 */
	private static function find( $operator_id ) {
		$all = array_column( self::current( Api::now() ), null, 'operator_id' );
		if ( ! isset( $all[ $operator_id ] ) || Repository::failed() ) {
			return Api::error( 'crawlward_no_suggestion', __( 'There is no such suggestion any more.', 'crawlward' ), 404 );
		}
		return $all[ $operator_id ];
	}

	/**
	 * The suggestions left, and whether blocking is on.
	 *
	 * @return array
	 */
	private static function response() {
		return array(
			'suggestions' => self::current( Api::now() ),
			'enforcement' => Writer::enforcement(),
		);
	}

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
		$index     = Index::read();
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
