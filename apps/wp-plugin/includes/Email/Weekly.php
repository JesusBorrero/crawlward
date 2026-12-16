<?php
/**
 * Plans and sends the weekly email.
 *
 * @package Crawlward
 */

namespace Crawlward\Email;

use Crawlward\Data\Days;
use Crawlward\FailSafe;
use Crawlward\Options;

defined( 'ABSPATH' ) || exit;

/**
 * A single event, planned again by every run: a weekly one would drift when the clocks change. It exists only while the
 * email is switched on.
 */
class Weekly {

	const HOOK = 'crawlward_weekly_email';

	/**
	 * Cron callback.
	 */
	public static function hook() {
		FailSafe::run(
			function () {
				self::run( time() );
			}
		);
	}

	/**
	 * Sends the email about the last complete week, at most once.
	 *
	 * @param int $now Unix time.
	 * @return string off, not_active, done, silent, sent or failed.
	 */
	public static function run( $now ) {
		wp_clear_scheduled_hook( self::HOOK );
		self::ensure( $now ); // First, so that a failure below never ends the series.
		if ( ! self::enabled( Options::settings() ) ) {
			return 'off';
		}
		$week = Week::last( $now, wp_timezone() );
		if ( $week['to'] < State::active_since( $now ) ) {
			return 'not_active';
		}
		$state = State::get();
		// A stored week in the future comes from a wrong clock and must not stop the email for years.
		if ( null !== $state['week'] && $state['week'] >= $week['from'] && $state['week'] <= Days::today( $now, wp_timezone() ) ) {
			return 'done';
		}
		// Before sending: a crash may cost one email, but never sends two.
		if ( ! State::update( array( 'week' => $week['from'] ) ) ) {
			return 'failed';
		}

		$digest   = Digest::from( Facts::collect( $week['from'], $week['to'], State::active_since( $now ), $now, true ), $state['suggested'] );
		$decision = $digest['quiet'] ? Silence::decide( $state['silence'], self::problems( $digest ) ) : null;
		// Companies without a suggestion are forgotten, so that a new one is worth telling. Unreadable: nothing is known.
		$suggested = 'unreadable' === $digest['lead'] ? $state['suggested'] : array_values( array_intersect( $state['suggested'], $digest['suggested_now'] ) );

		if ( null !== $decision && ! $decision['send'] ) {
			State::update( array( 'suggested' => $suggested ) );
			return 'silent';
		}
		$error   = self::deliver( $digest, null === $decision ? null : $decision['list'], 'week' );
		$changes = array(
			'suggested' => $suggested,
			'last'      => self::result( $now, $error ),
		);
		if ( null === $error ) {
			$changes['silence'] = null === $decision ? null : $decision['silence'];
			if ( null !== $digest['suggestion'] ) {
				$changes['suggested'][] = $digest['suggestion']['operator_id'];
			}
		}
		State::update( $changes );
		return null === $error ? 'sent' : 'failed';
	}

	/**
	 * Sends an email about the last 7 days now. Changes nothing but the last result.
	 *
	 * @param int $now Unix time.
	 * @return bool Whether WordPress accepted it.
	 */
	public static function test( $now ) {
		$digest = self::digest( $now, true );
		$error  = self::deliver( $digest, self::all_problems( $digest ), 'test' );
		State::update( array( 'last' => self::result( $now, $error ) ) );
		return null === $error;
	}

	/**
	 * The email as it would be now if nothing had been said before.
	 *
	 * @param int  $now  Unix time.
	 * @param bool $test The test email instead of the weekly one.
	 * @return array{letter: array, digest: array}
	 */
	public static function compose( $now, $test ) {
		$digest = self::digest( $now, $test );
		return array(
			'letter' => Letter::write( $digest, self::all_problems( $digest ), $test ? 'test' : 'week' ),
			'digest' => $digest,
		);
	}

	/**
	 * Makes sure the next email is planned for Monday morning in the site's time, or not at all. One that is overdue
	 * still has to run.
	 *
	 * @param int $now Unix time.
	 */
	public static function ensure( $now ) {
		$planned = wp_next_scheduled( self::HOOK );
		$wanted  = self::enabled( Options::settings() ) ? Week::next_run( $now, wp_timezone() ) : false;
		if ( $planned === $wanted || ( false !== $wanted && false !== $planned && $planned <= $now ) ) {
			return;
		}
		wp_clear_scheduled_hook( self::HOOK );
		if ( false !== $wanted ) {
			wp_schedule_single_event( $wanted, self::HOOK );
		}
	}

	/**
	 * Settings changed. Who switches the email on again should hear about everything.
	 *
	 * @param mixed $old_value Previous settings.
	 * @param mixed $new_value New settings.
	 */
	public static function on_settings_update( $old_value, $new_value ) {
		FailSafe::run(
			function () use ( $old_value, $new_value ) {
				if ( ! self::enabled( Options::merge_settings( $old_value ) ) && self::enabled( Options::merge_settings( $new_value ) ) ) {
					State::reset_messages();
				}
				self::ensure( time() );
			}
		);
	}

	/**
	 * Whether the email is switched on.
	 *
	 * @param array $settings Settings.
	 * @return bool
	 */
	private static function enabled( array $settings ) {
		return Options::flag( $settings, 'email_enabled' );
	}

	/**
	 * The last complete week, or the last 7 days for a test, as if nothing had been said before.
	 *
	 * @param int  $now  Unix time.
	 * @param bool $test Whether it is a test.
	 * @return array
	 */
	private static function digest( $now, $test ) {
		$today  = Days::today( $now, wp_timezone() );
		$period = $test ? array(
			'from' => Days::add( $today, 1 - Letter::TEST_DAYS ),
			'to'   => $today,
		) : Week::last( $now, wp_timezone() );
		return Digest::from( Facts::collect( $period['from'], $period['to'], State::active_since( $now ), $now, ! $test ), array() );
	}

	/**
	 * Codes of everything that is wrong. Numbers that could not be read are a problem themselves; the first sentence
	 * says it.
	 *
	 * @param array $digest Digest.
	 * @return string[]
	 */
	private static function problems( array $digest ) {
		$codes = array_column( Words::problems( $digest['warnings'] ), 'code' );
		return 'unreadable' === $digest['lead'] ? array_merge( $codes, array( 'unreadable' ) ) : $codes;
	}

	/**
	 * What a first quiet email lists; null for an ordinary one.
	 *
	 * @param array $digest Digest.
	 * @return string[]|null
	 */
	private static function all_problems( array $digest ) {
		return $digest['quiet'] ? self::problems( $digest ) : null;
	}

	/**
	 * Writes and sends in the site's language, whoever is logged in.
	 *
	 * @param array         $digest Digest.
	 * @param string[]|null $codes  Problems to list.
	 * @param string        $period `week` or `test`.
	 * @return string|null The reason when it was not accepted.
	 */
	private static function deliver( array $digest, $codes, $period ) {
		$switched = switch_to_locale( get_locale() );
		try {
			return Mailer::send( (string) get_option( 'admin_email' ), Letter::write( $digest, $codes, $period ) );
		} finally {
			if ( $switched ) {
				restore_previous_locale();
			}
		}
	}

	/**
	 * A result as State keeps it.
	 *
	 * @param int         $now   Unix time.
	 * @param string|null $error Reason of a failure.
	 * @return array{time: int, ok: bool, error: ?string}
	 */
	private static function result( $now, $error ) {
		return array(
			'time'  => (int) $now,
			'ok'    => null === $error,
			'error' => $error,
		);
	}
}
