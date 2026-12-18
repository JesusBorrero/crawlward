<?php
/**
 * Plugin Name:       Crawlward – AI Bot Analytics, Blocker & llms.txt
 * Plugin URI:        https://crawlward.com
 * Description:       See which AI bots crawl your site, verify them, choose who gets in, and compare what they take with the visits they send back.
 * Version:           0.1.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Crawlward
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       crawlward
 *
 * @package Crawlward
 */

defined( 'ABSPATH' ) || exit;

define( 'CRAWLWARD_VERSION', '0.1.0' );
define( 'CRAWLWARD_FILE', __FILE__ );
define( 'CRAWLWARD_DIR', __DIR__ . '/' );
define( 'CRAWLWARD_DB_VERSION', 4 );
if ( ! defined( 'CRAWLWARD_REGISTRY_URL' ) ) {
	define( 'CRAWLWARD_REGISTRY_URL', 'https://registry.crawlward.com/registry.json' ); // Override in wp-config.php for staging (https only).
}
if ( ! defined( 'CRAWLWARD_PING_URL' ) ) {
	define( 'CRAWLWARD_PING_URL', 'https://ping.crawlward.com/v1/ping' ); // Opt-in usage ping; override in wp-config.php for staging (https only).
}

require_once CRAWLWARD_DIR . 'includes/Autoloader.php';
\Crawlward\Autoloader::register( CRAWLWARD_DIR . 'includes' );

\Crawlward\Plugin::boot( __FILE__ );
