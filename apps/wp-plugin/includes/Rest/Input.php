<?php
/**
 * Checks what the browser sends.
 *
 * @package Crawlward
 */

namespace Crawlward\Rest;

use Crawlward\Data\Retention;
use Crawlward\Policy\Policy;

defined( 'ABSPATH' ) || exit;

/**
 * Same verdicts as ADMIN_REQUESTS in packages/shared/src/admin.ts (checked with a shared list of cases). Strict: unknown
 * fields and wrong types are refused, never corrected. Pure.
 */
class Input {

	const TRUSTED_HEADERS = array( 'X-Forwarded-For', 'X-Real-IP' );

	/** Required fields and their types, by request. */
	const REQUIRED = array(
		'rules-save'     => array(
			'preset'        => 'preset',
			'categories'    => 'categories',
			'overrides'     => 'overrides',
			'block_spoofed' => 'bool',
			'enforce'       => 'bool',
		),
		'preset'         => array( 'preset' => 'preset' ),
		'bot-rule'       => array( 'action' => 'action_or_null' ),
		'enforcement'    => array( 'on' => 'bool' ),
		'accept'         => array( 'block' => 'slugs' ),
		'settings-patch' => array(),
		'onboarding'     => array( 'completed' => 'bool' ),
	);

	/** Optional fields and their types, by request. */
	const OPTIONAL = array(
		'rules-save'     => array( 'confirm_seo_block' => 'slugs' ),
		'preset'         => array( 'confirm_seo_block' => 'slugs' ),
		'bot-rule'       => array( 'confirm_seo_block' => 'slugs' ),
		'enforcement'    => array( 'confirm_seo_block' => 'slugs' ),
		'accept'         => array( 'confirm_seo_block' => 'slugs' ),
		'settings-patch' => array(
			'retention_days'    => 'retention',
			'email_enabled'     => 'bool',
			'trusted_header'    => 'header_or_null',
			'usage_ping'        => 'bool',
			'llms_txt'          => 'bool',
			'registry_sync'     => 'bool',
			'cache_autoconfig'  => 'bool',
			'referral_tracking' => 'bool',
		),
		'onboarding'     => array(),
	);

	/**
	 * The body when it is valid.
	 *
	 * @param string $schema Request name (a key of REQUIRED).
	 * @param mixed  $body   Decoded JSON.
	 * @return array|null
	 */
	public static function body( $schema, $body ) {
		$required = self::REQUIRED[ $schema ];
		$fields   = $required + self::OPTIONAL[ $schema ];
		if ( ! is_array( $body ) || array() === $body || array() !== array_diff_key( $body, $fields ) || array() !== array_diff_key( $required, $body ) ) {
			return null;
		}
		foreach ( $body as $name => $value ) {
			if ( ! self::is( $fields[ $name ], $value ) ) {
				return null;
			}
		}
		return $body;
	}

	/**
	 * Length of the period asked for; 7 when not given.
	 *
	 * @param mixed $value Query parameter.
	 * @return int|null
	 */
	public static function days( $value ) {
		if ( null === $value ) {
			return 7;
		}
		foreach ( array( 7, 30 ) as $days ) {
			if ( $days === $value || (string) $days === $value ) {
				return $days;
			}
		}
		return null;
	}

	/**
	 * A day that exists, as Y-m-d.
	 *
	 * @param mixed $value Query parameter.
	 * @return string|null
	 */
	public static function day( $value ) {
		if ( ! is_string( $value ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $m ) ) {
			return null;
		}
		return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ? $value : null;
	}

	/**
	 * Whether a value has a type.
	 *
	 * @param string $type  Type name.
	 * @param mixed  $value Value.
	 * @return bool
	 */
	private static function is( $type, $value ) {
		switch ( $type ) {
			case 'bool':
				return is_bool( $value );
			case 'action_or_null':
				return null === $value || self::is_action( $value );
			case 'preset':
				return in_array( $value, Policy::NAMES, true );
			case 'retention':
				return is_int( $value ) && $value >= Retention::MIN_DAYS && $value <= Retention::MAX_DAYS;
			case 'header_or_null':
				return null === $value || in_array( $value, self::TRUSTED_HEADERS, true );
			case 'categories':
				return is_array( $value ) && count( Policy::CATEGORIES ) === count( $value )
					&& array() === array_diff( Policy::CATEGORIES, array_keys( $value ) ) && self::all_actions( $value );
			case 'overrides':
				return is_array( $value ) && self::all_slugs( array_keys( $value ) ) && self::all_actions( $value );
			case 'slugs':
				return is_array( $value ) && array() !== $value && array_keys( $value ) === range( 0, count( $value ) - 1 ) && self::all_slugs( $value );
		}
		return false;
	}

	/**
	 * Whether a value is an action the admin API accepts; the reserved "charge" is not.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	private static function is_action( $value ) {
		return 'allow' === $value || 'block' === $value;
	}

	/**
	 * Whether every value is an action.
	 *
	 * @param array $values Values.
	 * @return bool
	 */
	private static function all_actions( array $values ) {
		return count( $values ) === count( array_filter( $values, array( __CLASS__, 'is_action' ) ) );
	}

	/**
	 * Whether every value is an id like "gptbot". PHP turns a key like "360" into a number.
	 *
	 * @param array $values Values.
	 * @return bool
	 */
	private static function all_slugs( array $values ) {
		foreach ( $values as $value ) {
			if ( ! is_string( $value ) && ! is_int( $value ) ) {
				return false;
			}
			if ( ! preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', (string) $value ) ) {
				return false;
			}
		}
		return true;
	}
}
