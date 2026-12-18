<?php
/**
 * User-Agent token matching. Same rule as matchesToken in packages/registry/src/merge.ts.
 *
 * @package Crawlward
 */

namespace Crawlward\Detection;

defined( 'ABSPATH' ) || exit;

/**
 * Pure: compiles registry tokens into one regex (the human-path check) and picks the bot on a hit.
 */
class Matcher {

	const BEFORE = '(?<![A-Za-z0-9])';
	const AFTER  = '(?![A-Za-z0-9])';

	/**
	 * Builds the alternation regex and the token → bot map.
	 *
	 * @param array $bots Registry bots (id, ua_tokens).
	 * @return array{regex:string,tokens:array<string,string>}
	 */
	public static function compile( array $bots ) {
		$tokens = array();
		$spell  = array();
		foreach ( $bots as $bot ) {
			if ( ! is_array( $bot ) || ! isset( $bot['id'] ) || ! is_string( $bot['id'] ) || empty( $bot['ua_tokens'] ) || ! is_array( $bot['ua_tokens'] ) ) {
				continue;
			}
			foreach ( $bot['ua_tokens'] as $token ) {
				if ( ! is_string( $token ) || '' === $token ) {
					continue;
				}
				$key = strtolower( $token );
				if ( ! isset( $tokens[ $key ] ) || strcmp( $bot['id'], $tokens[ $key ] ) < 0 ) {
					$tokens[ $key ] = $bot['id'];
					$spell[ $key ]  = $token;
				}
			}
		}
		uksort(
			$tokens,
			function ( $a, $b ) {
				$by_length = strlen( $b ) - strlen( $a );
				return 0 !== $by_length ? $by_length : strcmp( $a, $b );
			}
		);
		if ( array() === $tokens ) {
			return array(
				'regex'  => '/(?!)/',
				'tokens' => array(),
			);
		}
		$parts = array();
		foreach ( array_keys( $tokens ) as $key ) {
			$parts[] = preg_quote( $spell[ $key ], '/' );
		}
		return array(
			'regex'  => '/' . self::BEFORE . '(?:' . implode( '|', $parts ) . ')' . self::AFTER . '/i',
			'tokens' => $tokens,
		);
	}

	/**
	 * The bot of the longest token that matches; equal lengths → smallest bot id.
	 *
	 * @param string                $ua     User-Agent.
	 * @param array<string,string> $tokens Lowercase token → bot id.
	 * @return string|null
	 */
	public static function match_bot( $ua, array $tokens ) {
		$best     = null;
		$best_len = 0;
		foreach ( $tokens as $token => $bot_id ) {
			if ( ! is_string( $bot_id ) ) {
				continue; // Damaged stored index: skip the entry rather than warn on every request.
			}
			$token = (string) $token;
			$len   = strlen( $token );
			if ( $len < $best_len || ( $len === $best_len && null !== $best && strcmp( $bot_id, $best ) >= 0 ) ) {
				continue;
			}
			if ( false === stripos( $ua, $token ) ) {
				continue;
			}
			if ( 1 === preg_match( '/' . self::BEFORE . preg_quote( $token, '/' ) . self::AFTER . '/i', $ua ) ) {
				$best     = $bot_id;
				$best_len = $len;
			}
		}
		return $best;
	}
}
