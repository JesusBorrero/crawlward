<?php
/**
 * Classifies a request. The human path is one autoloaded option read (no query) and one preg_match.
 *
 * @package Crawlward
 */

namespace Crawlward\Detection;

use Crawlward\Net\ClientIp;
use Crawlward\Options;

defined( 'ABSPATH' ) || exit;

/**
 * WordPress-bound: reads registry data from options. Never installs anything.
 */
class Classifier {

	/**
	 * Classification of a bot request, or null for anything else (humans, missing or broken registry data).
	 *
	 * @param array $server $_SERVER-shaped array.
	 * @return Classification|null
	 */
	public static function classify( array $server ) {
		$matcher = get_option( Options::MATCHER );
		if ( ! is_array( $matcher ) || ! isset( $matcher['regex'] ) || ! is_string( $matcher['regex'] ) ) {
			return null;
		}
		$ua = isset( $server['HTTP_USER_AGENT'] ) ? $server['HTTP_USER_AGENT'] : null;
		// A damaged pattern must not print a warning into every page; the admin-load check reinstalls it.
		if ( ! is_string( $ua ) || '' === $ua || 1 !== @preg_match( $matcher['regex'], $ua ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return null;
		}

		$index = get_option( Options::REGISTRY_INDEX );
		if ( ! is_array( $index ) || ! isset( $index['tokens'], $index['bots'] ) || ! is_array( $index['tokens'] ) || ! is_array( $index['bots'] ) ) {
			return null;
		}
		$bot_id = Matcher::match_bot( $ua, $index['tokens'] );
		if ( null === $bot_id || ! isset( $index['bots'][ $bot_id ] ) || ! is_array( $index['bots'][ $bot_id ] ) ) {
			return null;
		}
		$bot = $index['bots'][ $bot_id ];

		$cloudflare = isset( $index['cloudflare'] ) && is_array( $index['cloudflare'] ) ? $index['cloudflare'] : array();
		$settings   = Options::settings();
		$client     = ClientIp::resolve( $server, $cloudflare, $settings['trusted_header'] );

		$cidrs = array();
		if ( ! empty( $bot['has_ranges'] ) ) {
			$cidrs = get_option( Options::RANGES_PREFIX . $bot_id );
			$cidrs = is_array( $cidrs ) ? $cidrs : array();
		}

		return new Classification(
			$bot_id,
			isset( $bot['operator'] ) && is_string( $bot['operator'] ) ? $bot['operator'] : 'unknown',
			isset( $bot['category'] ) && is_string( $bot['category'] ) ? $bot['category'] : 'ai_other',
			Verifier::verify( $client['ip'], $client['behind_proxy'], $cidrs ),
			$client['ip'],
			$client['source'],
			$client['behind_proxy']
		);
	}
}
