<?php
/**
 * Public keys that sign the bot list.
 *
 * @package Crawlward
 */

namespace Crawlward\Registry;

defined( 'ABSPATH' ) || exit;

/**
 * A downloaded bot list is installed only when one of these Ed25519 keys signed it (registry.json.sig). With no key,
 * this build downloads nothing and keeps the list that came with the plugin. Pure: needs only sodium, which PHP ships
 * and WordPress backs with sodium_compat.
 */
class Keys {

	/**
	 * Raw 32-byte public keys, base64. Set at release (packages/registry keygen prints the line). Keep the old key next
	 * to a new one for a release or two when changing it.
	 */
	const TRUSTED = array( '1WJJnZucVkG3i3hL3TOxsc511yJydAriqCaFq62CYIY=' );

	/**
	 * Tests only: replaces TRUSTED.
	 *
	 * @var string[]|null
	 */
	public static $override = null;

	/**
	 * Keys in use.
	 *
	 * @return string[]
	 */
	public static function trusted() {
		return null === self::$override ? self::TRUSTED : self::$override;
	}

	/**
	 * Whether one of the keys signed the body.
	 *
	 * @param string $body     Downloaded bytes, exactly as received.
	 * @param string $sig_text Contents of the .sig file: base64 signature, surrounding whitespace allowed.
	 * @param array  $keys     Base64 public keys.
	 * @return bool
	 */
	public static function verify( $body, $sig_text, array $keys ) {
		if ( ! function_exists( 'sodium_crypto_sign_verify_detached' ) ) {
			return false;
		}
		$text = trim( (string) $sig_text, " \t\r\n" );
		// base64_decode() skips inner whitespace even in strict mode: the file must hold exactly one base64 string.
		$sig = 1 === preg_match( '#^[A-Za-z0-9+/]+={0,2}$#D', $text ) ? base64_decode( $text, true ) : false; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- signature encoding.
		if ( false === $sig || 64 !== strlen( $sig ) ) {
			return false;
		}
		foreach ( $keys as $key ) {
			$raw = is_string( $key ) ? base64_decode( $key, true ) : false; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- key encoding.
			if ( false === $raw || 32 !== strlen( $raw ) ) {
				continue;
			}
			try {
				if ( sodium_crypto_sign_verify_detached( $sig, (string) $body, $raw ) ) {
					return true;
				}
			} catch ( \Throwable $e ) {
				unset( $e ); // A broken key is no key.
			}
		}
		return false;
	}
}
