<?php
/**
 * WP Fastest Cache (checked against 1.5.7).
 *
 * @package Crawlward
 */

namespace Crawlward\Cache\Adapter;

use Crawlward\Cache\Adapter;
use Crawlward\Cache\AdapterError;

defined( 'ABSPATH' ) || exit;

/**
 * Exclude → User-Agent rules, stored as JSON and copied into .htaccess by WP Fastest Cache.
 */
class WpFastestCache implements Adapter {

	const OPTION = 'WpFastestCacheExclude';

	const START = '# Start WPFC Exclude';

	/** {@inheritDoc} */
	public function id() {
		return 'wp-fastest-cache';
	}

	/** {@inheritDoc} */
	public function name() {
		return 'WP Fastest Cache';
	}

	/** {@inheritDoc} */
	public function basename() {
		return 'wp-fastest-cache/wpFastestCache.php';
	}

	/** {@inheritDoc} */
	public function active() {
		$plugin = isset( $GLOBALS['wp_fastest_cache'] ) ? $GLOBALS['wp_fastest_cache'] : null;
		return is_object( $plugin ) && is_callable( array( $plugin, 'modify_htaccess_for_exclude' ) ) && is_callable( array( $plugin, 'excludeRules' ) );
	}

	/** {@inheritDoc} */
	public function problem() {
		return null;
	}

	/**
	 * WP Fastest Cache copies entries into .htaccess without escaping spaces, which would break the file.
	 *
	 * @param string $token Token.
	 * @return bool
	 */
	public function accepts( $token ) {
		return 1 === preg_match( '/^[A-Za-z0-9._\/-]+$/D', $token );
	}

	/** {@inheritDoc} */
	public function current() {
		return array_values( array_filter( array_map( array( __CLASS__, 'agent' ), self::rules() ), 'is_string' ) );
	}

	/**
	 * Saves the rules and has WP Fastest Cache update .htaccess. When that goes wrong both are put back.
	 *
	 * @param string[] $tokens New list.
	 * @throws AdapterError When a token is unsafe or .htaccess could not be updated.
	 */
	public function write( array $tokens ) {
		$rules   = self::rules();
		$present = $this->current();
		$new     = array();
		foreach ( array_diff( $tokens, $present ) as $token ) {
			if ( ! $this->accepts( $token ) ) {
				throw new AdapterError( 'a user agent contains characters WP Fastest Cache cannot store' );
			}
			$new[] = array(
				'prefix'  => 'contain',
				'content' => $token,
				'type'    => 'useragent',
			);
		}
		$kept = array_filter(
			$rules,
			function ( $rule ) use ( $tokens ) {
				$agent = self::agent( $rule );
				return null === $agent || in_array( $agent, $tokens, true );
			}
		);

		$plugin = $GLOBALS['wp_fastest_cache'];
		$file   = ( $plugin->is_subdirectory_install() ? $plugin->getABSPATH() : ABSPATH ) . '.htaccess';
		$before = is_readable( $file ) ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
		$served = false !== strpos( $before, self::START );
		if ( $served && ! is_writable( $file ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable
			throw new AdapterError( '.htaccess is not writable' );
		}

		$stored = get_option( self::OPTION );
		self::store( array_merge( array_values( $kept ), $new ) );
		if ( ! $served ) {
			return; // Pages are not served from .htaccess, or not yet: WP Fastest Cache writes the rules when they are.
		}
		$plugin->modify_htaccess_for_exclude();
		$after = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
		if ( false === strpos( $after, trim( $plugin->excludeRules() ) ) ) {
			file_put_contents( $file, $before ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- puts the user's .htaccess back.
			if ( false === $stored ) {
				delete_option( self::OPTION );
			} else {
				update_option( self::OPTION, $stored );
			}
			throw new AdapterError( '.htaccess could not be updated' );
		}
	}

	/**
	 * The stored rules of every type.
	 *
	 * @return array[]
	 * @throws AdapterError When they are not the list WP Fastest Cache writes.
	 */
	private static function rules() {
		$stored = get_option( self::OPTION );
		if ( false === $stored || '' === $stored || 'null' === $stored ) {
			return array();
		}
		$rules = is_string( $stored ) ? json_decode( $stored, true ) : null;
		if ( ! is_array( $rules ) ) {
			throw new AdapterError( 'WP Fastest Cache\'s exclusion rules are unreadable' );
		}
		return $rules;
	}

	/**
	 * Stores the rules the way WP Fastest Cache does.
	 *
	 * @param array[] $rules Rules.
	 */
	private static function store( array $rules ) {
		if ( array() === $rules ) {
			delete_option( self::OPTION );
		} else {
			update_option( self::OPTION, wp_json_encode( $rules ) );
		}
	}

	/**
	 * The user agent of a user agent rule.
	 *
	 * @param mixed $rule Rule.
	 * @return string|null
	 */
	private static function agent( $rule ) {
		return is_array( $rule ) && isset( $rule['type'], $rule['content'] ) && 'useragent' === $rule['type'] && is_string( $rule['content'] ) ? $rule['content'] : null;
	}
}
