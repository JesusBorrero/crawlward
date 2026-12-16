<?php
/**
 * Planning and sending the weekly email.
 *
 * @package Crawlward
 * phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer's names.
 * phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a hostile message on purpose.
 */

namespace Crawlward\Tests\Integration;

use Crawlward\Email\Mailer;
use Crawlward\Email\State;
use Crawlward\Email\Weekly;
use Crawlward\Lifecycle\Activator;
use Crawlward\Lifecycle\Deactivator;
use Crawlward\Options;
use Crawlward\Plugin;
use Crawlward\Policy\Policy;
use Crawlward\Referrals\Dismissals;

class EmailWeeklyTest extends RestCase {

	const MONDAY = '2026-12-14 08:00:05 UTC';

	public function set_up() {
		parent::set_up();
		reset_phpmailer_instance();
		wp_clear_scheduled_hook( Weekly::HOOK );
		add_filter( 'pre_option_admin_email', array( __CLASS__, 'anna' ) );
		add_filter( 'wp_mail_from', array( __CLASS__, 'sender' ) ); // PHPMailer refuses wordpress@localhost.
		update_option( 'blogname', 'My Bakery Blog' );
		update_option( Options::REFERRAL_CHECK, array( 'result' => 'ok' ), false );
		$this->settings( array( 'email_enabled' => true ) );
		State::update( array( 'active_since' => '2026-10-01' ) );
	}

	public function tear_down() {
		update_option( 'timezone_string', '' );
		update_option( 'gmt_offset', 0 );
		reset_phpmailer_instance();
		wp_clear_scheduled_hook( Weekly::HOOK );
		parent::tear_down();
	}

	public static function anna() {
		return 'anna@mybakery.example';
	}

	public static function sender() {
		return 'wordpress@mybakery.example';
	}

	private static function moment( $time ) {
		return strtotime( $time );
	}

	/** The weekly run, with totals that are up to date. */
	private function run_at( $time ) {
		update_option( Options::ROLLUP_STATUS, array( 'finished' => self::moment( $time ) - 10 ) );
		return Weekly::run( self::moment( $time ) );
	}

	private static function sent() {
		return count( tests_retrieve_phpmailer_instance()->mock_sent );
	}

	/** One day in the totals. */
	private function day( $day, $bot = 'gptbot', $operator = 'openai', array $more = array() ) {
		global $wpdb;
		$wpdb->insert(
			$this->table( 'daily_bot' ),
			$more + array(
				'day'         => $day,
				'bot_id'      => $bot,
				'operator_id' => $operator,
				'category'    => 'training',
				'verified'    => 5,
				'delivered'   => 5,
			)
		);
	}

	private static function next_local( $format = 'D Y-m-d H:i' ) {
		$next = wp_next_scheduled( Weekly::HOOK );
		return false === $next ? null : wp_date( $format, $next );
	}

	public function test_off_sends_nothing() {
		$this->day( '2026-12-08' );
		$this->settings( array( 'email_enabled' => false ) );
		$this->assertSame( 'off', $this->run_at( self::MONDAY ) );
		Plugin::admin_init();
		$this->assertSame( 0, self::sent() );
		$this->assertNull( self::next_local() );
		$this->assertNull( State::get()['week'] );
	}

	public function test_switching_on_and_off() {
		$this->settings( array( 'email_enabled' => false ) );
		State::update(
			array(
				'week'      => '2026-12-07',
				'silence'   => array( 'cron' ),
				'suggested' => array( 'openai' ),
			)
		);
		$this->assertNull( self::next_local() );
		$this->assertSame( 200, $this->post( '/settings', array( 'email_enabled' => true ) )->get_status() );
		$this->assertSame( 'Mon 08:00', self::next_local( 'D H:i' ) );
		$this->assertSame( array( '2026-12-07', null, array() ), array( State::get()['week'], State::get()['silence'], State::get()['suggested'] ) );

		State::update( array( 'suggested' => array( 'openai' ) ) );
		$this->post( '/settings', array( 'usage_ping' => true ) );
		$this->assertSame( array( 'openai' ), State::get()['suggested'], 'another setting' );

		$this->post( '/settings', array( 'email_enabled' => false ) );
		$this->assertNull( self::next_local() );
		$this->settings( array( 'email_enabled' => 'yes' ) ); // As WP-CLI writes it.
		$this->assertSame( 'Mon 08:00', self::next_local( 'D H:i' ) );
	}

