<?php
/**
 * Per-request state shared by detection (T04), logging (T05) and enforcement (T06).
 *
 * @package Crawlward
 */

namespace Crawlward;

use Crawlward\Detection\Classification;
use Crawlward\Logging\Logger;
use Crawlward\Policy\Enforcer;

defined( 'ABSPATH' ) || exit;

/**
 * Static holder, set once at plugin load.
 */
class Request {

	const ALLOWED = 0;
	const BLOCKED = 1;

	/**
	 * Enforcement decision for the current request (T06 sets BLOCKED).
	 *
	 * @var int
	 */
	private static $action = self::ALLOWED;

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
	 * Records the enforcement decision.
	 *
	 * @param int $action self::ALLOWED or self::BLOCKED.
	 */
	public static function set_action( $action ) {
		self::$action = self::BLOCKED === (int) $action ? self::BLOCKED : self::ALLOWED;
	}

	/**
	 * Enforcement decision.
	 *
	 * @return int
	 */
	public static function action() {
		return self::$action;
	}

	/**
	 * Clears the state (tests).
	 */
	public static function reset() {
		self::$classification = null;
		self::$action         = self::ALLOWED;
		Logger::reset();
		Enforcer::reset();
	}
}
