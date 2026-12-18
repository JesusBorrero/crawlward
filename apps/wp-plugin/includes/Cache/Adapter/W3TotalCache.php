<?php
/**
 * W3 Total Cache (checked against 2.11.1).
 *
 * @package Crawlward
 */

namespace Crawlward\Cache\Adapter;

use Crawlward\Cache\Adapter;
use Crawlward\Cache\AdapterError;

defined( 'ABSPATH' ) || exit;

/**
 * Page Cache → "Rejected user agents". Plain text, case-insensitive, also written into the server rules of
 * "Disk: Enhanced" (W3 Total Cache escapes it).
 */
class W3TotalCache implements Adapter {

	const KEY = 'pgcache.reject.ua';

	/** {@inheritDoc} */
	public function id() {
		return 'w3-total-cache';
	}

	/** {@inheritDoc} */
	public function name() {
		return 'W3 Total Cache';
	}

	/** {@inheritDoc} */
	public function basename() {
		return 'w3-total-cache/w3-total-cache.php';
	}

	/** {@inheritDoc} */
	public function active() {
		return defined( 'W3TC_VERSION' ) && class_exists( '\W3TC\Config' );
	}

	/** {@inheritDoc} */
	public function problem() {
		return null;
	}

	/**
	 * Every plain token works.
	 *
	 * @param string $token Token.
	 * @return bool
	 */
	public function accepts( $token ) {
		return true;
	}

	/** {@inheritDoc} */
	public function current() {
		return array_values( ( new \W3TC\Config() )->get_array( self::KEY ) );
	}

	/**
	 * Saves the list, then rewrites the page cache's server rules.
	 *
	 * @param string[] $tokens New list.
	 * @throws AdapterError When the configuration or the rules could not be written.
	 */
	public function write( array $tokens ) {
		$config = new \W3TC\Config();
		$config->set( self::KEY, array_values( $tokens ) );
		$config->save();
		if ( method_exists( '\W3TC\Dispatcher', 'reset_config' ) ) {
			\W3TC\Dispatcher::reset_config();
		}
		$saved = $this->current();
		if ( array() !== array_diff( $tokens, $saved ) || array() !== array_diff( $saved, $tokens ) ) { // Removed bots too.
			throw new AdapterError( 'W3 Total Cache did not save the setting' );
		}
		if ( ! $config->get_boolean( 'pgcache.enabled' ) ) {
			return; // Its rules are written when the user turns the page cache on.
		}
		$notice = method_exists( '\W3TC\Util_Rule', 'nginx_rules_file_fingerprint' ) && method_exists( '\W3TC\Util_Rule', 'finalize_nginx_restart_notice_after_environment_fix' );
		$before = $notice ? \W3TC\Util_Rule::nginx_rules_file_fingerprint() : null;
		try {
			( new \W3TC\PgCache_Environment() )->fix_on_wpadmin_request( $config, true );
		} catch ( \W3TC\Util_Environment_Exceptions $e ) {
			throw new AdapterError( trim( wp_strip_all_tags( $e->getCombinedMessage() ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- recorded, never printed.
		}
		if ( $notice ) {
			\W3TC\Util_Rule::finalize_nginx_restart_notice_after_environment_fix( $before ); // Tells the user to reload nginx.
		}
	}
}