	public function test_planned_in_site_time() {
		update_option( 'timezone_string', 'Europe/Madrid' );
		$now = self::moment( '2026-12-16 10:00:00 UTC' );
		Weekly::ensure( $now );
		$this->assertSame( 'Mon 2026-12-21 08:00', self::next_local() );

		update_option( 'timezone_string', '' );
		update_option( 'gmt_offset', 5.5 );
		Weekly::ensure( $now );
		$this->assertSame( 'Mon 2026-12-21 08:00', self::next_local() );
		$this->assertSame( self::moment( '2026-12-21 02:30:00 UTC' ), wp_next_scheduled( Weekly::HOOK ) );

		Weekly::ensure( self::moment( '2026-12-22 10:00:00 UTC' ) );
		$this->assertSame( self::moment( '2026-12-21 02:30:00 UTC' ), wp_next_scheduled( Weekly::HOOK ), 'overdue: still has to run' );

		Deactivator::deactivate();
		$this->assertNull( self::next_local() );
		Activator::activate( false );
		$this->assertSame( 'Mon 08:00', self::next_local( 'D H:i' ) );
	}

	public function test_hook_is_registered() {
		$this->assertNotFalse( has_action( Weekly::HOOK, array( Weekly::class, 'hook' ) ) );
		$this->assertNotFalse( has_action( 'update_option_' . Options::SETTINGS, array( Weekly::class, 'on_settings_update' ) ) );
	}

	public function test_sends_once() {
		$this->day( '2026-12-08' );
		$this->assertSame( 'sent', $this->run_at( self::MONDAY ) );
		$mail = tests_retrieve_phpmailer_instance();
		$this->assertSame( 1, self::sent() );
		$this->assertSame( 'anna@mybakery.example', $mail->get_recipient( 'to' )->address );
		$this->assertSame( 'OpenAI read 5 pages, sent no visitors · My Bakery Blog', $mail->Subject );
		$this->assertStringContainsString( '<h1', $mail->Body );
		$this->assertStringContainsString( 'OpenAI: 5 pages read', $mail->AltBody );
		$this->assertStringContainsString( 'multipart/alternative', $mail->get_sent()->header );
		$this->assertSame( 'Crawlward', $mail->FromName );
		$this->assertSame(
			array(
				'time'  => self::moment( self::MONDAY ),
				'ok'    => true,
				'error' => null,
			),
			State::get()['last']
		);
		$this->assertSame( 'Mon 2026-12-21 08:00', self::next_local() );

		$this->assertSame( 'done', Weekly::run( self::moment( self::MONDAY ) + 60 ) );
		$this->assertSame( 'done', $this->run_at( '2026-12-17 10:00:00 UTC' ) );
		$this->assertSame( 1, self::sent() );
	}

	public function test_late_runs() {
		foreach ( array( '2026-11-17', '2026-11-24', '2026-12-01', '2026-12-08' ) as $day ) {
			$this->day( $day );
		}
		State::update( array( 'week' => '2026-11-09' ) );
		$this->assertSame( 'sent', $this->run_at( '2026-12-17 10:00:00 UTC' ) );
		$this->assertStringContainsString( '7–13 December', tests_retrieve_phpmailer_instance()->AltBody );
		$this->assertSame( 'done', $this->run_at( '2026-12-17 11:00:00 UTC' ) );
		$this->assertSame( 1, self::sent() );
	}

