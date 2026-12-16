<?php
/**
 * The Crawlward screen in the admin area: one menu item and one React app.
 *
 * @package Crawlward
 */

namespace Crawlward\Admin;

use Crawlward\Options;
use Crawlward\Policy\Writer;
use Crawlward\Referrals\Endpoint;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the page and loads its files on that page only.
 */
class Page {

	const SLUG       = 'crawlward';
	const HANDLE     = 'crawlward-admin';
	const CAPABILITY = 'manage_options';

	/**
	 * Tests only: another folder with the built files, ending in a slash.
	 *
	 * @var string|null
	 */
	public static $build = null;

	/**
	 * Hooks of the admin area.
	 *
	 * @param string $plugin_file Main plugin file.
	 */
	public static function register( $plugin_file ) {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( $plugin_file ), array( __CLASS__, 'links' ) );
	}

	/**
	 * The address of the page.
	 *
	 * @param array $args More query arguments.
	 * @return string
	 */
	public static function url( array $args = array() ) {
		return add_query_arg( array( 'page' => self::SLUG ) + $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Adds the menu item.
	 */
	public static function menu() {
		add_menu_page( 'Crawlward', 'Crawlward', self::CAPABILITY, self::SLUG, array( __CLASS__, 'render' ), 'dashicons-visibility' );
	}

	/**
	 * Adds a link to our row on the Plugins page.
	 *
	 * @param array $links Links of the row.
	 * @return array
	 */
	public static function links( $links ) {
		$link = sprintf( '<a href="%s">%s</a>', esc_url( self::url( array( 'tab' => 'settings' ) ) ), esc_html__( 'Settings', 'crawlward' ) );
		return array_merge( array( 'crawlward' => $link ), (array) $links );
	}

	/**
	 * Loads the app, on its own page only.
	 *
	 * @param string $hook Hook of the current admin page.
	 */
	public static function enqueue( $hook ) {
		if ( 'toplevel_page_' . self::SLUG !== $hook || ! self::built() ) {
			return;
		}
		$asset = require self::folder() . 'index.asset.php';
		$url   = plugins_url( 'build/', CRAWLWARD_FILE );
		wp_enqueue_script( self::HANDLE, $url . 'index.js', $asset['dependencies'], $asset['version'], true );
		wp_set_script_translations( self::HANDLE, 'crawlward' );
		wp_add_inline_script( self::HANDLE, 'window.crawlwardAdmin = ' . wp_json_encode( self::start(), JSON_HEX_TAG | JSON_UNESCAPED_SLASHES ) . ';', 'before' );
		wp_enqueue_style( self::HANDLE, $url . 'index.css', array( 'wp-components' ), $asset['version'] );
		wp_style_add_data( self::HANDLE, 'rtl', 'replace' );
	}

	/**
	 * Prints the place the app fills, or what is wrong.
	 */
	public static function render() {
		if ( ! self::built() ) {
			echo '<div class="wrap"><h1>Crawlward</h1><div class="notice notice-error"><p>' . esc_html__( 'Crawlward is incomplete. Please install it again.', 'crawlward' ) . '</p></div></div>';
			return;
		}
		// WordPress moves notices behind .wp-header-end; without it they would land inside our title.
		echo '<div class="wrap"><hr class="wp-header-end"><div id="crawlward-admin"></div><noscript><div class="notice notice-error"><p>' . esc_html__( 'Crawlward needs JavaScript. Please switch it on in your browser and reload this page.', 'crawlward' ) . '</p></div></noscript></div>';
	}

	/**
	 * What the app needs to know before its first request.
	 *
	 * @return array
	 */
	private static function start() {
		$setup = get_option( Options::ONBOARDING );
		return array(
			'setupDone'    => isset( $setup['completed_at'] ),
			'enforcement'  => Writer::enforcement(),
			'restUrl'      => rest_url( Endpoint::REST_NAMESPACE ),
			'readingUrl'   => admin_url( 'options-reading.php' ),
			'permalinkUrl' => admin_url( 'options-permalink.php' ),
			'generalUrl'   => admin_url( 'options-general.php' ),
			'locale'       => str_replace( '_', '-', get_user_locale() ),
		);
	}

	/**
	 * Whether the built files are there.
	 *
	 * @return bool
	 */
	private static function built() {
		return is_readable( self::folder() . 'index.asset.php' );
	}

	/**
	 * Folder of the built files.
	 *
	 * @return string
	 */
	private static function folder() {
		return null === self::$build ? CRAWLWARD_DIR . 'build/' : self::$build;
	}
}
