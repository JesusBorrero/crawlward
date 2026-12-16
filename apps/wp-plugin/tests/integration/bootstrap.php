<?php
/**
 * Integration bootstrap: WordPress test suite inside @wordpress/env (tests-cli container).
 *
 * @package Crawlward
 */

$crawlward_tests_dir = getenv( 'WP_TESTS_DIR' ) ? getenv( 'WP_TESTS_DIR' ) : '/wordpress-phpunit';

define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', dirname( __DIR__, 2 ) . '/vendor/yoast/phpunit-polyfills' );

require_once $crawlward_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	function () {
		require dirname( __DIR__, 2 ) . '/crawlward.php';
	}
);

require $crawlward_tests_dir . '/includes/bootstrap.php';
require_once __DIR__ . '/Tables.php';
require_once __DIR__ . '/Contract.php';
require_once __DIR__ . '/Digests.php';
require_once __DIR__ . '/RestCase.php';
