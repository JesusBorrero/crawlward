<?php
/**
 * Unit test bootstrap: no WordPress. Pure classes only.
 *
 * @package Crawlward
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', sys_get_temp_dir() . '/' );
}

require dirname( __DIR__, 2 ) . '/vendor/autoload.php';
require dirname( __DIR__, 2 ) . '/includes/Autoloader.php';

\Crawlward\Autoloader::register( dirname( __DIR__, 2 ) . '/includes' );
