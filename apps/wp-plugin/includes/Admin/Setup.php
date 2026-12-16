<?php
/**
 * Opens setup by itself after the first activation, once.
 *
 * @package Crawlward
 */

namespace Crawlward\Admin;

use Crawlward\FailSafe;
use Crawlward\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Leaves a marker on activation; the next admin page follows it. The marker is an autoloaded option read from the
 * options WordPress has already loaded, so no admin page pays a query for it.
 */
class Setup {

	const MARKER = 'crawlward_open_setup';

	/** Seconds the marker is followed. */
	const LIFETIME = 60;

	/**
	 * Remembers that setup has to open, the first time the plugin is ever activated.
	 *
	 * @param bool|null $command_line Whether WP-CLI is activating; null = find out.
	 */
	public static function on_activation( $command_line = null ) {
		if ( false !== get_option( Options::ONBOARDING ) ) {
			return;
		}
		add_option( Options::ONBOARDING, array( 'completed_at' => null ), '', 'no' );
		if ( null === $command_line ) {
			$command_line = defined( 'WP_CLI' ) && WP_CLI;
		}
		if ( ! $command_line ) {
			update_option( self::MARKER, time(), true );
		}
	}

	/**
	 * The address to go to now, or null. Hooked through open().
	 *
	 * @return string|null
	 */
	public static function maybe_open() {
		$options = wp_load_alloptions();
		if ( ! isset( $options[ self::MARKER ] ) || self::sending() || wp_doing_ajax() || wp_doing_cron() || ! current_user_can( Page::CAPABILITY ) ) {
			return null;
		}
		delete_option( self::MARKER );
		$fresh = time() - (int) $options[ self::MARKER ] <= self::LIFETIME;
		return $fresh && ! isset( $_GET['activate-multi'] ) ? Page::url() : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only its presence matters.
	}

	/**
	 * Whether this request sends a form, which a redirect would lose.
	 *
	 * @return bool
	 */
	private static function sending() {
		return isset( $_SERVER['REQUEST_METHOD'] ) && 'GET' !== $_SERVER['REQUEST_METHOD'];
	}

	/**
	 * Goes to setup when it is time.
	 */
	public static function open() {
		$url = FailSafe::run( array( __CLASS__, 'maybe_open' ) );
		if ( null !== $url ) {
			wp_safe_redirect( $url );
			exit;
		}
	}
}