	public function test_a_wrong_clock_does_not_silence_it_for_years() {
		$this->day( '2026-12-08' );
		State::update( array( 'week' => '2031-01-06' ) );
		$this->assertSame( 'sent', $this->run_at( self::MONDAY ) );
	}

	public function test_not_active_yet() {
		State::update( array( 'active_since' => '2026-12-14' ) );
		$this->assertSame( 'not_active', $this->run_at( self::MONDAY ) );
		$this->assertSame( 0, self::sent() );
		$this->assertNull( State::get()['week'] );
		$this->assertSame( 'Mon 2026-12-21 08:00', self::next_local() );
		$this->assertSame( 'sent', $this->run_at( '2026-12-21 08:00:05 UTC' ) );
	}

	/** Each week changes what is wrong with the site; the rules option is the easiest to damage. */
	public function test_quiet_weeks() {
		$mail = function () {
			return tests_retrieve_phpmailer_instance()->AltBody;
		};
		$this->day( '2026-11-01' );
		$this->assertSame( 'sent', $this->run_at( '2026-12-14 08:01:00 UTC' ) );
		$this->assertStringContainsString( "We'll write again when one does.", $mail() );
		$this->assertSame( 'silent', $this->run_at( '2026-12-21 08:01:00 UTC' ) );

		update_option( Options::POLICY, 'damaged' );
		$this->assertSame( 'sent', $this->run_at( '2026-12-28 08:01:00 UTC' ) );
		$this->assertStringContainsString( 'Your rules are damaged', $mail() );
		$this->assertSame( 1, substr_count( $mail(), 'tab=rules' ) + substr_count( $mail(), 'tab=health' ), 'only the new problem' );
		$this->assertSame( 'silent', $this->run_at( '2027-01-04 08:01:00 UTC' ) );
		$this->assertContains( 'policy_invalid', State::get()['silence'] );

		$this->day( '2027-01-05' );
		$this->assertSame( 'sent', $this->run_at( '2027-01-11 08:01:00 UTC' ) );
		$this->assertNull( State::get()['silence'] );
		$this->assertSame( 'sent', $this->run_at( '2027-01-18 08:01:00 UTC' ) );
		$this->assertStringContainsString( 'Your rules are damaged', $mail(), 'a new silence lists everything again' );
		$this->assertSame( 4, self::sent() );
	}

	public function test_unreadable_week() {
		$this->day( '2026-12-08' );
		$this->day( '2026-12-15' );
		State::update( array( 'suggested' => array( 'openai' ) ) );
		$repair = $this->break_table( 'daily_bot' );
		$this->assertSame( 'sent', $this->run_at( self::MONDAY ) );
		$mail = tests_retrieve_phpmailer_instance();
		$this->assertSame( 'Visit data could not be read · My Bakery Blog', $mail->Subject );
		$this->assertStringContainsString( 'so there are no numbers for last week.', $mail->AltBody );
		$this->assertStringNotContainsString( 'pages read', $mail->AltBody );
		$this->assertContains( 'unreadable', State::get()['silence'] );
		$this->assertSame( 'silent', $this->run_at( '2026-12-21 08:01:00 UTC' ) );
		$this->assertSame( array( 'openai' ), State::get()['suggested'], 'nothing is known about them' );
		$repair();
	}

