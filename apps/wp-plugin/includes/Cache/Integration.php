<?php
/**
 * "Keep my cache plugin configured": tells cache plugins not to serve bots, and takes it back exactly.
 *
 * @package Crawlward
 */

namespace Crawlward\Cache;

use Crawlward\FailSafe;
use Crawlward\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Owns the record of what was added to which cache plugin (crawlward_cache_integration). Runs on admin, cron and
 * lifecycle requests only.
 */
class Integration {

	const SETTING = 'cache_autoconfig';

	/** Adapter classes. */
	const DEFAULTS = array(
		Adapter\WpRocket::class,
		Adapter\LiteSpeed::class,
		Adapter\W3TotalCache::class,
		Adapter\WpSuperCache::class,
		Adapter\WpFastestCache::class,
	);

	/** Actions cache plugins fire when their settings are saved. */
	const SETTINGS_HOOKS = array( 'update_option_wp_rocket_settings', 'w3tc_config_save', 'litespeed_update_confs', 'update_option_WpFastestCache', 'update_option_WpFastestCacheExclude' );

	const EMPTY_RECORD = array(
		'added'          => array(),
		'declined'       => array(),
		'applied'        => null,
		'error'          => null,
		'pending_revert' => false,
	);

	/** Cache plugins whose server rules (.htaccess, nginx) can only be rewritten on an admin request. */
	const SERVER_RULES = array( 'wp-rocket', 'w3-total-cache' );

	/**
	 * Tests only: overrides whether this runs under WP-CLI.
	 *
	 * @var bool|null
	 */
	public static $cli = null;

	/**
	 * Tests only: replaces the default adapters.
	 *
	 * @var Adapter[]|null
	 */
	public static $adapters = null;

	/**
	 * True while Crawlward itself is writing, so its own change is not taken for the user's.
	 *
	 * @var bool
	 */
	private static $writing = false;

