<?php
/**
 * Plugin activation.
 *
 * @package Crawlward
 */

namespace Crawlward\Lifecycle;

use Crawlward\Admin\Setup;
use Crawlward\Cache\Integration;
use Crawlward\Cache\SelfTest;
use Crawlward\Data\Scheduler;
use Crawlward\Db\Migrator;
use Crawlward\Email\State;
use Crawlward\Options;
use Crawlward\Registry\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Creates or upgrades tables and adds default options without overwriting existing ones.
 */
class Activator {

	/**
	 * Activation hook.
	 *
	 * @param bool $network_wide Whether WordPress is activating across a multisite network.
	 */
	public static function activate( $network_wide = false ) {
		if ( is_multisite() && $network_wide ) {
			wp_die( esc_html__( 'Crawlward supports single sites only. Activate it on individual sites.', 'crawlward' ) );
		}
		try {
			Migrator::maybe_upgrade();
		} catch ( \Throwable $e ) {
			wp_die(
				esc_html(
					sprintf(
						/* translators: %s: database error details. */
						__( 'Crawlward could not create its database tables, so it was not activated. Details: %s', 'crawlward' ),
						$e->getMessage()
					)
				)
			);
		}
		foreach ( Options::defaults() as $name => $default ) {
			add_option( $name, $default['value'], '', $default['autoload'] ? 'yes' : 'no' );
		}
		// Bot detection data. A failure is recorded in the transient and does not stop activation.
		delete_transient( Store::FAILED_TRANSIENT );
		Store::install_bundled_if_newer();
		State::activated( time() );
		Scheduler::ensure();
		Integration::hook(); // Puts the cache exclusions back when the switch is still on.
		Setup::on_activation();
		SelfTest::schedule_soon(); // So the Health screen has a result on its first visit.
	}
}