	public function test_suggestion_once() {
		foreach ( array( '2026-12-01', '2026-12-08', '2026-12-15', '2026-12-22', '2026-12-29', '2027-01-05' ) as $day ) {
			$this->day(
				$day,
				'gptbot',
				'openai',
				array(
					'verified'  => 500,
					'delivered' => 500,
				)
			);
		}
		$suggests = function ( $time ) {
			$this->assertSame( 'sent', $this->run_at( $time . ' 08:01:00 UTC' ) );
			return false !== strpos( tests_retrieve_phpmailer_instance()->AltBody, 'You can block its training bots.' );
		};
		$this->assertTrue( $suggests( '2026-12-14' ) );
		$this->assertSame( array( 'openai' ), State::get()['suggested'] );
		$this->assertFalse( $suggests( '2026-12-21' ) );

		Dismissals::add( 'openai', self::moment( '2026-12-22 10:00:00 UTC' ) );
		$this->assertFalse( $suggests( '2026-12-28' ) );
		$this->assertSame( array(), State::get()['suggested'], 'it went away' );
		delete_option( Options::DISMISSED );
		$this->assertTrue( $suggests( '2027-01-04' ) );
	}

	/** @dataProvider failures */
	public function test_failed_send( $hook, callable $sabotage, $reason ) {
		$this->day( '2026-12-01', 'gptbot', 'openai', array( 'delivered' => 500 ) );
		$this->day( '2026-12-08', 'gptbot', 'openai', array( 'delivered' => 500 ) );
		State::update(
			array(
				'silence'   => array( 'proxy' ),
				'suggested' => array( 'bytedance' ),
			)
		);
		add_filter( $hook, $sabotage );
		$this->assertSame( 'failed', $this->run_at( self::MONDAY ) );
		remove_filter( $hook, $sabotage );
		$state = State::get();
		$this->assertSame(
			array(
				'time'  => self::moment( self::MONDAY ),
				'ok'    => false,
				'error' => $reason,
			),
			$state['last']
		);
		$this->assertSame( array( array( 'proxy' ), array() ), array( $state['silence'], $state['suggested'] ) );
		$this->assertSame( 'Mon 2026-12-21 08:00', self::next_local() );
		$this->assert_no_trace();
	}

	public function failures() {
		return array(
			'a mail plugin says no'     => array( 'pre_wp_mail', '__return_false', 'WordPress gave no reason.' ),
			'a mail plugin breaks'      => array(
				'wp_mail',
				function () {
					throw new \RuntimeException( 'No route to host' );
				},
				'No route to host',
			),
			'WordPress can not send it' => array(
				'pre_wp_mail',
				function () {
					do_action( 'wp_mail_failed', new \WP_Error( 'wp_mail_failed', 'Could not instantiate mail function.' ) );
					return false;
				},
				'Could not instantiate mail function.',
			),
		);
	}

	/** A mail of someone else after ours. */
	private function assert_no_trace() {
		reset_phpmailer_instance();
		$this->assertTrue( wp_mail( 'bob@example.org', 'Hello', 'Plain words' ) );
		$mail = tests_retrieve_phpmailer_instance();
		$this->assertSame( array( 'WordPress', '', 'text/plain' ), array( $mail->FromName, $mail->AltBody, $mail->ContentType ) );
	}

	public function test_leaves_no_trace() {
		$this->day( '2026-12-08' );
		$this->run_at( self::MONDAY );
		$this->assert_no_trace();
	}

	public function test_keeps_a_chosen_sender_name() {
		$name = function () {
			return 'Anna';
		};
		add_filter( 'wp_mail_from_name', $name );
		Weekly::test( self::moment( self::MONDAY ) );
		$this->assertSame( 'Anna', tests_retrieve_phpmailer_instance()->FromName );
	}

	public function test_mailer_cleans_the_reason() {
		$fail = function () {
			throw new \RuntimeException( "<b>SMTP</b>\n" . str_repeat( 'x', 900 ) . "\xC3\x28" );
		};
		add_filter( 'wp_mail', $fail );
		$error = Mailer::send(
			'anna@mybakery.example',
			Weekly::compose( self::moment( self::MONDAY ), false )['letter']
		);
		$this->assertStringStartsWith( 'SMTP xxx', $error );
		$this->assertLessThanOrEqual( 300, strlen( $error ) );
		$this->assertNotFalse( wp_json_encode( $error ) );
	}

