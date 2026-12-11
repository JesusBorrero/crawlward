<?php
/**
 * Plugin deactivation.
 *
 * @package Crawlward
 */

namespace Crawlward\Lifecycle;

use Crawlward\Cron;

defined( 'ABSPATH' ) || exit;

/**
 * Stops scheduled work; data stays until uninstall.
 */
class Deactivator {

	/**
	 * Deactivation hook.
	 */
	public static function deactivate() {
		foreach ( Cron::HOOKS as $hook ) {
			wp_clear_scheduled_hook( $hook );
		}
	}
}
