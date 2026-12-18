<?php
/**
 * Daily registry download (wp-cron): conditional fetch, checksum, schema and safety checks, install, status.
 *
 * @package Crawlward
 */

namespace Crawlward\Registry;

use Crawlward\FailSafe;
use Crawlward\Lock;
use Crawlward\Net\Outbound;
use Crawlward\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Runs from cron only (and later the admin "Sync now"); never on a visitor's request. Any failure keeps what is
 * installed and records why in crawlward_registry_meta.
 */
class Sync {

	const HOOK       = 'crawlward_registry_sync';
	const LOCK       = 'crawlward_registry_sync_lock';
	const LOCK_TTL   = 600;
	const TIMEOUT    = 15;
	const MAX_BYTES  = 1048576;
	const PROBE_FILE = 'data/guard-user-agents.json';

	/**
	 * Tests only: replaces CRAWLWARD_REGISTRY_URL.
	 *
	 * @var string|null
	 */
	public static $url_override = null;

	/**
	 * Tests only: replaces the bundled snapshot path.
	 *
	 * @var string|null
	 */
	public static $bundle_path = null;

	/**
	 * Cron callback.
	 */
	public static function hook() {
		FailSafe::run( array( __CLASS__, 'run' ) );
	}

	/**
	 * Registry URL in use.
	 *
	 * @return string
	 */
	public static function url() {
		return null !== self::$url_override ? self::$url_override : (string) CRAWLWARD_REGISTRY_URL;
	}

	/**
	 * Runs one sync.
	 *
	 * @param int|null $now Current Unix time (tests pass a fixed one).
	 * @return string disabled|unsigned_build|busy|installed|unchanged|not_modified|older|failed
	 */
	public static function run( $now = null ) {
		$now = null === $now ? time() : (int) $now;
		if ( ! Options::flag( Options::settings(), 'registry_sync' ) ) {
			return 'disabled';
		}
		if ( array() === Keys::trusted() ) {
			// A build without signing keys cannot trust any download: it keeps the list that came with it.
			self::save(
				array(
					'last_error'       => null,
					'signature_failed' => false,
				)
			);
			return 'unsigned_build';
		}
		if ( ! Lock::take( self::LOCK, $now, self::LOCK_TTL ) ) {
			return 'busy'; // Another run is in progress; it records its own outcome.
		}
		try {
			self::save( array( 'last_attempt' => $now ) );
			list( $outcome, $changes ) = self::attempt( $now );
		} catch ( \Throwable $e ) {
			list( $outcome, $changes ) = self::fail( $e->getMessage() );
		} finally {
			delete_option( self::LOCK );
		}
		self::save( $changes );
		return $outcome;
	}

	/**
	 * The fetch-check-install sequence.
	 *
	 * @param int $now Current Unix time.
	 * @return array{0:string,1:array} Outcome and status changes.
	 */
	private static function attempt( $now ) {
		$url = self::url();
		if ( ! Outbound::https_url( $url ) ) {
			return self::fail( 'Registry URL must be https: ' . $url );
		}
		$meta    = self::meta();
		$headers = array();
		if ( 'downloaded' === $meta['source'] && is_string( $meta['etag'] ) && '' !== $meta['etag'] && self::current_format() ) {
			$headers['If-None-Match'] = $meta['etag'];
		}

		$response = self::get( $url, $headers );
		if ( is_wp_error( $response ) ) {
			return self::fail( 'Download failed: ' . $response->get_error_message() );
		}
		$code     = (int) wp_remote_retrieve_response_code( $response );
		$redirect = Outbound::redirect_error( $code );
		if ( null !== $redirect && 304 !== $code ) {
			return self::fail( $redirect );
		}
		if ( 304 === $code ) {
			return self::current( 'not_modified', $now );
		}
		if ( 200 !== $code ) {
			return self::fail( 'HTTP ' . $code );
		}
		$body = (string) wp_remote_retrieve_body( $response );
		$etag = wp_remote_retrieve_header( $response, 'etag' );
		$etag = is_string( $etag ) && '' !== $etag ? $etag : null;

		$sidecar = self::get( Outbound::sibling( $url, '.sha256' ), array() );
		if ( is_wp_error( $sidecar ) ) {
			return self::fail( 'Checksum download failed: ' . $sidecar->get_error_message() );
		}
		if ( 200 !== (int) wp_remote_retrieve_response_code( $sidecar ) ) {
			return self::fail( 'Checksum file: HTTP ' . (int) wp_remote_retrieve_response_code( $sidecar ) );
		}
		$expected = strtolower( (string) strtok( (string) wp_remote_retrieve_body( $sidecar ), " \t\r\n" ) );
		if ( 1 !== preg_match( '/^[0-9a-f]{64}$/', $expected ) || ! hash_equals( $expected, hash( 'sha256', $body ) ) ) {
			return self::fail( 'Checksum mismatch' );
		}

		// Before the body is parsed at all: only a list signed with a trusted key goes further.
		$signature = self::get( Outbound::sibling( $url, '.sig' ), array() );
		if ( is_wp_error( $signature ) ) {
			return self::signature_fail( 'Signature download failed: ' . $signature->get_error_message() );
		}
		if ( 200 !== (int) wp_remote_retrieve_response_code( $signature ) ) {
			return self::signature_fail( 'Signature file: HTTP ' . (int) wp_remote_retrieve_response_code( $signature ) );
		}
		if ( ! Keys::verify( $body, (string) wp_remote_retrieve_body( $signature ), Keys::trusted() ) ) {
			return self::signature_fail( 'Bad signature' );
		}

		$registry = Validator::decode( $body );
		if ( null === $registry ) {
			return self::fail( 'Invalid registry: not JSON, or an object where a list belongs' );
		}
		$errors = Validator::errors( $registry );
		if ( array() !== $errors ) {
			return self::fail( 'Invalid registry: ' . $errors[0] );
		}

		$installed = get_option( Options::MATCHER );
		$installed = is_array( $installed ) && isset( $installed['registry_version'] ) && is_string( $installed['registry_version'] ) ? $installed['registry_version'] : null;
		if ( null !== $installed && Compiler::is_newer( $installed, $registry['version'] ) ) {
			return self::current( 'older', $now ); // Even when the stored format is stale: never step back.
		}
		if ( null !== $installed && self::current_format() ) {
			if ( $installed === $registry['version'] ) {
				return self::current(
					'unchanged',
					$now,
					array(
						'etag'   => $etag,
						'source' => 'downloaded',
					)
				);
			}
		}

		$reason = self::guard( $registry );
		if ( null !== $reason ) {
			return self::fail( 'Rejected by safety check: ' . $reason );
		}

		Store::install( $registry, 'downloaded' );
		return self::current( 'installed', $now, array( 'etag' => $etag ) );
	}