	public function test_site_language() {
		$this->day( '2026-12-08' );
		update_option( 'WPLANG', 'de_DE' );
		$before            = isset( $GLOBALS['locale'] ) ? $GLOBALS['locale'] : null;
		$GLOBALS['locale'] = 'de_DE';
		$person            = function () {
			// As on an admin request of someone with another language.
			return 'en_US';
		};
		add_filter( 'determine_locale', $person, 5 );
		$mark = function ( $text, $single, $domain = '' ) {
			return in_array( 'crawlward', array( $single, $domain ), true ) || 'Settings' === $single ? $text . '@' . determine_locale() : $text;
		};
		add_filter( 'gettext', $mark, 10, 3 );
		Weekly::test( self::moment( self::MONDAY ) );
		remove_filter( 'gettext', $mark );
		$after = determine_locale();
		remove_filter( 'determine_locale', $person, 5 );
		$GLOBALS['locale'] = $before;
		delete_option( 'WPLANG' );
		$mail = tests_retrieve_phpmailer_instance();
		$this->assertStringContainsString( '@de_DE', $mail->Subject );
		$this->assertStringContainsString( '@de_DE', $mail->AltBody );
		$this->assertStringNotContainsString( '@en_US', $mail->Subject . $mail->AltBody . $mail->Body );
		$this->assertStringContainsString( 'lang="de-DE"', $mail->Body );
		$this->assertSame( 'en_US', $after );
	}

	public function test_test_email() {
		$now = self::moment( '2026-12-16 10:00:00 UTC' );
		$this->settings( array( 'email_enabled' => false ) );
		$state = array(
			'active_since' => '2026-12-01',
			'week'         => '2026-12-07',
			'silence'      => array( 'proxy' ),
			'suggested'    => array( 'openai' ),
			'last'         => null,
		);
		State::update( $state );
		$this->day( '2026-12-09' );
		$this->assertTrue( Weekly::test( $now ) );
		$mail = tests_retrieve_phpmailer_instance();
		$this->assertSame( 'Test: No AI bot visited in the last 7 days · My Bakery Blog', $mail->Subject, 'the 9th is the eighth day' );
		$this->day( '2026-12-10' );
		Weekly::test( $now );
		$this->assertSame( 'Test: OpenAI read 5 pages, sent no visitors · My Bakery Blog', $mail->Subject );
		$this->assertStringContainsString( '10–16 December', $mail->AltBody );
		$this->assertSame(
			array_merge(
				$state,
				array(
					'last' => array(
						'time'  => $now,
						'ok'    => true,
						'error' => null,
					),
				)
			),
			State::get()
		);
		$this->assertNull( self::next_local() );

		State::update( array( 'active_since' => '2026-12-16' ) );
		$this->insert_event( array( 'ts' => '2026-12-16 09:59:00' ) );
		update_option( Options::ROLLUP_STATUS, array() );
		Weekly::test( $now );
		$this->assertStringContainsString( 'OpenAI read you most since 16 December: 1 page', $mail->AltBody );
	}

	public function test_test_email_fails() {
		add_filter( 'pre_wp_mail', '__return_false' );
		$this->assertFalse( Weekly::test( self::moment( self::MONDAY ) ) );
		$this->assertFalse( State::get()['last']['ok'] );
	}

	public function test_blocking_at_work() {
		$this->day(
			'2026-12-08',
			'bytespider',
			'bytedance',
			array(
				'delivered' => 0,
				'verified'  => 320,
				'blocked'   => 320,
			)
		);
		$this->settings( array( 'enforce' => true ) );
		update_option( Options::POLICY, Policy::preset( 'strict' ) );
		$this->run_at( self::MONDAY );
		$mail = tests_retrieve_phpmailer_instance();
		$this->assertSame( '320 bot visits turned away · My Bakery Blog', $mail->Subject );
		$this->assertStringContainsString( 'Crawlward turned away 320 bot visits last week, all of them from ByteDance.', $mail->AltBody );
	}
}
