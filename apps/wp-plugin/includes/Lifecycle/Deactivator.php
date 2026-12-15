<?php
/**
 * Plugin deactivation.
 *
 * @package Crawlward
 */

namespace Crawlward\Lifecycle;

use Crawlward\Cache\Integration;
use Crawlward\Cron;
use Crawlward\FailSafe;

defined( 'ABSPATH' ) || exit;

/**
 * Stops scheduled work and undoes the cache plugin changes; data stays until uninstall.
 */
class Deactivator {

	/**
	 * Deactivation hook.
	 */
	public static function deactivate() {
		FailSafe::run( array( Integration::class, 'revert_all' ) ); // The switch keeps its value for the next activation.
		foreach ( Cron::HOOKS as $hook ) {
			wp_clear_scheduled_hook( $hook );
		}
	}
}
