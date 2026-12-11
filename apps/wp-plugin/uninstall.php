<?php
/**
 * Runs when the plugin is deleted. WordPress does not load crawlward.php first.
 *
 * @package Crawlward
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/Autoloader.php';
\Crawlward\Autoloader::register( __DIR__ . '/includes' );

\Crawlward\Lifecycle\Uninstaller::run();
