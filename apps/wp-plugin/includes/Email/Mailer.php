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
	 * @return string|null Null when WordPress accepted it, else the reason, which may be empty.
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
		// Broken bytes become U+FFFD: asked to strip them, WordPress 6.4 turns the whole text into ''.
		$valid = htmlspecialchars_decode( htmlspecialchars( (string) $reason, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8' ), ENT_NOQUOTES );
		return mb_substr( sanitize_text_field( $valid ), 0, self::REASON, 'UTF-8' );
	}
}
