<?php
/**
 * Result of classifying a bot request.
 *
 * @package Crawlward
 */

namespace Crawlward\Detection;

defined( 'ABSPATH' ) || exit;

/**
 * Value object read by logging (T05) and enforcement (T06).
 */
class Classification {

	/**
	 * Registry bot id.
	 *
	 * @var string
	 */
	public $bot_id;

	/**
	 * Operator id.
	 *
	 * @var string
	 */
	public $operator_id;

	/**
	 * Category (training, ai_search, user_fetch, seo_search, ai_other, scraper).
	 *
	 * @var string
	 */
	public $category;

	/**
	 * Verifier::UNVERIFIABLE, VERIFIED or SPOOFED.
	 *
	 * @var int
	 */
	public $verification;

	/**
	 * Client IP, or null when none was usable.
	 *
	 * @var string|null
	 */
	public $ip;

	/**
	 * ClientIp::SOURCE_* constant.
	 *
	 * @var string
	 */
	public $ip_source;

	/**
	 * Whether the IP is a proxy's (private, reserved or a Cloudflare edge).
	 *
	 * @var bool
	 */
	public $behind_proxy;

	/**
	 * Constructor.
	 *
	 * @param string      $bot_id       Bot id.
	 * @param string      $operator_id  Operator id.
	 * @param string      $category     Category.
	 * @param int         $verification Verification code.
	 * @param string|null $ip           Client IP.
	 * @param string      $ip_source    IP source.
	 * @param bool        $behind_proxy Behind a proxy.
	 */
	public function __construct( $bot_id, $operator_id, $category, $verification, $ip, $ip_source, $behind_proxy ) {
		$this->bot_id       = (string) $bot_id;
		$this->operator_id  = (string) $operator_id;
		$this->category     = (string) $category;
		$this->verification = (int) $verification;
		$this->ip           = null === $ip ? null : (string) $ip;
		$this->ip_source    = (string) $ip_source;
		$this->behind_proxy = (bool) $behind_proxy;
	}
}
