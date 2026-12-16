<?php
/**
 * Prints the weekly email about the last complete week as one JSON line, without sending it. Run by
 * scripts/email-preview.mjs and scripts/wp.mjs: wp eval-file email-preview.php.
 *
 * @package Crawlward
 */

use Crawlward\Email\Render;
use Crawlward\Email\Weekly;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
if ( 'local' !== wp_get_environment_type() ) {
	WP_CLI::error( 'This is not a local test site (WP_ENVIRONMENT_TYPE is not "local").' );
}
$letter = Weekly::compose( time(), false )['letter'];
echo wp_json_encode(
	array(
		'subject' => $letter['subject'],
		'html'    => Render::html( $letter ),
		'text'    => Render::text( $letter ),
	)
), "\n";
