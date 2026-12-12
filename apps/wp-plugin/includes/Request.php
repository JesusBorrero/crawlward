<?php
/**
 * Per-request state shared by detection (T04), logging (T05) and enforcement (T06).
 *
 * @package Crawlward
 */

namespace Crawlward;

use Crawlward\Detection\Classification;

defined( 'ABSPATH' ) || exit;

/**
 * Static holder, set once at plugin load.
 */
class Request {

	/**
	 * Classification of the current request; null when it is not a registry bot.
	 *
	 * @var Classification|null
	 */
	private static $classification = null;

	/**
	 * Stores the classification.
	 *
	 * @param Classification|null $classification Result.
	 */
	public static function set( ?Classification $classification ) {
		self::$classification = $classification;
	}

	/**
	 * Classification of the current request.
	 *
	 * @return Classification|null
	 */
	public static function classification() {
		return self::$classification;
	}

	/**
	 * Clears the state (tests).
	 */
	public static function reset() {
		self::$classification = null;
	}
}
