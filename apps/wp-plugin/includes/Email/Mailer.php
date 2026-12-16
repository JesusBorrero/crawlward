<?php
/**
 * Hands a letter to WordPress's mail function.
 *
 * @package Crawlward
 */

namespace Crawlward\Email;

defined( 'ABSPATH' ) || exit;

/**
 * Whatever sends mail on this site, WordPress itself or a mail plugin, sends ours too. What we change for that is
 * undone afterwards, so other emails never notice.
 */
class Mailer {

	/** Characters kept of a reason. */
	const REASON = 300;

	/**
	 * Sends a letter as HTML with a text version.
	 *
	 * @param string $to     Recipient.
	 * @param array  $letter Letter::write().
	 * @return string|null Null when WordPress accepted it, else the reason.
	 */
	public static function send( $to, array $letter ) {
		$text   = Render::text( $letter );
		$reason = '';

		$add_text = function ( $phpmailer ) use ( $text ) {
			$phpmailer->AltBody = $text; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer's name.
		};
		$sender   = function ( $name ) {
			return 'WordPress' === $name ? 'Crawlward' : $name;
		};
		$failed   = function ( $error ) use ( &$reason ) {
			$reason = is_wp_error( $error ) ? $error->get_error_message() : '';
		};

		add_action( 'phpmailer_init', $add_text );
		add_filter( 'wp_mail_from_name', $sender, PHP_INT_MAX );
		add_action( 'wp_mail_failed', $failed );
		try {
			$accepted = wp_mail( $to, $letter['subject'], Render::html( $letter ), array( 'Content-Type: text/html; charset=UTF-8' ) );
		} catch ( \Throwable $e ) {
			$accepted = false;
			$reason   = $e->getMessage();
		} finally {
			remove_action( 'phpmailer_init', $add_text );
			remove_filter( 'wp_mail_from_name', $sender, PHP_INT_MAX );
			remove_action( 'wp_mail_failed', $failed );
		}
		return $accepted ? null : self::reason( $reason );
	}

	/**
	 * A reason fit to be stored and shown.
	 *
	 * @param string $reason Message of a mail library or server.
	 * @return string
	 */
	private static function reason( $reason ) {
		$reason = mb_substr( wp_check_invalid_utf8( sanitize_text_field( wp_check_invalid_utf8( (string) $reason, true ) ), true ), 0, self::REASON, 'UTF-8' );
		return '' === $reason ? __( 'WordPress gave no reason.', 'crawlward' ) : $reason;
	}
}
