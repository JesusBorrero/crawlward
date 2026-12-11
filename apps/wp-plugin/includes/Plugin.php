<?php
/**
 * Wires the plugin into WordPress.
 *
 * @package Crawlward
 */

namespace Crawlward;

use Crawlward\Db\Migrator;
use Crawlward\Lifecycle\Activator;
use Crawlward\Lifecycle\Deactivator;

defined( 'ABSPATH' ) || exit;

/**
 * Bootstrap.
 */
class Plugin {

	/**
	 * Registers lifecycle hooks and the schema upgrade check.
	 *
	 * @param string $plugin_file Main plugin file.
	 */
	public static function boot( $plugin_file ) {
		register_activation_hook( $plugin_file, array( Activator::class, 'activate' ) );
		register_deactivation_hook( $plugin_file, array( Deactivator::class, 'deactivate' ) );
		add_action(
			'plugins_loaded',
			function () {
				FailSafe::run( array( Migrator::class, 'maybe_upgrade' ) );
			}
		);
	}
}
