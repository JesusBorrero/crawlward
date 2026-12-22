<?php
/**
 * Each cache plugin adapter against a stub of that plugin's own API.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

use Crawlward\Cache\Adapter\LiteSpeed;
use Crawlward\Cache\Adapter\W3TotalCache;
use Crawlward\Cache\Adapter\WpFastestCache;
use Crawlward\Cache\Adapter\WpRocket;
use Crawlward\Cache\Adapter\WpSuperCache;
use Crawlward\Cache\AdapterError;
use Crawlward\Cache\Integration;
use Crawlward\Options;
use WP_UnitTestCase;

class CacheAdaptersTest extends WP_UnitTestCase {

	const LIST = array( 'MyBot', 'GPTBot', 'AGI Agent', 'bigsur.ai' );

	/** @var string Temporary folder with a trailing slash. */
	private $dir;

	public function set_up() {
		parent::set_up();
		$this->dir = get_temp_dir() . uniqid( 'crawlward', true ) . '/';
		mkdir( $this->dir );
	}

	public function tear_down() {
		WpRocket::$ours = null;
		foreach ( array_diff( scandir( $this->dir ), array( '.', '..' ) ) as $file ) {
			unlink( $this->dir . $file );
		}
		rmdir( $this->dir );
		parent::tear_down();
	}

	/** Runs first: the stubs below stay loaded for the rest of the process. */
	public function test_inactive_without_the_plugins() {
		$adapters = Integration::adapters();
		$this->assertCount( 5, $adapters );
		$ids = array();
		foreach ( $adapters as $adapter ) {
			$this->assertFalse( $adapter->active(), $adapter->name() );
			$ids[] = $adapter->id();
		}
		$this->assertSame( $ids, array_unique( $ids ) );
	}

	private static function load( $stub ) {
		require_once __DIR__ . '/stubs/' . $stub . '.php';
	}

	private static function error( callable $step ) {
		try {
			$step();
		} catch ( AdapterError $e ) {
			return $e->getMessage();
		}
		self::fail( 'No AdapterError.' );
	}

	private function super_cache( $extra = '' ) {
		self::load( 'wp-super-cache' );
		$GLOBALS['wp_cache_config_file'] = $this->dir . 'wp-cache-config.php';
		$GLOBALS['wp_cache_mod_rewrite'] = 0;
		$GLOBALS['super_cache_enabled']  = true;
		unset( $GLOBALS['wpsc_plugins'], $GLOBALS[ WpSuperCache::SETTING ] );
		file_put_contents( $GLOBALS['wp_cache_config_file'], "<?php\n\$cache_rejected_user_agent = array ( 0 => 'bot', );\n" . $extra . "\$cache_enabled = true;\n" );
		return new WpSuperCache();
	}

	public function test_wp_super_cache_round_trip() {
		$adapter = $this->super_cache();
		$before  = file_get_contents( $GLOBALS['wp_cache_config_file'] );
		$this->assertTrue( $adapter->active() );
		$this->assertNull( $adapter->problem() );
		$this->assertSame( array(), $adapter->current() );
		$adapter->write( self::LIST );
		$this->assertSame( self::LIST, $adapter->current() );
		// What the next request reads before WordPress starts.
		unset( $GLOBALS['wpsc_plugins'], $GLOBALS[ WpSuperCache::SETTING ] );
		include $GLOBALS['wp_cache_config_file'];
		$this->assertSame( self::LIST, ${ WpSuperCache::SETTING } );
		$this->assertSame( array( 'bot' ), $cache_rejected_user_agent );
		$this->assertCount( 1, $wpsc_plugins );
		$this->assertFileExists( ABSPATH . $wpsc_plugins[0] );
		$GLOBALS['wpsc_plugins']          = $wpsc_plugins;
		$GLOBALS[ WpSuperCache::SETTING ] = ${ WpSuperCache::SETTING };
		$adapter->write( array( 'GPTBot' ) );
		$this->assertCount( 1, $GLOBALS['wpsc_plugins'] );
		$adapter->write( array() );
		$this->assertSame( $before, file_get_contents( $GLOBALS['wp_cache_config_file'] ) );
		$this->assertSame( array(), $adapter->current() );
	}

	/** WP-CLI loads plugins inside a function, so the variables of wp-cache-config.php are not global there. */
	public function test_wp_super_cache_undo_under_wp_cli() {
		$adapter = $this->super_cache();
		$before  = file_get_contents( $GLOBALS['wp_cache_config_file'] );
		$adapter->write( self::LIST );
		unset( $GLOBALS[ WpSuperCache::SETTING ] );
		$this->assertSame( self::LIST, $adapter->current() );
		$adapter->write( array() );
		$this->assertSame( $before, file_get_contents( $GLOBALS['wp_cache_config_file'] ) );
	}

	public function test_wp_super_cache_keeps_other_addons() {
		$adapter                 = $this->super_cache( "\$wpsc_plugins = array ( 0 => 'other.php', );\n" );
		$GLOBALS['wpsc_plugins'] = array( 'other.php' );
		$adapter->write( self::LIST );
		$this->assertContains( 'other.php', $GLOBALS['wpsc_plugins'] );
		$this->assertCount( 2, $GLOBALS['wpsc_plugins'] );
		$adapter->write( array() );
		$this->assertSame( array( 'other.php' ), $GLOBALS['wpsc_plugins'] );
		$this->assertStringContainsString( 'other.php', file_get_contents( $GLOBALS['wp_cache_config_file'] ) );
	}

	public function test_wp_super_cache_not_writable() {
		$adapter                         = $this->super_cache();
		$GLOBALS['wp_cache_config_file'] = $this->dir . 'missing.php';
		$this->assertSame(
			'wp-cache-config.php is not writable',
			self::error(
				function () use ( $adapter ) {
					$adapter->write( self::LIST );
				}
			)
		);
		$this->assertSame( array(), $adapter->current() );
	}

	/** On Windows ABSPATH mixes both kinds of slash. */
	public function test_wp_super_cache_addon_path() {
		$this->assertSame( 'wp-content/plugins/crawlward/' . WpSuperCache::ADDON, WpSuperCache::addon( 'C:\\site\\wp-content\\plugins\\crawlward', 'C:\\site/' ) );
		$this->assertSame( 'wp-content/plugins/crawlward/' . WpSuperCache::ADDON, WpSuperCache::addon( '/var/www/wp-content/plugins/crawlward', '/var/www/' ) );
		$this->assertSame( '/srv/crawlward/' . WpSuperCache::ADDON, WpSuperCache::addon( '/srv/crawlward', '/var/www/' ) );
	}

	public function test_wp_super_cache_expert_mode_is_a_problem() {
		$adapter                         = $this->super_cache();
		$GLOBALS['wp_cache_mod_rewrite'] = 1;
		$this->assertStringContainsString( 'Simple', $adapter->problem() );
		$GLOBALS['super_cache_enabled'] = false;
		$this->assertNull( $adapter->problem() );
	}

	private function w3tc( $enabled = true ) {
		self::load( 'w3-total-cache' );
		\W3TC\PgCache_Environment::$rules = array();
		\W3TC\PgCache_Environment::$fails = false;
		\W3TC\Config::$sticky             = array();
		\W3TC\Config::$stored             = array(
			'pgcache.enabled'   => $enabled,
			'pgcache.reject.ua' => array( 'MyBot' ),
			'other'             => 'kept',
		);
		return new W3TotalCache();
	}

	public function test_w3tc_round_trip() {
		$adapter = $this->w3tc();
		$this->assertTrue( $adapter->active() );
		$this->assertSame( array( 'MyBot' ), $adapter->current() );
		$adapter->write( self::LIST );
		$this->assertSame( self::LIST, $adapter->current() );
		$this->assertSame( 'kept', \W3TC\Config::$stored['other'] );
		$this->assertSame( array( self::LIST ), \W3TC\PgCache_Environment::$rules );
	}

	public function test_w3tc_check_confirms_removed_bots() {
		$adapter              = $this->w3tc();
		\W3TC\Config::$sticky = array( 'MyBot' );
		$this->assertSame(
			'W3 Total Cache did not save the setting',
			self::error(
				function () use ( $adapter ) {
					$adapter->write( array( 'GPTBot' ) );
				}
			)
		);
	}

	public function test_w3tc_rules_failure_is_reported() {
		$adapter                          = $this->w3tc();
		\W3TC\PgCache_Environment::$fails = true;
		$this->assertSame(
			'/.htaccess could not be written',
			self::error(
				function () use ( $adapter ) {
					$adapter->write( self::LIST );
				}
			)
		);
	}

	public function test_w3tc_page_cache_off_writes_no_rules() {
		$adapter = $this->w3tc( false );
		$adapter->write( self::LIST );
		$this->assertSame( self::LIST, $adapter->current() );
		$this->assertSame( array(), \W3TC\PgCache_Environment::$rules );
	}

	private function litespeed() {
		self::load( 'litespeed-cache' );
		\LiteSpeed\Htaccess::$writable = true;
		\LiteSpeed\Conf::$refuses      = false;
		\LiteSpeed\Conf::$stored       = array( 'cache-exc_useragents' => array( 'MyBot' ) );
		return new LiteSpeed();
	}

	public function test_litespeed_round_trip() {
		$adapter = $this->litespeed();
		$this->assertTrue( $adapter->active() );
		$this->assertSame( array( 'MyBot' ), $adapter->current() );
		$adapter->write( self::LIST );
		$this->assertSame( self::LIST, $adapter->current() );
	}

	public function test_litespeed_failures() {
		$adapter                       = $this->litespeed();
		$write                         = function () use ( $adapter ) {
			$adapter->write( self::LIST );
		};
		\LiteSpeed\Htaccess::$writable = false;
		$this->assertSame( '.htaccess is not writable', self::error( $write ) );
		$this->assertSame( array( 'MyBot' ), $adapter->current() );
		\LiteSpeed\Htaccess::$writable = true;
		\LiteSpeed\Conf::$refuses      = true;
		$this->assertSame( 'LiteSpeed Cache did not save the setting', self::error( $write ) );
	}

	public function test_litespeed_on_openlitespeed_is_a_problem() {
		$this->assertNull( $this->litespeed()->problem() );
		$this->assertStringContainsString( 'OpenLiteSpeed', LiteSpeed::problem_on( 'LITESPEED_SERVER_OLS' ) );
		foreach ( array( 'LITESPEED_SERVER_ENT', 'LITESPEED_SERVER_ADC', 'NONE', null ) as $type ) {
			$this->assertNull( LiteSpeed::problem_on( $type ) );
		}
	}

	private function rocket( array $own = array( 'MyBot' ) ) {
		self::load( 'wp-rocket' );
		$GLOBALS['stub_rocket'] = array(
			'cache_reject_ua' => $own,
			'file'            => $this->dir . 'example.org.php',
			'flushed'         => 0,
		);
		return new WpRocket();
	}

	public function test_wp_rocket_round_trip() {
		$adapter = $this->rocket();
		rocket_generate_config_file();
		$before = file_get_contents( $GLOBALS['stub_rocket']['file'] );
		$this->assertTrue( $adapter->active() );
		$this->assertSame( array( 'MyBot' ), $adapter->current() );
		$adapter->write( self::LIST );
		$this->assertSame( self::LIST, $adapter->current() );
		$this->assertSame( array( 'MyBot' ), $GLOBALS['stub_rocket']['cache_reject_ua'], 'WP Rocket\'s own option is untouched' );
		$this->assertSame( 1, $GLOBALS['stub_rocket']['flushed'] );
		$this->assertStringContainsString( 'GPTBot', file_get_contents( $GLOBALS['stub_rocket']['file'] ) );
		$adapter->write( array( 'MyBot' ) );
		$this->assertSame( $before, file_get_contents( $GLOBALS['stub_rocket']['file'] ) );
	}

	/** On a later request WP Rocket regenerates its files by itself: the tokens come from our record. */
	public function test_wp_rocket_filter_reads_the_record() {
		$adapter = $this->rocket();
		$this->assertSame( array( 'MyBot' ), apply_filters( 'rocket_cache_reject_ua', array( 'MyBot' ) ) );
		update_option( Options::CACHE_INTEGRATION, array( 'adapters' => array( 'wp-rocket' => array( 'added' => array( 'GPTBot' ) ) ) ) );
		$this->assertSame( array( 'MyBot', 'GPTBot' ), $adapter->current() );
		$this->assertStringContainsString( 'GPTBot', get_rocket_cache_reject_ua() );
	}

	/** WP Rocket uses the pattern twice: unanchored and case-sensitive in PHP, anchored at the start in .htaccess. */
	public function test_wp_rocket_filter_escapes() {
		$this->rocket( array() )->write( array( 'Bot.v2', 'AGI Agent', 'GPTBot' ) );
		$pattern = get_rocket_cache_reject_ua();
		$this->assertStringContainsString( 'Bot\.v2', $pattern );
		foreach ( array( '#' . $pattern . '#', '#^(' . $pattern . ').*#i' ) as $regex ) {
			foreach ( array( 'Mozilla/5.0 (compatible; GPTBot/1.1)', 'x AGI Agent', 'Bot.v2', 'WhatsApp/2' ) as $agent ) {
				$this->assertSame( 1, preg_match( $regex, $agent ), $agent );
			}
			foreach ( array( 'Mozilla/5.0 Chrome/140', 'Botxv2', 'AGI' ) as $agent ) {
				$this->assertSame( 0, preg_match( $regex, $agent ), $agent );
			}
		}
	}

	public function test_wp_rocket_config_not_writable() {
		$adapter                        = $this->rocket();
		$GLOBALS['stub_rocket']['file'] = $this->dir . 'missing/example.org.php';
		$this->assertSame(
			'WP Rocket\'s configuration file is not writable',
			self::error(
				function () use ( $adapter ) {
					$adapter->write( self::LIST );
				}
			)
		);
	}

	public function test_wp_rocket_no_query_on_human_request() {
		global $wpdb;
		$before = $wpdb->num_queries;
		Integration::register();
		$this->assertSame( $before, $wpdb->num_queries );
		$this->assertNotFalse( has_filter( 'rocket_cache_reject_ua', array( WpRocket::class, 'filter' ) ) );
	}

	const WPFC_HTACCESS = "# BEGIN WpFastestCache\n# Start WPFC Exclude\nRewriteCond %{HTTP_USER_AGENT} !MyBot [NC]\n# End WPFC Exclude\n# END WpFastestCache\n\n# BEGIN WordPress\n# END WordPress\n";

	const WPFC_RULES = array(
		array(
			'prefix'  => 'startwith',
			'content' => 'GPTBot',
			'type'    => 'page',
		),
		array(
			'prefix'  => 'contain',
			'content' => 'MyBot',
			'type'    => 'useragent',
		),
	);

	private function fastest( $htaccess = self::WPFC_HTACCESS ) {
		self::load( 'wp-fastest-cache' );
		$GLOBALS['wp_fastest_cache']->path   = $this->dir;
		$GLOBALS['wp_fastest_cache']->breaks = false;
		if ( null !== $htaccess ) {
			file_put_contents( $this->dir . '.htaccess', $htaccess );
		}
		update_option( 'WpFastestCacheExclude', wp_json_encode( self::WPFC_RULES ) );
		return new WpFastestCache();
	}

	public function test_wp_fastest_cache_round_trip() {
		$adapter = $this->fastest();
		$this->assertTrue( $adapter->active() );
		$this->assertSame( array( 'MyBot' ), $adapter->current() );
		$adapter->write( array( 'MyBot', 'GPTBot', 'bigsur.ai' ) );
		$this->assertSame( array( 'MyBot', 'GPTBot', 'bigsur.ai' ), $adapter->current() );
		$htaccess = file_get_contents( $this->dir . '.htaccess' );
		$this->assertStringContainsString( 'RewriteCond %{HTTP_USER_AGENT} !bigsur\.ai [NC]', $htaccess );
		$this->assertStringContainsString( '# BEGIN WordPress', $htaccess );
		$adapter->write( array( 'MyBot' ) );
		$this->assertSame( wp_json_encode( self::WPFC_RULES ), get_option( 'WpFastestCacheExclude' ) );
		$this->assertSame( self::WPFC_HTACCESS, file_get_contents( $this->dir . '.htaccess' ) );
	}

	public function test_wp_fastest_cache_without_rules() {
		$adapter = $this->fastest( null );
		delete_option( 'WpFastestCacheExclude' );
		$this->assertSame( array(), $adapter->current() );
		$adapter->write( array( 'GPTBot' ) );
		$this->assertSame( array( 'GPTBot' ), $adapter->current() );
		$this->assertFileDoesNotExist( $this->dir . '.htaccess' );
		$adapter->write( array() );
		$this->assertFalse( get_option( 'WpFastestCacheExclude' ) );
	}

	/** A space would end the rewrite rule's pattern and break the whole .htaccess, and with it the site. */
	public function test_wp_fastest_cache_refuses_spaces() {
		$adapter = $this->fastest();
		$this->assertTrue( $adapter->accepts( 'bigsur.ai' ) );
		$this->assertFalse( $adapter->accepts( 'AGI Agent' ) );
		self::error(
			function () use ( $adapter ) {
				$adapter->write( self::LIST );
			}
		);
		$this->assertSame( self::WPFC_HTACCESS, file_get_contents( $this->dir . '.htaccess' ) );
		$this->assertSame( array( 'MyBot' ), $adapter->current() );
	}

	public function test_wp_fastest_cache_restores_a_broken_htaccess() {
		$adapter                             = $this->fastest();
		$GLOBALS['wp_fastest_cache']->breaks = true;
		$this->assertSame(
			'.htaccess could not be updated',
			self::error(
				function () use ( $adapter ) {
					$adapter->write( array( 'MyBot', 'GPTBot' ) );
				}
			)
		);
		$this->assertSame( self::WPFC_HTACCESS, file_get_contents( $this->dir . '.htaccess' ) );
		$this->assertSame( array( 'MyBot' ), $adapter->current() );
		delete_option( 'WpFastestCacheExclude' );
		self::error(
			function () use ( $adapter ) {
				$adapter->write( array( 'GPTBot' ) );
			}
		);
		$this->assertFalse( get_option( 'WpFastestCacheExclude' ) );
	}

	/** Their list was saved in a shape we do not know: leave it alone. */
	public function test_wp_fastest_cache_unreadable_rules() {
		$adapter = $this->fastest();
		update_option( 'WpFastestCacheExclude', '{broken' );
		self::error( array( $adapter, 'current' ) );
		$this->assertSame( '{broken', get_option( 'WpFastestCacheExclude' ) );
	}
}
