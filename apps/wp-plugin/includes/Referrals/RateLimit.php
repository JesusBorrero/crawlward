<?php
/**
 * Limits how many visits one address can add per minute, without storing the address.
 *
 * @package Crawlward
 */

namespace Crawlward\Referrals;

use Crawlward\Net\ClientIp;
use Crawlward\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Addresses are hashed, together with the minute and the site's secret, into a small number of buckets: a bucket cannot
 * be traced back, and the same visitor gets another one every minute. Approximate: parallel requests may slip past.
 */
class RateLimit {

	/** Visits per minute and bucket. */
	const PER_ADDRESS = 10;

	/** Visits per minute for the whole site when visitors' addresses cannot be told apart. */
	const SHARED = 60;

	/** Number of buckets, which also bounds the stored transients. */
	const BUCKETS = 4096;

	const PREFIX = 'crawlward_rl_';

	/**
	 * Whether this visit may be counted; counts it against the limit if so.
	 *
	 * @param array $server $_SERVER-shaped array.
	 * @param int   $now    Unix time.
	 * @return bool
	 */
	public static function allow( array $server, $now ) {
		$index      = get_option( Options::REGISTRY_INDEX );
		$cloudflare = isset( $index['cloudflare'] ) && is_array( $index['cloudflare'] ) ? $index['cloudflare'] : array();
		$client     = ClientIp::resolve( $server, $cloudflare, Options::settings()['trusted_header'] );
		$shared     = null === $client['ip'] || $client['behind_proxy'];
		$minute     = intdiv( (int) $now, 60 );
		$key        = self::PREFIX . ( $shared ? 'all' : self::bucket( $client['ip'], $minute, wp_salt() ) );
		$state      = get_transient( $key );
		$count      = isset( $state['minute'], $state['count'] ) && $minute === $state['minute'] ? (int) $state['count'] : 0;
		if ( $count >= ( $shared ? self::SHARED : self::PER_ADDRESS ) ) {
			return false;
		}
		set_transient(
			$key,
			array(
				'minute' => $minute,
				'count'  => $count + 1,
			),
			MINUTE_IN_SECONDS
		);
		return true;
	}

	/**
	 * Pure: bucket of an address in a given minute. IPv6 addresses count per /64, the size one customer gets.
	 *
	 * @param string $ip     Valid IP address.
	 * @param int    $minute Unix time / 60.
	 * @param string $salt   Secret.
	 * @return int
	 */
	public static function bucket( $ip, $minute, $salt ) {
		$packed = (string) inet_pton( $ip );
		$net    = 16 === strlen( $packed ) ? substr( $packed, 0, 8 ) : $packed;
		return (int) hexdec( substr( hash_hmac( 'sha256', $net . '|' . (int) $minute, $salt ), 0, 8 ) ) % self::BUCKETS;
	}
}
