<?php
/**
 * Full schema check of a downloaded registry: the PHP mirror of RegistrySchema in @crawlward/shared.
 *
 * @package Crawlward
 */

namespace Crawlward\Registry;

use Crawlward\Net\Cidr;

defined( 'ABSPATH' ) || exit;

/**
 * Pure. Kept in step with the TypeScript schema by packages/shared/test/fixtures/registry-cases.json,
 * which both test suites run.
 */
class Validator {

	const CATEGORIES = array( 'training', 'ai_search', 'user_fetch', 'seo_search', 'ai_other', 'scraper' );

	const MAX_ERRORS = 20;

	const SLUG = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/D';

	/**
	 * Token: non-empty, no surrounding whitespace, no control characters. Same pattern as TokenSchema in @crawlward/shared;
	 * "D": "$" must not accept a final newline.
	 */
	const TOKEN = '/^[^\t\n\x0B\f\r \x00-\x1F\x7F](?:[^\x00-\x1F\x7F]*[^\t\n\x0B\f\r \x00-\x1F\x7F])?$/D';

	/** The Unicode whitespace JavaScript's \s also matches, refused at either end (TokenSchema's refine). */
	const UNICODE_EDGE_SPACE = '/^[\x{00A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}]|[\x{00A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}]$/Du';

	/** Version: date prefix, then printable ASCII only. Same pattern as RegistrySchema.version. */
	const VERSION = '/^\\d{4}\\.\\d{2}\\.\\d{2}[!-~]*$/D';

	/** http(s) link: ASCII host, optional port, printable-ASCII rest. Same pattern as HttpUrlSchema. */
	const HTTP_URL = '#^https?://[A-Za-z0-9][A-Za-z0-9.-]*(?::\\d{1,5})?(?:[/?\\#][!-~]*)?$#D';

	/**
	 * Collected problems of the current run.
	 *
	 * @var string[]
	 */
	private static $errors = array();

	/**
	 * Problems found in a decoded registry document; empty when it is valid.
	 *
	 * @param mixed $registry Decoded JSON (associative arrays).
	 * @return string[] At most MAX_ERRORS entries, each "<path>: <problem>".
	 */
	public static function errors( $registry ) {
		self::$errors = array();
		try {
			self::registry( $registry );
		} catch ( \OverflowException $e ) {
			// Error cap reached.
			unset( $e );
		}
		$out          = self::$errors;
		self::$errors = array();
		return $out;
	}

	/**
	 * Decodes registry JSON; null when it is not JSON or has an object where the shared schema wants a list
	 * (PHP decodes {"0": …} like [ … ], while the TypeScript validator rejects it).
	 *
	 * @param string $json Registry JSON.
	 * @return array|null
	 */
	public static function decode( $json ) {
		$assoc = json_decode( $json, true );
		if ( ! is_array( $assoc ) ) {
			return null;
		}
		// Re-encoding both decodings differs only where an object turned into a list (or {} into []).
		// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- pure class, also used without WordPress.
		return json_encode( $assoc ) === json_encode( json_decode( $json ) ) ? $assoc : null;
	}

	/**
	 * Whether a value is a token: non-empty, no surrounding whitespace, no control characters (internal spaces allowed).
	 *
	 * @param mixed $value Candidate.
	 * @return bool
	 */
	public static function is_token( $value ) {
		return is_string( $value ) && 1 === preg_match( self::TOKEN, $value ) && 0 === preg_match( self::UNICODE_EDGE_SPACE, $value );
	}

	/**
	 * Whether a value is exactly "address/prefix" with no host bits set (port of isValidCidr + isCanonicalCidr in @crawlward/shared).
	 *
	 * @param mixed $value Candidate.
	 * @return bool
	 */
	public static function is_cidr( $value ) {
		if ( ! is_string( $value ) || 1 !== substr_count( $value, '/' ) ) {
			return false;
		}
		list( $addr, $bits ) = explode( '/', $value );
		if ( 1 !== preg_match( '/^(0|[1-9]\d{0,2})$/D', $bits ) ) {
			return false;
		}
		$n = (int) $bits;
		if ( self::is_ipv4( $addr ) ) {
			return $n <= 32 && Cidr::is_network( $value );
		}
		if ( self::is_ipv6( $addr ) ) {
			return $n <= 128 && Cidr::is_network( $value );
		}
		return false;
	}

