<?php
/**
 * One supported cache plugin.
 *
 * @package Crawlward
 */

namespace Crawlward\Cache;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and replaces the plugin's "never cache these user agents" list through that plugin's own code.
 */
interface Adapter {

	/**
	 * Stable id used in the stored record.
	 *
	 * @return string
	 */
	public function id();

	/**
	 * Display name.
	 *
	 * @return string
	 */
	public function name();

	/**
	 * Main plugin file relative to the plugins folder.
	 *
	 * @return string
	 */
	public function basename();

	/**
	 * Whether the cache plugin is loaded in this request. Runs no query.
	 *
	 * @return bool
	 */
	public function active();

	/**
	 * Why excluding bots cannot work with this plugin as it is set up now (short English reason), or null when it can.
	 * Only asked while active. Never stops an undo.
	 *
	 * @return string|null
	 */
	public function problem();

	/**
	 * Whether the plugin can hold this token safely.
	 *
	 * @param string $token Plain token.
	 * @return bool
	 */
	public function accepts( $token );

	/**
	 * Tokens in the list now, the user's and ours, unescaped.
	 *
	 * @return string[]
	 * @throws AdapterError When the list cannot be read.
	 */
	public function current();

	/**
	 * Replaces the list and regenerates whatever the plugin serves from.
	 *
	 * @param string[] $tokens New list.
	 * @throws AdapterError When the change could not be made.
	 */
	public function write( array $tokens );
}
