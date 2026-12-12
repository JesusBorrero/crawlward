<?php
/**
 * IP-range verification (SPEC §4.2; codes from §7.1).
 *
 * @package Crawlward
 */

namespace Crawlward\Detection;

use Crawlward\Net\Cidr;

defined( 'ABSPATH' ) || exit;

/**
 * Pure. A real bot is never "spoofed" because the IP we have belongs to a proxy.
 */
class Verifier {

	const UNVERIFIABLE = 0;
	const VERIFIED     = 1;
	const SPOOFED      = 2;

	/**
	 * Verification status of a bot request.
	 *
	 * @param string|null $ip           Client IP.
	 * @param bool        $behind_proxy Whether the IP is a proxy's rather than the bot's.
	 * @param string[]    $cidrs        The bot's own published ranges.
	 * @return int
	 */
	public static function verify( $ip, $behind_proxy, array $cidrs ) {
		if ( null === $ip || array() === $cidrs ) {
			return self::UNVERIFIABLE;
		}
		foreach ( $cidrs as $cidr ) {
			if ( Cidr::contains( $ip, $cidr ) ) {
				return self::VERIFIED;
			}
		}
		return $behind_proxy ? self::UNVERIFIABLE : self::SPOOFED;
	}
}
