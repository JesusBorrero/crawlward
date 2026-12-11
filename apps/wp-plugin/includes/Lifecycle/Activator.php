<?php
/**
 * Plugin activation.
 *
 * @package Crawlward
 */

namespace Crawlward\Lifecycle;

use Crawlward\Db\Migrator;
use Crawlward\Options;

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
		Migrator::maybe_upgrade();
		foreach ( Options::defaults() as $name => $default ) {
			add_option( $name, $default['value'], '', $default['autoload'] ? 'yes' : 'no' );
		}
	}
}
