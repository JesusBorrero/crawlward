<?php
/**
 * Plans and sends the weekly usage report (spec §4.11), only while the site's owner has switched it on.
 *
 * @package Crawlward
 */

namespace Crawlward\Ping;

use Crawlward\FailSafe;
use Crawlward\Lock;
use Crawlward\Options;

defined( 'ABSPATH' ) || exit;

/**
 * As the weekly email: a single event, planned again by every run. The first report goes a few minutes after the
 * switch is turned on, then every 7 days from there; a failed one is tried again a day later.
 */
class Weekly {

	const HOOK = 'crawlward_usage_ping';

	/** Seconds from switching on to the first report. */
	const FIRST_DELAY = 300;

	const INTERVAL = 604800;

	const RETRY = 86400;

	/** Reason recorded when the site's own numbers could not be read. */
	const UNREADABLE = "Could not read this site's numbers";

	/** Claimed while a run decides and sends, so two cron runs at once send one report. */
	const LOCK = 'crawlward_ping_lock';

	/** A claim older than this (seconds) belongs to a run that died. */
	const LOCK_TTL = 600;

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
	 * Sends the report when it is due, at most once.
	 *
	 * @param int $now Unix time.
	 * @return string off, busy, waiting, failed or sent.
	 */
	public static function run( $now ) {
		wp_clear_scheduled_hook( self::HOOK );
		if ( ! self::enabled( Options::settings() ) ) {
			State::forget();
			return 'off';
		}
		if ( ! Lock::take( self::LOCK, $now, self::LOCK_TTL ) ) {
			return 'busy'; // The other run plans the next one.
		}
		try {
			return self::attempt( $now );
		} finally {
			delete_option( self::LOCK );
		}
	}

	/**
	 * Body of run(), under the claim.
	 *
	 * @param int $now Unix time.
	 * @return string waiting|sent|failed
	 */
	private static function attempt( $now ) {
		$id    = State::renew();
		$state = State::get();
		if ( null === $id ) {
			self::plan( $now + self::RETRY );
			return 'failed';
		}
		if ( null === $state['due'] ) {
			if ( ! State::update( array( 'due' => $now + self::FIRST_DELAY ) ) ) {
				self::plan( $now + self::RETRY );
				return 'failed';
			}
			$state['due'] = $now + self::FIRST_DELAY;
		}
		if ( $now < $state['due'] ) {
			self::plan( $state['due'] );
			return 'waiting';
		}
		// Before sending, and planned before sending: a crash may cost one report, but never sends two or ends the series.
		$next = $now + self::INTERVAL;
		if ( ! State::update( array( 'due' => $next ) ) ) {
			self::plan( $now + self::RETRY );
			return 'failed';
		}
		self::plan( $next );

		$payload = Payload::collect( $now, $id );
		$error   = null === $payload ? self::UNREADABLE : Sender::send( $payload );
		$changes = array(
			'last' => array(
				'time'  => (int) $now,
				'ok'    => null === $error,
				'error' => $error,
			),
		);
		if ( null !== $error ) {
			$changes['due'] = $now + self::RETRY;
			self::plan( $changes['due'] );
		}
		if ( ! State::update( $changes ) && null !== $error ) {
			State::update( array( 'due' => $changes['due'] ) ); // At least the retry day, or the next try waits a week.
		}
		return null === $error ? 'sent' : 'failed';
	}

	/**
	 * Makes sure the next report is planned while the ping is on, and that nothing is kept while it is off. A planned
	 * run that is overdue still has to happen.
	 *
	 * @param int $now Unix time.
	 */
	public static function ensure( $now ) {
		if ( ! self::enabled( Options::settings() ) ) {
			wp_clear_scheduled_hook( self::HOOK );
			if ( false !== get_option( State::OPTION ) ) {
				State::forget();
			}
			return;
		}
		if ( null === State::renew() ) {
			return;
		}
		$due = State::get()['due'];
		if ( null === $due ) {
			$due = $now + self::FIRST_DELAY;
			if ( ! State::update( array( 'due' => $due ) ) ) {
				return; // Nothing stored to plan from; the next admin visit tries again.
			}
		}
		$planned = wp_next_scheduled( self::HOOK );
		if ( $planned === $due || ( false !== $planned && $planned <= $now ) ) {
			return;
		}
		self::plan( $due );
	}

	/**
	 * Settings changed: switching on makes a new ID, switching off forgets it.
	 *
	 * @param mixed $old_value Previous settings.
	 * @param mixed $new_value New settings.
	 */
	public static function on_settings_update( $old_value, $new_value ) {
		FailSafe::run(
			function () use ( $old_value, $new_value ) {
				$was = self::enabled( Options::merge_settings( $old_value ) );
				$is  = self::enabled( Options::merge_settings( $new_value ) );
				$now = time();
				if ( ! $was && $is ) {
					State::start( $now + self::FIRST_DELAY );
				} elseif ( $was && ! $is ) {
					State::forget();
				}
				self::ensure( $now );
			}
		);
	}

	/**
	 * Whether the ping is switched on.
	 *
	 * @param array $settings Settings.
	 * @return bool
	 */
	public static function enabled( array $settings ) {
		return Options::flag( $settings, 'usage_ping' );
	}

	/**
	 * Plans the one event, replacing any other.
	 *
	 * @param int $time Unix time.
	 */
	private static function plan( $time ) {
		wp_clear_scheduled_hook( self::HOOK );
		wp_schedule_single_event( $time, self::HOOK );
	}
}