	/**
	 * Runs the safety checks against the bundled snapshot's search engines and the probe file. Fails closed.
	 *
	 * @param array $registry Validated registry.
	 * @return string|null Reason to refuse, or null.
	 */
	private static function guard( array $registry ) {
		try {
			$bundled = Store::bundled( null !== self::$bundle_path ? self::$bundle_path : CRAWLWARD_DIR . 'data/registry.snapshot.json' );
		} catch ( \Throwable $e ) {
			return 'bundled registry unreadable (' . $e->getMessage() . ')';
		}
		$probes = json_decode( (string) @file_get_contents( CRAWLWARD_DIR . self::PROBE_FILE ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents,WordPress.PHP.NoSilencedErrors.Discouraged -- local plugin file; a missing file is handled below.
		if ( ! is_array( $probes ) || array() === $probes ) {
			return 'probe list unreadable';
		}
		return Guard::check( $registry, Guard::seo_ids( $bundled ), $probes, Guard::seo_robots_tokens( $bundled ) );
	}

	/**
	 * One GET with the strict outside-call arguments (Outbound::ARGS).
	 *
	 * @param string $url     URL.
	 * @param array  $headers Extra headers.
	 * @return array|\WP_Error
	 */
	private static function get( $url, array $headers ) {
		return wp_remote_get(
			$url,
			array_merge(
				Outbound::ARGS,
				array(
					'user-agent'          => 'Crawlward/' . CRAWLWARD_VERSION,
					'timeout'             => self::TIMEOUT,
					'limit_response_size' => self::MAX_BYTES,
					'headers'             => $headers,
				)
			)
		);
	}

	/**
	 * Status changes for "the site is current".
	 *
	 * @param string $outcome Outcome code.
	 * @param int    $now     Current Unix time.
	 * @param array  $extra   Further status changes.
	 * @return array{0:string,1:array}
	 */
	private static function current( $outcome, $now, array $extra = array() ) {
		return array(
			$outcome,
			array_merge(
				array(
					'last_sync'        => $now,
					'last_error'       => null,
					'signature_failed' => false,
				),
				$extra
			),
		);
	}

	/**
	 * Status changes for a failure.
	 *
	 * @param string $message Short English message.
	 * @return array{0:string,1:array}
	 */
	private static function fail( $message ) {
		return array(
			'failed',
			array(
				'last_error'       => (string) $message,
				'signature_failed' => false,
			),
		);
	}

	/**
	 * Status changes for a list whose signature is missing or wrong (Health names it apart: it may be tampering).
	 *
	 * @param string $message Short English message.
	 * @return array{0:string,1:array}
	 */
	private static function signature_fail( $message ) {
		return array(
			'failed',
			array(
				'last_error'       => (string) $message,
				'signature_failed' => true,
			),
		);
	}

	/**
	 * Whether the stored list was written in the current option format and is undamaged.
	 *
	 * @return bool
	 */
	private static function current_format() {
		$matcher = get_option( Options::MATCHER );
		return is_array( $matcher ) && isset( $matcher['format'] ) && Compiler::FORMAT === (int) $matcher['format'] && Index::intact();
	}

	/**
	 * Stored status overlaid on the defaults.
	 *
	 * @return array
	 */
	private static function meta() {
		$defaults = Options::defaults()[ Options::REGISTRY_META ]['value'];
		$stored   = get_option( Options::REGISTRY_META );
		return is_array( $stored ) ? array_merge( $defaults, $stored ) : $defaults;
	}

	/**
	 * Merges changes into the stored status (re-read, since install() writes it too).
	 *
	 * @param array $changes Keys to set.
	 */
	private static function save( array $changes ) {
		update_option( Options::REGISTRY_META, array_merge( self::meta(), $changes ), false );
	}
}
