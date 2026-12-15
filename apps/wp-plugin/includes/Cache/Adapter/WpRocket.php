<?php
/**
 * WP Rocket (checked against 3.24.4).
 *
 * @package Crawlward
 */

namespace Crawlward\Cache\Adapter;

use Crawlward\Cache\Adapter;
use Crawlward\Cache\AdapterError;
use Crawlward\Cache\Integration;

defined( 'ABSPATH' ) || exit;

/**
 * "Never Cache User Agent(s)", through the rocket_cache_reject_ua filter: nothing is stored in WP Rocket's options.
 * WP Rocket calls the filter only when it writes its configuration file and .htaccess, never on a visit.
 */
class WpRocket implements Adapter {

	const ID = 'wp-rocket';

	/**
	 * Our tokens as of this request's write; null = those in the stored record.
	 *
	 * @var string[]|null
	 */
	public static $ours = null;

	/** {@inheritDoc} */
	public function id() {
		return self::ID;
	}

	/** {@inheritDoc} */
	public function name() {
		return 'WP Rocket';
	}

	/** {@inheritDoc} */
	public function basename() {
		return 'wp-rocket/wp-rocket.php';
	}

	/** {@inheritDoc} */
	public function active() {
		return defined( 'WP_ROCKET_VERSION' ) && function_exists( 'rocket_generate_config_file' );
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
		return array_values( array_unique( array_merge( self::own(), self::ours() ) ) );
	}

	/**
	 * Regenerates WP Rocket's files with the new tokens.
	 *
	 * @param string[] $tokens New list.
	 * @throws AdapterError When a file could not be written.
	 */
	public function write( array $tokens ) {
		self::$ours = array_values( array_diff( $tokens, self::own() ) );

		rocket_generate_config_file();
		list( $files, $content ) = get_rocket_config_file();
		foreach ( $files as $file ) {
			if ( ! is_readable( $file ) || file_get_contents( $file ) !== $content ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
				throw new AdapterError( 'WP Rocket\'s configuration file is not writable' );
			}
		}
		if ( ! flush_rocket_htaccess() && self::has_server_rules() ) {
			throw new AdapterError( '.htaccess could not be updated' );
		}
	}

	/**
	 * Adds our tokens to WP Rocket's list of regular expressions. WP Rocket matches it unanchored in PHP but only at
	 * the start of the user agent in .htaccess, hence the leading ".*". One anchored entry keeps visits cheap.
	 *
	 * @param mixed $patterns WP Rocket's list.
	 * @return mixed
	 */
	public static function filter( $patterns ) {
		$ours = self::ours();
		if ( ! is_array( $patterns ) || array() === $ours ) {
			return $patterns;
		}
		$quoted = array_map(
			function ( $token ) {
				return preg_quote( $token, '#' ); // WP Rocket escapes the spaces.
			},
			$ours
		);

		$patterns[] = '^.*(?i:' . implode( '|', $quoted ) . ')';
		return $patterns;
	}

	/**
	 * Tokens we contribute.
	 *
	 * @return string[]
	 */
	private static function ours() {
		if ( null !== self::$ours ) {
			return self::$ours;
		}
		$record = Integration::record( self::ID );
		return null === $record ? array() : $record['added'];
	}

	/**
	 * The user's own entries.
	 *
	 * @return string[]
	 */
	private static function own() {
		return array_values( array_filter( (array) get_rocket_option( 'cache_reject_ua', array() ), 'is_string' ) );
	}

	/**
	 * Whether .htaccess holds WP Rocket rules that look at the user agent.
	 *
	 * @return bool
	 */
	private static function has_server_rules() {
		if ( ! function_exists( 'get_home_path' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$file = get_home_path() . '.htaccess';
		$text = is_readable( $file ) ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
		return 1 === preg_match( '/# BEGIN WP Rocket.*HTTP_USER_AGENT.*# END WP Rocket/s', $text );
	}
}
