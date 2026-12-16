<?php
/**
 * Whether a week without anything to report is worth an email.
 *
 * @package Crawlward
 */

namespace Crawlward\Email;

defined( 'ABSPATH' ) || exit;

/**
 * Pure. The first quiet week is sent and lists every problem; after that only a problem not listed yet is a reason to write.
 */
class Silence {

	/**
	 * Decides about a quiet week.
	 *
	 * @param string[]|null $silence  Problems listed since the silence began; null when the last email was a normal one.
	 * @param string[]      $problems Codes of the problems there are now.
	 * @return array{send: bool, list: string[], silence: string[]} `silence` is to be stored once the email is sent.
	 */
	public static function decide( $silence, array $problems ) {
		$known = null === $silence ? array() : $silence;
		$new   = array_values( array_diff( $problems, $known ) );
		return array(
			'send'    => null === $silence || array() !== $new,
			'list'    => $new,
			'silence' => array_merge( $known, $new ),
		);
	}
}