	/**
	 * Registers the triggers. No query, no option read.
	 */
	public static function register() {
		add_action( 'update_option_' . Options::SETTINGS, array( __CLASS__, 'on_settings_update' ), 10, 2 );
		add_action( 'crawlward_registry_installed', array( __CLASS__, 'hook' ), 10, 0 );
		add_action( 'activated_plugin', array( __CLASS__, 'on_plugin_change' ) );
		add_action( 'deactivated_plugin', array( __CLASS__, 'on_plugin_change' ) );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'on_upgrade' ), 10, 2 );
		foreach ( self::SETTINGS_HOOKS as $hook ) {
			add_action( $hook, array( __CLASS__, 'on_cache_settings' ), 10, 0 );
		}
		add_filter( 'rocket_cache_reject_ua', array( Adapter\WpRocket::class, 'filter' ) );
		// Before every self-test, so it measures the current configuration.
		add_action( SelfTest::HOOK, array( __CLASS__, 'hook' ), 5, 0 );
		add_action( SelfTest::ONCE_HOOK, array( __CLASS__, 'hook' ), 5, 0 );
	}

	/**
	 * Supported cache plugins.
	 *
	 * @return Adapter[]
	 */
	public static function adapters() {
		if ( null !== self::$adapters ) {
			return self::$adapters;
		}
		return array_map(
			function ( $adapter ) {
				return new $adapter();
			},
			self::DEFAULTS
		);
	}

	/**
	 * Brings the cache plugins in line with the switch: configures them, or finishes undoing what is left.
	 */
	public static function reconcile() {
		if ( Options::flag( Options::settings(), self::SETTING ) ) {
			self::apply_all();
		} else {
			self::revert_all();
		}
	}

	/**
	 * Adds the bots to every active cache plugin. One failure does not stop the others.
	 *
	 * @return array<string,?string> Adapter id => error.
	 */
	public static function apply_all() {
		$index  = get_option( Options::REGISTRY_INDEX );
		$wanted = is_array( $index ) ? Tokens::from_index( $index ) : array();
		if ( is_multisite() || array() === $wanted ) { // No registry data is not "no bots".
			return array();
		}
		$out = array();
		foreach ( self::adapters() as $adapter ) {
			if ( ! $adapter->active() ) {
				continue;
			}
			$out[ $adapter->id() ] = self::guarded(
				$adapter,
				false,
				function () use ( $adapter, $wanted ) {
					self::apply( $adapter, $wanted );
				}
			);
		}
		$stored = self::stored();
		if ( ! isset( $stored['registry_version'], $index['version'] ) || $stored['registry_version'] !== $index['version'] ) {
			$stored['registry_version'] = isset( $index['version'] ) ? $index['version'] : null;
			update_option( Options::CACHE_INTEGRATION, $stored, false );
		}
		return $out;
	}

	/**
	 * Removes what Crawlward added. A cache plugin that is not active now is undone once it is active again.
	 *
	 * @return array<string,?string> Adapter id => error.
	 */
	public static function revert_all() {
		$out = array();
		foreach ( self::adapters() as $adapter ) {
			$record = self::record( $adapter->id() );
			if ( null === $record ) {
				continue;
			}
			if ( array() === $record['added'] ) {
				self::save( $adapter->id(), null );
				continue;
			}
			if ( ! $adapter->active() ) {
				self::save( $adapter->id(), array_merge( $record, array( 'pending_revert' => true ) ) );
				continue;
			}
			$out[ $adapter->id() ] = self::guarded(
				$adapter,
				true,
				function () use ( $adapter, $record ) {
					$current = $adapter->current();
					$write   = Plan::revert( $current, $record['added'] );
					if ( $write !== $current || null !== $record['error'] ) {
						self::write( $adapter, $write );
					}
					self::save( $adapter->id(), null );
				}
			);
		}
		return $out;
	}

	/**
	 * Everything the Health screen shows.
	 *
	 * @return array{enabled: bool, adapters: array[], hosts: string[], search_engines_cached: bool, multisite_unsupported: bool, selftest: array}
	 */
	public static function status() {
		$adapters = array();
		foreach ( self::adapters() as $adapter ) {
			$record     = self::record( $adapter->id() );
			$record     = null === $record ? self::EMPTY_RECORD : $record;
			$active     = $adapter->active();
			$problem    = $active ? FailSafe::run( array( $adapter, 'problem' ) ) : null;
			$adapters[] = array(
				'id'             => $adapter->id(),
				'name'           => $adapter->name(),
				'active'         => $active,
				'supported'      => null === $problem,
				'added_count'    => count( $record['added'] ),
				'applied'        => $record['applied'],
				'error'          => null === $problem ? $record['error'] : $problem,
				'pending_revert' => $record['pending_revert'],
				'pending_rules'  => in_array( $adapter->id(), self::stored()['pending_rules'], true ),
			);
		}
		$selftest = SelfTest::result();
		$headers  = array();
		foreach ( $selftest['pages'] as $page ) {
			$headers += isset( $page['cache_headers'] ) && is_array( $page['cache_headers'] ) ? $page['cache_headers'] : array();
		}
		return array(
			'enabled'               => Options::flag( Options::settings(), self::SETTING ),
			'adapters'              => $adapters,
			'hosts'                 => Hosts::detect( Hosts::signals( $headers ) ),
			'search_engines_cached' => true,
			'multisite_unsupported' => is_multisite(),
			'selftest'              => $selftest,
		);
	}

	/**
	 * Fail-safe reconcile for hooks.
	 */
	public static function hook() {
		FailSafe::run( array( __CLASS__, 'reconcile' ) );
	}

	/**
	 * The switch was flipped: act at once, then measure.
	 *
	 * @param mixed $old_value Previous settings.
	 * @param mixed $new_value New settings.
	 */
	public static function on_settings_update( $old_value, $new_value ) {
		if ( Options::flag( Options::merge_settings( $old_value ), self::SETTING ) !== Options::flag( Options::merge_settings( $new_value ), self::SETTING ) ) {
			self::hook();
			SelfTest::schedule_soon();
		}
	}

	/**
	 * Reconfigures and re-tests when the plugin that changed is a cache plugin. An activated plugin is only fully loaded
	 * on the next request, so the work waits for the scheduled run.
	 *
	 * @param string $plugin Plugin basename.
	 */
	public static function on_plugin_change( $plugin ) {
		FailSafe::run(
			function () use ( $plugin ) {
				foreach ( self::adapters() as $adapter ) {
					if ( $adapter->basename() === $plugin ) {
						SelfTest::schedule_soon();
					}
				}
			}
		);
	}

	/**
	 * Plugins were updated.
	 *
	 * @param mixed $upgrader Upgrader instance.
	 * @param mixed $extra    Hook data.
	 */
	public static function on_upgrade( $upgrader, $extra ) {
		if ( ! is_array( $extra ) || ! isset( $extra['type'] ) || 'plugin' !== $extra['type'] ) {
			return;
		}
		$plugins = isset( $extra['plugins'] ) ? (array) $extra['plugins'] : array();
		if ( isset( $extra['plugin'] ) ) {
			$plugins[] = $extra['plugin'];
		}
		array_map( array( __CLASS__, 'on_plugin_change' ), $plugins );
	}

	/**
	 * The user saved a cache plugin's settings.
	 */
	public static function on_cache_settings() {
		if ( ! self::$writing ) {
			FailSafe::run( array( SelfTest::class, 'schedule_soon' ) );
		}
	}

	/**
	 * Configures one cache plugin. The record is written before the plugin's list, so a write that stops half way can
	 * still be undone.
	 *
	 * @param Adapter  $adapter Cache plugin.
	 * @param string[] $wanted  Tokens to exclude.
	 * @throws \Throwable When the plugin cannot exclude bots as it is set up, or its list could not be written.
	 */
	private static function apply( Adapter $adapter, array $wanted ) {
		$id     = $adapter->id();
		$record = self::record( $id );
		$record = null === $record ? self::EMPTY_RECORD : $record;

		$problem = $adapter->problem();
		if ( null !== $problem ) {
			throw new AdapterError( $problem ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- recorded by guarded(), never printed.
		}
		$wanted   = array_values( array_filter( $wanted, array( $adapter, 'accepts' ) ) );
		$current  = $adapter->current();
		$recorded = $record['added'];
		$declined = $record['declined'];
		if ( null !== $record['error'] ) {
			$recorded = array_values( array_intersect( $recorded, $current ) ); // Never written, not removed by the user.
		} elseif ( array() !== $recorded && array() === array_intersect( $recorded, $current ) ) {
			// Reinstalled or reset to its defaults, not single entries removed by the user.
			$recorded = array();
			$declined = array();
		}
		$plan = Plan::apply( $current, $wanted, $recorded, $declined );
		$done = array_merge(
			self::EMPTY_RECORD,
			array(
				'added'    => $plan['added'],
				'declined' => $plan['declined'],
				'applied'  => $record['applied'],
			)
		);
		if ( $plan['write'] !== $current || null !== $record['error'] ) {
			$partial = array_merge(
				$done,
				array(
					'added' => array_values( array_unique( array_merge( $record['added'], $plan['added'] ) ) ),
					'error' => 'interrupted',
				)
			);
			self::save( $id, $partial );
			try {
				self::write( $adapter, $plan['write'] );
			} catch ( \Throwable $e ) {
				// Keep only what got in: an entry the user adds by hand from now on is theirs.
				$partial['added'] = array_values( array_intersect( $partial['added'], $adapter->current() ) );
				self::save( $id, $partial );
				throw $e;
			}
			$done['applied'] = time();
		} elseif ( null === $done['applied'] ) {
			$done['applied'] = time();
		}
		self::save( $id, $done );
	}

	/**
	 * Writes a cache plugin's list. Under WP-CLI its server rules cannot be rewritten, so the next admin page does it.
	 *
	 * @param Adapter  $adapter Cache plugin.
	 * @param string[] $tokens  New list.
	 */
	private static function write( Adapter $adapter, array $tokens ) {
		$adapter->write( $tokens );
		if ( self::on_cli() && in_array( $adapter->id(), self::SERVER_RULES, true ) ) {
			self::mark_rules( $adapter->id(), true );
		}
	}

	/**
	 * On an admin page: rewrites the server rules a WP-CLI change could not. An inactive plugin waits.
	 */
	public static function finish_rules() {
		$pending = self::stored()['pending_rules'];
		if ( array() === $pending || self::on_cli() ) {
			return;
		}
		foreach ( self::adapters() as $adapter ) {
			if ( ! in_array( $adapter->id(), $pending, true ) || ! $adapter->active() ) {
				continue;
			}
			$record = self::record( $adapter->id() );
			self::guarded(
				$adapter,
				null !== $record && $record['pending_revert'],
				function () use ( $adapter ) {
					$adapter->write( $adapter->current() );
				}
			);
			self::mark_rules( $adapter->id(), false );
		}
	}

	/**
	 * Whether this runs under WP-CLI.
	 *
	 * @return bool
	 */
	private static function on_cli() {
		return null === self::$cli ? defined( 'WP_CLI' ) && WP_CLI : self::$cli;
	}

	/**
	 * Adds an adapter to, or removes it from, the list waiting for an admin page.
	 *
	 * @param string $id Adapter id.
	 * @param bool   $on Whether it waits.
	 */
	private static function mark_rules( $id, $on ) {
		$stored                  = self::stored();
		$rest                    = array_values( array_diff( $stored['pending_rules'], array( $id ) ) );
		$stored['pending_rules'] = $on ? array_merge( $rest, array( $id ) ) : $rest;
		update_option( Options::CACHE_INTEGRATION, $stored, false );
	}

	/**
	 * Runs one adapter's step and records a failure.
	 *
	 * @param Adapter  $adapter   Cache plugin.
	 * @param bool     $reverting Whether the step is an undo.
	 * @param callable $step      Step.
	 * @return string|null Error.
	 */
	private static function guarded( Adapter $adapter, $reverting, callable $step ) {
		self::$writing = true;
		try {
			$step();
			return null;
		} catch ( \Throwable $e ) {
			$record = self::record( $adapter->id() );
			$error  = substr( $e->getMessage(), 0, 200 );
			self::save(
				$adapter->id(),
				array_merge(
					null === $record ? self::EMPTY_RECORD : $record,
					array(
						'error'          => '' === $error ? get_class( $e ) : $error,
						'pending_revert' => $reverting,
					)
				)
			);
			return $error;
		} finally {
			self::$writing = false;
		}
	}

	/**
	 * The stored option, always with an adapters array.
	 *
	 * @return array
	 */
	private static function stored() {
		$stored = get_option( Options::CACHE_INTEGRATION );
		$stored = is_array( $stored ) ? $stored : array();
		if ( ! isset( $stored['adapters'] ) || ! is_array( $stored['adapters'] ) ) {
			$stored['adapters'] = array();
		}
		$stored['pending_rules'] = isset( $stored['pending_rules'] ) && is_array( $stored['pending_rules'] ) ? array_values( array_filter( $stored['pending_rules'], 'is_string' ) ) : array();
		return $stored;
	}

	/**
	 * One adapter's record, complete, or null when there is none.
	 *
	 * @param string $id Adapter id.
	 * @return array|null
	 */
	public static function record( $id ) {
		$stored = self::stored();
		if ( ! isset( $stored['adapters'][ $id ] ) || ! is_array( $stored['adapters'][ $id ] ) ) {
			return null;
		}
		$record = array_merge( self::EMPTY_RECORD, $stored['adapters'][ $id ] );
		foreach ( array( 'added', 'declined' ) as $list ) {
			$record[ $list ] = is_array( $record[ $list ] ) ? array_values( array_filter( $record[ $list ], 'is_string' ) ) : array();
		}
		$record['applied']        = Options::time( $record['applied'] );
		$record['error']          = null === $record['error'] || is_string( $record['error'] ) ? $record['error'] : 'unknown';
		$record['pending_revert'] = (bool) $record['pending_revert'];
		return $record;
	}

	/**
	 * Stores or, with null, removes one adapter's record.
	 *
	 * @param string     $id     Adapter id.
	 * @param array|null $record Record.
	 */
	private static function save( $id, $record ) {
		$stored = self::stored();
		if ( null === $record ) {
			unset( $stored['adapters'][ $id ] );
		} else {
			$stored['adapters'][ $id ] = $record;
		}
		update_option( Options::CACHE_INTEGRATION, $stored, false );
	}
}
