<?php
/**
 * Checks that visitors from AI assistants can be counted on this site.
 *
 * @package Crawlward
 */

namespace Crawlward\Referrals;

use Crawlward\Cache\SelfTest;
use Crawlward\Data\Days;
use Crawlward\Data\Repository;
use Crawlward\FailSafe;
use Crawlward\Net\Loopback;
use Crawlward\Options;

defined( 'ABSPATH' ) || exit;

/**
 * A theme without wp_footer, an old cached page or a security plugin that closes the REST API stops all counting, and
 * every company would seem to send nobody. Runs with the cache self-test, and daily until it succeeds.
 */
class Check {

	/** Days in which a counted visit proves that counting works, whatever the check says. */
	const RECENT_DAYS = 7;

	/** Results a run can have. */
	const RESULTS = array( 'ok', 'no_script', 'endpoint_blocked', 'error' );

	/**
	 * Requests the home page and the endpoint and stores the outcome. Does nothing while counting is switched off.
	 *
	 * `broken` is the time of the first run that found counting broken; once it works again, reports restart on the
	 * first day with a visit (or today), so the days without counting never look like "sent nobody".
	 *
	 * @param int|null $now Unix time.
	 * @return array{result: string, time: ?int, broken: ?int}
	 */
	public static function run( $now = null ) {
		if ( ! Tracking::enabled() ) {
			return self::result();
		}
		$now    = null === $now ? time() : (int) $now;
		$result = self::probe();
		$broken = self::result()['broken'];
		if ( null !== $broken ) {
			$visit = Repository::first_referral_day( Days::today( $broken, wp_timezone() ) );
			if ( null !== $visit || 'ok' === $result ) {
				Tracking::restart( max( null === $visit ? Days::today( $now, wp_timezone() ) : $visit, (string) Tracking::since() ) );
				$broken = null;
			}
		} elseif ( 'broken' === self::decide( true, $result, self::recent_visit( $now ) ) ) {
			$broken = $now;
		}
		$run = array(
			'result' => $result,
			'time'   => $now,
			'broken' => $broken,
		);
		update_option( Options::REFERRAL_CHECK, $run, false );
		return $run;
	}

	/**
	 * Last stored run; result "unknown" before the first one.
	 *
	 * @return array{result: string, time: ?int, broken: ?int}
	 */
	public static function result() {
		$stored = get_option( Options::REFERRAL_CHECK );
		return array(
			'result' => isset( $stored['result'] ) && in_array( $stored['result'], self::RESULTS, true ) ? $stored['result'] : 'unknown',
			'time'   => isset( $stored['time'] ) ? Options::time( $stored['time'] ) : null,
			'broken' => isset( $stored['broken'] ) ? Options::time( $stored['broken'] ) : null,
		);
	}

	/**
	 * Whether counting works: off, working, broken or unconfirmed.
	 *
	 * @param int|null $now Unix time.
	 * @return string
	 */
	public static function status( $now = null ) {
		return self::decide( Tracking::enabled(), self::result()['result'], self::recent_visit( null === $now ? time() : (int) $now ) );
	}

	/**
	 * Pure: status from its parts. A real visit outweighs a failed check.
	 *
	 * @param bool   $enabled      The switch.
	 * @param string $result       Last check result.
	 * @param bool   $recent_visit Whether a visit was counted in the last RECENT_DAYS days.
	 * @return string
	 */
	public static function decide( $enabled, $result, $recent_visit ) {
		if ( ! $enabled ) {
			return 'off';
		}
		if ( 'ok' === $result || $recent_visit ) {
			return 'working';
		}
		return in_array( $result, array( 'no_script', 'endpoint_blocked' ), true ) ? 'broken' : 'unconfirmed';
	}

	/**
	 * Cron callback, with the cache self-test.
	 */
	public static function hook() {
		FailSafe::run( array( __CLASS__, 'run' ) );
	}

	/**
	 * Daily cron callback: tries again until a check succeeds.
	 */
	public static function daily() {
		FailSafe::run(
			function () {
				if ( 'ok' !== self::result()['result'] ) {
					self::run();
				}
			}
		);
	}

	/**
	 * The theme changed: it may not print the script.
	 */
	public static function on_theme_switch() {
		FailSafe::run( array( SelfTest::class, 'schedule_soon' ) );
	}

	/**
	 * Asks the site for its home page, as a visitor gets it, and the endpoint for its answer to an unknown source.
	 *
	 * @return string ok, no_script, endpoint_blocked or error (the site cannot be asked).
	 */
	private static function probe() {
		$page = Loopback::get( home_url( '/' ) );
		if ( is_wp_error( $page ) || 200 !== (int) wp_remote_retrieve_response_code( $page ) ) {
			return 'error';
		}
		if ( false === strpos( wp_remote_retrieve_body( $page ), Beacon::ID ) ) {
			return 'no_script';
		}
		$answer = Loopback::post(
			rest_url( Endpoint::REST_NAMESPACE . Endpoint::ROUTE ),
			array(
				'source' => 'crawlward-check',
				'path'   => '/',
			)
		);
		if ( is_wp_error( $answer ) ) {
			return 'error';
		}
		$data = json_decode( wp_remote_retrieve_body( $answer ), true );
		$ours = 400 === (int) wp_remote_retrieve_response_code( $answer ) && isset( $data['code'] ) && 'crawlward_unknown_source' === $data['code'];
		return $ours ? 'ok' : 'endpoint_blocked';
	}

	/**
	 * Whether a visit was counted in the last RECENT_DAYS days, today included.
	 *
	 * @param int $now Unix time.
	 * @return bool
	 */
	private static function recent_visit( $now ) {
		return null !== Repository::first_referral_day( Days::add( Days::today( $now, wp_timezone() ), 1 - self::RECENT_DAYS ) );
	}
}
