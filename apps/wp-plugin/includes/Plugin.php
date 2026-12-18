<?php
/**
 * Wires the plugin into WordPress.
 *
 * @package Crawlward
 */

namespace Crawlward;

use Crawlward\Admin\Page;
use Crawlward\Admin\Setup;
use Crawlward\Cache\Integration;
use Crawlward\Cache\SelfTest;
use Crawlward\Data\Retention;
use Crawlward\Data\Rollup;
use Crawlward\Data\Scheduler;
use Crawlward\Db\Migrator;
use Crawlward\Detection\Classifier;
use Crawlward\Email\Weekly;
use Crawlward\Ping\Weekly as UsagePing;
use Crawlward\Lifecycle\Activator;
use Crawlward\Lifecycle\Deactivator;
use Crawlward\Llms\Check;
use Crawlward\Llms\Content;
use Crawlward\Llms\Server;
use Crawlward\Logging\Logger;
use Crawlward\Policy\Enforcer;
use Crawlward\Policy\Robots;
use Crawlward\Policy\SpoofGate;
use Crawlward\Referrals\Beacon;
use Crawlward\Referrals\Check as ReferralCheck;
use Crawlward\Referrals\Endpoint;
use Crawlward\Referrals\Tracking;
use Crawlward\Registry\Store;
use Crawlward\Registry\Sync;
use Crawlward\Rest\Api;

defined( 'ABSPATH' ) || exit;

/**
 * Bootstrap.
 */
class Plugin {

	/**
	 * Classifies the request, then registers lifecycle hooks, the schema upgrade check and registry refreshes.
	 *
	 * @param string $plugin_file Main plugin file.
	 */
	public static function boot( $plugin_file ) {
		self::detect( $_SERVER );
		register_activation_hook( $plugin_file, array( Activator::class, 'activate' ) );
		register_deactivation_hook( $plugin_file, array( Deactivator::class, 'deactivate' ) );
		add_action(
			'plugins_loaded',
			function () {
				FailSafe::run( array( Migrator::class, 'maybe_upgrade' ) );
			}
		);
		add_action( 'admin_init', array( __CLASS__, 'admin_init' ) );
		add_action( 'init', array( __CLASS__, 'cron_init' ) );
		add_action( 'admin_init', array( Setup::class, 'open' ), 20 );
		Page::register( $plugin_file );
		add_action( 'crawlward_rollup', array( Rollup::class, 'hook' ) );
		add_action( 'crawlward_rollup', array( SpoofGate::class, 'hook' ), 20 );
		add_action( 'crawlward_retention', array( Retention::class, 'hook' ) );
		add_action( Sync::HOOK, array( Sync::class, 'hook' ) );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'upgrader_process_complete' ), 10, 2 );
		add_filter( 'robots_txt', array( Robots::class, 'filter' ), 100 );
		add_action( Check::HOOK, array( Check::class, 'hook' ) );
		add_action( 'update_option_' . Options::SETTINGS, array( Check::class, 'on_settings_update' ), 10, 2 );
		Integration::register();
		add_action( 'rest_api_init', array( Endpoint::class, 'register' ) );
		add_action( 'rest_api_init', array( Api::class, 'register' ) );
		add_action( 'wp_footer', array( Beacon::class, 'output' ) );
		add_action( 'update_option_' . Options::SETTINGS, array( Tracking::class, 'on_settings_update' ), 10, 2 );
		add_action( SelfTest::HOOK, array( SelfTest::class, 'hook' ) );
		add_action( SelfTest::ONCE_HOOK, array( SelfTest::class, 'hook' ) );
		add_action( SelfTest::HOOK, array( ReferralCheck::class, 'hook' ), 20 );
		add_action( SelfTest::ONCE_HOOK, array( ReferralCheck::class, 'hook' ), 20 );
		add_action( 'crawlward_retention', array( ReferralCheck::class, 'daily' ), 20 );
		add_action( 'switch_theme', array( ReferralCheck::class, 'on_theme_switch' ) );
		add_action( Weekly::HOOK, array( Weekly::class, 'hook' ) );
		add_action( 'update_option_' . Options::SETTINGS, array( Weekly::class, 'on_settings_update' ), 10, 2 );
		add_action( UsagePing::HOOK, array( UsagePing::class, 'hook' ) );
		add_action( 'update_option_' . Options::SETTINGS, array( UsagePing::class, 'on_settings_update' ), 10, 2 );
		Server::register( $_SERVER );
		Content::register_flush_hooks();
	}

	/**
	 * Classifies the current request, stores the result in Request, and blocks it when the policy says so.
	 * Skipped on the command line.
	 *
	 * @param array  $server $_SERVER-shaped array.
	 * @param string $sapi   PHP SAPI name.
	 */
	public static function detect( array $server, $sapi = PHP_SAPI ) {
		if ( 'cli' === $sapi ) {
			return;
		}
		Request::set(
			FailSafe::run(
				function () use ( $server ) {
					return Classifier::classify( $server );
				}
			)
		);
		if ( null !== Request::classification() ) {
			if ( SelfTest::BOT_ID === Request::classification()->bot_id ) { // Our own visit: never blocked, never logged.
				FailSafe::run(
					function () use ( $server ) {
						SelfTest::respond( $server );
					}
				);
				return;
			}
			add_action( 'shutdown', array( Logger::class, 'shutdown' ) );
			FailSafe::run(
				function () use ( $server ) {
					Enforcer::enforce( $server );
				}
			);
		}
	}

	/**
	 * Keeps registry data current after updates that bypass the upgrader (FTP, upload), makes sure the
	 * rollup and retention jobs are scheduled and that the autoloaded spoof gate option exists. Administrators only:
	 * admin-ajax.php and admin-post.php fire admin_init for anyone, logged in or not (cron covers the schedule).
	 */
	public static function admin_init() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		FailSafe::run( array( Store::class, 'ensure_current' ) );
		FailSafe::run( array( Scheduler::class, 'ensure' ) );
		FailSafe::run( array( SpoofGate::class, 'ensure_option' ) );
		FailSafe::run( array( Integration::class, 'finish_rules' ) );
	}

	/**
	 * On cron requests only: puts back any lost job, so a site nobody administers keeps its schedule.
	 */
	public static function cron_init() {
		if ( wp_doing_cron() ) {
			FailSafe::run( array( Scheduler::class, 'ensure' ) );
		}
	}

	/**
	 * Refreshes registry data right after WordPress updates this plugin.
	 *
	 * @param mixed $upgrader Upgrader instance.
	 * @param mixed $extra    Hook data.
	 */
	public static function upgrader_process_complete( $upgrader, $extra ) {
		FailSafe::run(
			function () use ( $upgrader, $extra ) {
				Store::on_upgrade( $upgrader, $extra );
			}
		);
	}
}
