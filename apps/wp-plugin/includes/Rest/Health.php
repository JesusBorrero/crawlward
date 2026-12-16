<?php
/**
 * Health routes.
 *
 * @package Crawlward
 */

namespace Crawlward\Rest;

use Crawlward\Cache\Integration;
use Crawlward\Cache\SelfTest;
use Crawlward\Health\Status;
use Crawlward\Health\Warnings;
use Crawlward\Llms\Check as LlmsCheck;
use Crawlward\Options;
use Crawlward\Referrals\Check as ReferralCheck;
use Crawlward\Referrals\Tracking;
use Crawlward\Registry\Index;
use Crawlward\Registry\Sync;

defined( 'ABSPATH' ) || exit;

/**
 * The facts, and running one check now. A check can take as long as two slow HTTP requests.
 */
class Health {

	/**
	 * Registers the routes.
	 */
	public static function register() {
		Api::route( '/health', \WP_REST_Server::READABLE, array( __CLASS__, 'response' ) );
		Api::route( '/health/checks/(?P<check>cache|cache_config|referrals|llms|registry)', \WP_REST_Server::EDITABLE, array( __CLASS__, 'check' ) );
	}

	/**
	 * The Health screen.
	 *
	 * @return array
	 */
	public static function response() {
		$status = Status::get( Api::now(), $_SERVER );
		$out    = array( 'warnings' => Warnings::from( $status, Api::now() ) ) + $status;
		unset( $out['facts'] );
		return $out;
	}

	/**
	 * Runs one check and answers with its outcome and the new state.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array
	 */
	public static function check( $request ) {
		// WordPress matches routes in any case.
		$outcome = self::run( strtolower( $request->get_url_params()['check'] ) );
		return array(
			'outcome' => $outcome,
			'health'  => self::response(),
		);
	}

	/**
	 * Runs one check. What is switched off is not checked.
	 *
	 * @param string $check Check name.
	 * @return string
	 */
	private static function run( $check ) {
		switch ( $check ) {
			case 'cache':
				return SelfTest::run( Api::now() )['result'];
			case 'cache_config':
				return self::configure_cache();
			case 'referrals':
				return Tracking::enabled() ? ReferralCheck::run( Api::now() )['result'] : 'disabled';
			case 'llms':
				return Options::flag( Options::settings(), 'llms_txt' ) ? LlmsCheck::run( Api::now() )['result'] : 'disabled';
			default:
				return Sync::run( Api::now() );
		}
	}

	/**
	 * Configures the cache plugins again or, with the switch off, finishes an undo that failed or is waiting.
	 *
	 * @return string ok, failed or disabled.
	 */
	private static function configure_cache() {
		$undo = false;
		foreach ( Integration::adapters() as $adapter ) {
			$undo = $undo || null !== Integration::record( $adapter->id() );
		}
		$on = ! is_multisite() && Options::flag( Options::settings(), Integration::SETTING );
		if ( ! $on && ! $undo ) {
			return 'disabled';
		}
		Integration::reconcile();
		$status  = Integration::status();
		$waiting = ! $on && in_array( true, array_column( $status['adapters'], 'pending_revert' ), true );
		$no_list = $on && array() === Index::read()['bots'];
		return $waiting || $no_list || array() !== Warnings::plugin_errors( $status ) ? 'failed' : 'ok';
	}
}
