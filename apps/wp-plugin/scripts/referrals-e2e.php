<?php
/**
 * Steps of the referral end-to-end check that need WordPress. Run by scripts/wp.mjs: wp eval-file referrals-e2e.php <step>.
 * Prints one JSON line.
 *
 * @package Crawlward
 */

use Crawlward\Data\Days;
use Crawlward\Referrals\Check;

// phpcs:disable WordPress.DB, WordPress.NamingConventions.PrefixAllGlobals
$step       = isset( $args[0] ) ? $args[0] : '';
$value      = isset( $args[1] ) ? $args[1] : '';
$permalinks = function ( $structure ) {
	update_option( 'permalink_structure', $structure );
	flush_rewrite_rules();
};
// Visits from OpenAI to the home page today.
$table = $GLOBALS['wpdb']->prefix . 'crawlward_daily_referral';
$where = $GLOBALS['wpdb']->prepare( 'day = %s AND operator_id = %s AND path = %s', Days::today( time(), wp_timezone() ), 'openai', '/' );
$out   = null;

switch ( $step ) {
	case 'setup':
		$out = array(
			'home'       => home_url( '/' ),
			'permalinks' => (string) get_option( 'permalink_structure' ),
		);
		$permalinks( '/%postname%/' );
		break;
	case 'plain':
		$permalinks( '' );
		break;
	case 'visits':
		$out = (int) $GLOBALS['wpdb']->get_var( "SELECT SUM(visits) FROM {$table} WHERE {$where}" );
		break;
	case 'check':
		// WP-CLI runs in its own container, where the site's public address leads nowhere: same request, sent to the web server.
		add_filter(
			'pre_http_request',
			function ( $pre, $request, $url ) {
				$parts = wp_parse_url( $url );
				if ( 'wordpress' === $parts['host'] ) {
					return $pre;
				}
				$request['headers']['Host'] = $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
				return wp_remote_request( 'http://wordpress' . ( isset( $parts['path'] ) ? $parts['path'] : '/' ) . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' ), $request );
			},
			10,
			3
		);
		$out = Check::run();
		break;
	case 'cleanup': // Leaves the visits the site had before.
		$GLOBALS['wpdb']->query( (int) $value > 0 ? $GLOBALS['wpdb']->prepare( "UPDATE {$table} SET visits = %d WHERE {$where}", $value ) : "DELETE FROM {$table} WHERE {$where}" );
		$permalinks( isset( $args[2] ) ? $args[2] : '' );
		break;
}
echo wp_json_encode( $out ), "\n";
