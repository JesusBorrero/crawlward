<?php
/**
 * Live self-check: does the site's own /llms.txt come from Crawlward?
 *
 * @package Crawlward
 */

namespace Crawlward\Llms;

use Crawlward\FailSafe;
use Crawlward\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Runs when the switch turns on (in the background) and when the Health screen asks.
 */
class Check {

	const OPTION = 'crawlward_llms_check';

	const HOOK = 'crawlward_llms_check';

	/**
	 * Requests home_url( '/llms.txt' ) and stores the outcome: ours, other, missing or error.
	 *
	 * @param int|null $now Unix time.
	 * @return array{result: string, http: int, time: int}
	 */
	public static function run( $now = null ) {
		$response = wp_remote_get(
			home_url( '/llms.txt' ),
			array(
				'timeout'     => 5,
				'redirection' => 0,
				'sslverify'   => false,
			)
		);
		if ( is_wp_error( $response ) ) {
			$result = 'error';
			$http   = 0;
		} else {
			$http   = (int) wp_remote_retrieve_response_code( $response );
			$ours   = 'llms' === wp_remote_retrieve_header( $response, 'x-crawlward' );
			$result = 200 !== $http ? 'missing' : ( $ours ? 'ours' : 'other' );
		}
		$check = array(
			'result' => $result,
			'http'   => $http,
			'time'   => null === $now ? time() : (int) $now,
		);
		update_option( self::OPTION, $check, false );
		return $check;
	}

	/**
	 * Cron callback.
	 */
	public static function hook() {
		FailSafe::run( array( __CLASS__, 'run' ) );
	}

	/**
	 * Settings changed: drop the stored llms.txt; schedule a check when the switch went from off to on.
	 *
	 * @param mixed $old_value Previous settings.
	 * @param mixed $new_value New settings.
	 */
	public static function on_settings_update( $old_value, $new_value ) {
		FailSafe::run(
			function () use ( $old_value, $new_value ) {
				Content::flush();
				$was = Options::flag( Options::merge_settings( $old_value ), 'llms_txt' );
				$now = Options::flag( Options::merge_settings( $new_value ), 'llms_txt' );
				if ( ! $was && $now && false === wp_next_scheduled( self::HOOK ) ) {
					wp_schedule_single_event( time() + 5, self::HOOK );
				}
			}
		);
	}
}
