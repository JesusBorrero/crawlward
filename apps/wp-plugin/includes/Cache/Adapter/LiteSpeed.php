<?php
/**
 * LiteSpeed Cache (checked against 7.9.5).
 *
 * @package Crawlward
 */

namespace Crawlward\Cache\Adapter;

use Crawlward\Cache\Adapter;
use Crawlward\Cache\AdapterError;

defined( 'ABSPATH' ) || exit;

/**
 * Cache → Excludes → "Do Not Cache User Agents". LiteSpeed escapes the entries and writes them into .htaccess, where
 * the server itself reads them.
 */
class LiteSpeed implements Adapter {

	const KEY = 'cache-exc_useragents';

	/** {@inheritDoc} */
	public function id() {
		return 'litespeed-cache';
	}

	/** {@inheritDoc} */
	public function name() {
		return 'LiteSpeed Cache';
	}

	/** {@inheritDoc} */
	public function basename() {
		return 'litespeed-cache/litespeed-cache.php';
	}

	/** {@inheritDoc} */
	public function active() {
		return defined( 'LSCWP_V' ) && class_exists( '\LiteSpeed\Conf' );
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
		return array_values( (array) \LiteSpeed\Conf::cls()->conf( self::KEY ) );
	}

	/**
	 * Saves the list; LiteSpeed rewrites .htaccess itself. It reports failures only as admin notices, so the result is
	 * checked here.
	 *
	 * @param string[] $tokens New list.
	 * @throws AdapterError When .htaccess is read-only or the setting was not taken.
	 */
	public function write( array $tokens ) {
		if ( ! \LiteSpeed\Htaccess::cls()->writable() ) {
			throw new AdapterError( '.htaccess is not writable' );
		}
		\LiteSpeed\Conf::cls()->update_confs( array( self::KEY => array_values( $tokens ) ) );
		$saved = $this->current();
		if ( array() !== array_diff( $tokens, $saved ) || array() !== array_diff( $saved, $tokens ) ) {
			throw new AdapterError( 'LiteSpeed Cache did not save the setting' );
		}
	}
}
