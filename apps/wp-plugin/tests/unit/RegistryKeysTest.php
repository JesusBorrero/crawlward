<?php
/**
 * Ed25519 signature check of downloaded bot lists.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Unit;

use Crawlward\Registry\Keys;
use PHPUnit\Framework\TestCase;

class RegistryKeysTest extends TestCase {

	const BODY = '{"version":"2026.12.18-abcdef12"}';

	/** @return array{0: string, 1: string} base64 public key, secret key */
	private static function pair() {
		$pair = sodium_crypto_sign_keypair();
		return array( base64_encode( sodium_crypto_sign_publickey( $pair ) ), sodium_crypto_sign_secretkey( $pair ) );
	}

	private static function sig( $body, $secret ) {
		return base64_encode( sodium_crypto_sign_detached( $body, $secret ) );
	}

	public function test_ships_without_keys() {
		$this->assertSame( array(), Keys::TRUSTED );
		$this->assertSame( array(), Keys::trusted() );
	}

	public function test_good_signature() {
		list( $key, $secret ) = self::pair();
		$sig                  = self::sig( self::BODY, $secret );
		$this->assertTrue( Keys::verify( self::BODY, $sig, array( $key ) ) );
		$this->assertTrue( Keys::verify( self::BODY, $sig . "\r\n", array( $key ) ) );
		$this->assertTrue( Keys::verify( self::BODY, '  ' . $sig . "\n", array( $key ) ) );
	}

	public function test_bad_signatures() {
		list( $key, $secret ) = self::pair();
		$sig                  = self::sig( self::BODY, $secret );
		$this->assertFalse( Keys::verify( self::BODY, substr( $sig, 0, 10 ) . ' ' . substr( $sig, 10 ), array( $key ) ), 'embedded space' );
		$this->assertFalse( Keys::verify( self::BODY, '!!not base64!!', array( $key ) ) );
		$this->assertFalse( Keys::verify( self::BODY, $sig, array( self::pair()[0] ) ), 'wrong key' );
		$this->assertFalse( Keys::verify( self::BODY . ' ', $sig, array( $key ) ), 'tampered body' );
		$this->assertFalse( Keys::verify( self::BODY, base64_encode( substr( base64_decode( $sig ), 0, 63 ) ), array( $key ) ), '63 bytes' );
		$this->assertFalse( Keys::verify( self::BODY, $sig, array( base64_encode( substr( base64_decode( $key ), 0, 31 ) ) ) ), '31-byte key' );
		$this->assertFalse( Keys::verify( self::BODY, $sig, array() ) );
		$this->assertFalse( Keys::verify( self::BODY, $sig, array( 5, null ) ) );
	}

	public function test_any_trusted_key() {
		list( $key, $secret ) = self::pair();
		$this->assertTrue( Keys::verify( self::BODY, self::sig( self::BODY, $secret ), array( self::pair()[0], $key ) ) );
	}

	public function test_override() {
		Keys::$override = array( 'x' );
		$this->assertSame( array( 'x' ), Keys::trusted() );
		Keys::$override = null;
		$this->assertSame( array(), Keys::trusted() );
	}
}