	/**
	 * Dotted quad without leading zeros.
	 *
	 * @param string $addr Address.
	 * @return bool
	 */
	private static function is_ipv4( $addr ) {
		$parts = explode( '.', $addr );
		if ( 4 !== count( $parts ) ) {
			return false;
		}
		foreach ( $parts as $part ) {
			if ( 1 !== preg_match( '/^(0|[1-9]\d{0,2})$/D', $part ) || (int) $part > 255 ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Hex groups with at most one "::" (no embedded IPv4).
	 *
	 * @param string $addr Address.
	 * @return bool
	 */
	private static function is_ipv6( $addr ) {
		if ( 1 !== preg_match( '/^[0-9a-fA-F:]+$/D', $addr ) ) {
			return false;
		}
		$halves = explode( '::', $addr );
		if ( count( $halves ) > 2 ) {
			return false;
		}
		$groups = array();
		foreach ( $halves as $half ) {
			if ( '' !== $half ) {
				$groups = array_merge( $groups, explode( ':', $half ) );
			}
		}
		foreach ( $groups as $group ) {
			if ( 1 !== preg_match( '/^[0-9a-fA-F]{1,4}$/D', $group ) ) {
				return false;
			}
		}
		return 2 === count( $halves ) ? count( $groups ) <= 7 : 8 === count( $groups );
	}

	/**
	 * Records a problem; stops the run at the cap.
	 *
	 * @param string $path    Location.
	 * @param string $problem Description.
	 * @throws \OverflowException At the cap.
	 */
	private static function fail( $path, $problem ) {
		self::$errors[] = $path . ': ' . $problem;
		if ( count( self::$errors ) >= self::MAX_ERRORS ) {
			throw new \OverflowException();
		}
	}

	/**
	 * Whether a value is a JSON object (string keys, or empty).
	 *
	 * @param mixed $value Candidate.
	 * @return bool
	 */
	private static function is_object( $value ) {
		return is_array( $value ) && ( array() === $value || array_values( $value ) !== $value );
	}

	/**
	 * Whether a value is a JSON list.
	 *
	 * @param mixed $value Candidate.
	 * @return bool
	 */
	private static function is_list( $value ) {
		return is_array( $value ) && array_values( $value ) === $value;
	}

	/**
	 * Checks an object's keys: every required key present, no key outside required + optional.
	 *
	 * @param string   $path     Location.
	 * @param mixed    $value    Candidate.
	 * @param string[] $required Required keys.
	 * @param string[] $optional Optional keys.
	 * @return bool Whether it is an object (fields can be checked).
	 */
	private static function keys( $path, $value, array $required, array $optional = array() ) {
		if ( ! self::is_object( $value ) ) {
			self::fail( $path, 'must be an object' );
			return false;
		}
		foreach ( $required as $key ) {
			if ( ! array_key_exists( $key, $value ) ) {
				self::fail( $path, 'missing "' . $key . '"' );
			}
		}
		foreach ( array_keys( $value ) as $key ) {
			if ( ! in_array( $key, $required, true ) && ! in_array( $key, $optional, true ) ) {
				self::fail( $path, 'unknown key "' . $key . '"' );
			}
		}
		return true;
	}

	/**
	 * Checks a field with a predicate when present.
	 *
	 * @param array    $obj     Object.
	 * @param string   $key     Field.
	 * @param string   $path    Location of the object.
	 * @param callable $ok      Predicate.
	 * @param string   $problem Description on failure.
	 */
	private static function field( array $obj, $key, $path, callable $ok, $problem ) {
		if ( array_key_exists( $key, $obj ) && ! $ok( $obj[ $key ] ) ) {
			self::fail( $path . '.' . $key, $problem );
		}
	}

	/**
	 * Checks a list field whose items satisfy a predicate.
	 *
	 * @param array    $obj     Object.
	 * @param string   $key     Field.
	 * @param string   $path    Location of the object.
	 * @param callable $ok      Item predicate.
	 * @param string   $problem Item description on failure.
	 * @param int      $min     Minimum length.
	 */
	private static function list_of( array $obj, $key, $path, callable $ok, $problem, $min = 0 ) {
		if ( ! array_key_exists( $key, $obj ) ) {
			return;
		}
		$list = $obj[ $key ];
		if ( ! self::is_list( $list ) ) {
			self::fail( $path . '.' . $key, 'must be a list' );
			return;
		}
		if ( count( $list ) < $min ) {
			self::fail( $path . '.' . $key, 'must have at least ' . $min . ' item(s)' );
		}
		foreach ( $list as $i => $item ) {
			if ( ! $ok( $item ) ) {
				self::fail( $path . '.' . $key . '[' . $i . ']', $problem );
			}
		}
	}

	/**
	 * Whole document.
	 *
	 * @param mixed $r Candidate.
	 */
	private static function registry( $r ) {
		if ( ! self::keys( 'registry', $r, array( 'schema_version', 'version', 'generated_at', 'operators', 'bots', 'trusted_proxies' ) ) ) {
			return;
		}
		self::field(
			$r,
			'schema_version',
			'registry',
			function ( $v ) {
				return 1 === $v;
			},
			'must be 1'
		);
		self::field(
			$r,
			'version',
			'registry',
			function ( $v ) {
				return is_string( $v ) && 1 === preg_match( self::VERSION, $v );
			},
			'must be YYYY.MM.DD followed by printable ASCII'
		);
		self::field( $r, 'generated_at', 'registry', array( __CLASS__, 'is_datetime' ), 'must be an ISO 8601 UTC datetime' );

		$operator_ids = array();
		if ( array_key_exists( 'operators', $r ) ) {
			if ( ! self::is_list( $r['operators'] ) ) {
				self::fail( 'operators', 'must be a list' );
			} else {
				foreach ( $r['operators'] as $i => $op ) {
					self::operator( 'operators[' . $i . ']', $op );
					if ( is_array( $op ) && isset( $op['id'] ) && is_string( $op['id'] ) ) {
						if ( isset( $operator_ids[ $op['id'] ] ) ) {
							self::fail( 'operators', 'duplicate operator id "' . $op['id'] . '"' );
						}
						$operator_ids[ $op['id'] ] = true;
					}
				}
			}
		}

		if ( array_key_exists( 'bots', $r ) ) {
			if ( ! self::is_list( $r['bots'] ) ) {
				self::fail( 'bots', 'must be a list' );
			} else {
				$bot_ids = array();
				foreach ( $r['bots'] as $i => $bot ) {
					self::bot( 'bots[' . $i . ']', $bot );
					if ( ! is_array( $bot ) ) {
						continue;
					}
					if ( isset( $bot['id'] ) && is_string( $bot['id'] ) ) {
						if ( isset( $bot_ids[ $bot['id'] ] ) ) {
							self::fail( 'bots', 'duplicate bot id "' . $bot['id'] . '"' );
						}
						$bot_ids[ $bot['id'] ] = true;
					}
					if ( isset( $bot['operator'] ) && is_string( $bot['operator'] ) && ! isset( $operator_ids[ $bot['operator'] ] ) ) {
						self::fail( 'bots[' . $i . '].operator', 'unknown operator "' . $bot['operator'] . '"' );
					}
				}
			}
		}

		if ( array_key_exists( 'trusted_proxies', $r ) && self::keys( 'trusted_proxies', $r['trusted_proxies'], array( 'cloudflare' ) ) ) {
			self::list_of( $r['trusted_proxies'], 'cloudflare', 'trusted_proxies', array( __CLASS__, 'is_cidr' ), 'must be a CIDR' );
		}
	}

	/**
	 * One operator.
	 *
	 * @param string $path Location.
	 * @param mixed  $op   Candidate.
	 */
	private static function operator( $path, $op ) {
		if ( ! self::keys( $path, $op, array( 'id', 'name', 'referral_domains', 'utm_sources' ), array( 'url' ) ) ) {
			return;
		}
		self::field( $op, 'id', $path, array( __CLASS__, 'is_slug' ), 'must be a lowercase slug' );
		self::field( $op, 'name', $path, array( __CLASS__, 'is_nonempty' ), 'must be a non-empty string' );
		self::field( $op, 'url', $path, array( __CLASS__, 'is_http_url' ), 'must be an http(s) URL' );
		self::list_of( $op, 'referral_domains', $path, array( __CLASS__, 'is_nonempty' ), 'must be a non-empty string' );
		self::list_of( $op, 'utm_sources', $path, array( __CLASS__, 'is_nonempty' ), 'must be a non-empty string' );
	}

	/**
	 * One bot.
	 *
	 * @param string $path Location.
	 * @param mixed  $bot  Candidate.
	 */
	private static function bot( $path, $bot ) {
		if ( ! self::keys( $path, $bot, array( 'id', 'name', 'operator', 'category', 'robots_tokens', 'ua_tokens', 'ip_ranges', 'respects_robots' ), array( 'docs_url' ) ) ) {
			return;
		}
		self::field( $bot, 'id', $path, array( __CLASS__, 'is_slug' ), 'must be a lowercase slug' );
		self::field( $bot, 'name', $path, array( __CLASS__, 'is_nonempty' ), 'must be a non-empty string' );
		self::field( $bot, 'operator', $path, array( __CLASS__, 'is_slug' ), 'must be a lowercase slug' );
		self::field(
			$bot,
			'category',
			$path,
			function ( $v ) {
				return in_array( $v, self::CATEGORIES, true );
			},
			'must be one of ' . implode( ', ', self::CATEGORIES )
		);
		self::list_of( $bot, 'robots_tokens', $path, array( __CLASS__, 'is_token' ), 'invalid token', 1 );
		self::list_of( $bot, 'ua_tokens', $path, array( __CLASS__, 'is_token' ), 'invalid token' );
		self::list_of( $bot, 'ip_ranges', $path, array( __CLASS__, 'is_cidr' ), 'must be a CIDR' );
		self::field(
			$bot,
			'respects_robots',
			$path,
			function ( $v ) {
				return null === $v || is_bool( $v );
			},
			'must be true, false or null'
		);
		self::field( $bot, 'docs_url', $path, array( __CLASS__, 'is_http_url' ), 'must be an http(s) URL' );
	}

	/**
	 * Lowercase slug.
	 *
	 * @param mixed $v Candidate.
	 * @return bool
	 */
	public static function is_slug( $v ) {
		return is_string( $v ) && 1 === preg_match( self::SLUG, $v );
	}

	/**
	 * Non-empty string.
	 *
	 * @param mixed $v Candidate.
	 * @return bool
	 */
	public static function is_nonempty( $v ) {
		return is_string( $v ) && '' !== $v;
	}

	/**
	 * Absolute http(s) URL with a host.
	 *
	 * @param mixed $v Candidate.
	 * @return bool
	 */
	public static function is_http_url( $v ) {
		return is_string( $v ) && 1 === preg_match( self::HTTP_URL, $v );
	}

	/**
	 * ISO 8601 UTC datetime, as zod's iso.datetime() accepts by default.
	 *
	 * @param mixed $v Candidate.
	 * @return bool
	 */
	public static function is_datetime( $v ) {
		if ( ! is_string( $v ) || 1 !== preg_match( '/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2}):(\d{2})(\.\d+)?Z$/D', $v, $m ) ) {
			return false;
		}
		return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) && (int) $m[4] < 24 && (int) $m[5] < 60 && (int) $m[6] < 60;
	}
}
