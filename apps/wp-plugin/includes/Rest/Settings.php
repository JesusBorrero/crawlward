<?php
/**
 * Settings and onboarding routes.
 *
 * @package Crawlward
 */

namespace Crawlward\Rest;

use Crawlward\Cache\Integration;
use Crawlward\Data\Retention;
use Crawlward\Options;
use Crawlward\Policy\Policy;
use Crawlward\Policy\Writer;

defined( 'ABSPATH' ) || exit;

/**
 * The blocking switch is not a setting here; it belongs to the rules.
 */
class Settings {

	/** On/off settings the screens show. */
	const FLAGS = array( 'email_enabled', 'usage_ping', 'llms_txt', 'registry_sync', 'cache_autoconfig', 'referral_tracking' );

	/**
	 * Registers the routes.
	 */
	public static function register() {
		Api::route( '/settings', \WP_REST_Server::READABLE, array( __CLASS__, 'values' ) );
		Api::route( '/settings', \WP_REST_Server::EDITABLE, array( __CLASS__, 'save' ) );
		Api::route( '/onboarding', \WP_REST_Server::READABLE, array( __CLASS__, 'onboarding' ) );
		Api::route( '/onboarding', \WP_REST_Server::EDITABLE, array( __CLASS__, 'save_onboarding' ) );
	}

	/**
	 * The public settings with real types, whatever WP-CLI or older code stored.
	 *
	 * @return array
	 */
	public static function values() {
		$settings = Options::settings();
		$header   = null;
		foreach ( Input::TRUSTED_HEADERS as $name ) {
			if ( is_string( $settings['trusted_header'] ) && strtolower( trim( $settings['trusted_header'] ) ) === strtolower( $name ) ) {
				$header = $name;
			}
		}
		$out = array(
			'retention_days' => Retention::days( $settings ),
			'trusted_header' => $header,
		);
		foreach ( self::FLAGS as $flag ) {
			$out[ $flag ] = Options::flag( $settings, $flag );
		}
		return $out;
	}

	/**
	 * Saves the settings sent. A cache plugin can refuse its part although the setting is saved, so its state is returned.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array|\WP_Error
	 */
	public static function save( $request ) {
		$body = Input::body( 'settings-patch', $request->get_json_params() );
		if ( null === $body ) {
			return Api::invalid_input();
		}
		if ( ! Options::update_settings( $body ) ) {
			return self::not_saved();
		}
		return array(
			'settings' => self::values(),
			'cache'    => self::cache(),
		);
	}

	/**
	 * What the first-run steps show.
	 *
	 * @return array
	 */
	public static function onboarding() {
		return array(
			'completed_at' => self::completed_at(),
			'cache'        => self::cache(),
			'presets'      => self::presets(),
			'enforcement'  => Writer::enforcement(),
			'settings'     => self::values(),
		);
	}

	/**
	 * Marks the first-run steps as done, keeping the first time, or as not done.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array|\WP_Error
	 */
	public static function save_onboarding( $request ) {
		$body = Input::body( 'onboarding', $request->get_json_params() );
		if ( null === $body ) {
			return Api::invalid_input();
		}
		$before = self::completed_at();
		$time   = $body['completed'] ? ( null === $before ? Api::now() : $before ) : null;
		update_option( Options::ONBOARDING, array( 'completed_at' => $time ), false );
		return self::completed_at() === $time ? self::onboarding() : self::not_saved();
	}

	/**
	 * Cache plugin status, with header maps that stay maps when empty.
	 *
	 * @return array
	 */
	public static function cache() {
		$status = Integration::status();
		foreach ( $status['selftest']['pages'] as $i => $page ) {
			$status['selftest']['pages'][ $i ]['cache_headers'] = (object) ( isset( $page['cache_headers'] ) ? $page['cache_headers'] : array() );
		}
		return $status;
	}

	/**
	 * The three presets, for the browser.
	 *
	 * @return array<string,array>
	 */
	public static function presets() {
		$out = array();
		foreach ( Policy::NAMES as $name ) {
			$out[ $name ] = Writer::present( Policy::preset( $name ) );
		}
		return $out;
	}

	/**
	 * When the first-run steps were completed.
	 *
	 * @return int|null
	 */
	private static function completed_at() {
		$stored = get_option( Options::ONBOARDING );
		return isset( $stored['completed_at'] ) && is_int( $stored['completed_at'] ) ? $stored['completed_at'] : null;
	}

	/**
	 * The answer when a value did not stick.
	 *
	 * @return \WP_Error
	 */
	private static function not_saved() {
		return Api::error( 'crawlward_not_saved', __( 'WordPress could not save the change.', 'crawlward' ), 500 );
	}
}
