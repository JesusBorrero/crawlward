<?php
/**
 * Table definitions (SPEC §7), in the format dbDelta() expects.
 *
 * @package Crawlward
 */

namespace Crawlward\Db;

defined( 'ABSPATH' ) || exit;

/**
 * Pure: builds CREATE TABLE statements from a table prefix and charset clause.
 */
class Schema {

	const TABLES = array( 'events', 'daily_bot', 'daily_page', 'daily_referral' );

	/**
	 * Column and key lines per table. Every column is NOT NULL except events.ip_trunc.
	 * Types are written as MySQL/MariaDB report them (lowercase, default integer widths, like WordPress
	 * core) so dbDelta() finds nothing to change when it runs again on existing tables.
	 */
	const DEFINITIONS = array(
		'events'         => array(
			'id bigint(20) unsigned NOT NULL AUTO_INCREMENT',
			'ts datetime NOT NULL',
			'bot_id varchar(64) NOT NULL',
			'operator_id varchar(64) NOT NULL',
			'category varchar(16) NOT NULL',
			'verification tinyint(3) unsigned NOT NULL',
			'action tinyint(3) unsigned NOT NULL',
			'path varchar(512) NOT NULL',
			'status smallint(5) unsigned NOT NULL DEFAULT 0',
			'ip_trunc varbinary(16) NULL',
			'behind_proxy tinyint(1) unsigned NOT NULL DEFAULT 0',
			'PRIMARY KEY  (id)',
			'KEY ts (ts)',
			'KEY bot_ts (bot_id,ts)',
		),
		'daily_bot'      => array(
			'day date NOT NULL',
			'bot_id varchar(64) NOT NULL',
			'operator_id varchar(64) NOT NULL',
			'category varchar(16) NOT NULL',
			'verified int(10) unsigned NOT NULL DEFAULT 0',
			'unverifiable int(10) unsigned NOT NULL DEFAULT 0',
			'spoofed int(10) unsigned NOT NULL DEFAULT 0',
			'blocked int(10) unsigned NOT NULL DEFAULT 0',
			'delivered int(10) unsigned NOT NULL DEFAULT 0',
			'fake_blocked int(10) unsigned NOT NULL DEFAULT 0',
			'PRIMARY KEY  (day,bot_id)',
		),
		'daily_page'     => array(
			'day date NOT NULL',
			'path_hash binary(16) NOT NULL',
			'path varchar(512) NOT NULL',
			'category varchar(16) NOT NULL',
			'crawls int(10) unsigned NOT NULL DEFAULT 0',
			'PRIMARY KEY  (day,path_hash,category)',
		),
		'daily_referral' => array(
			'day date NOT NULL',
			'operator_id varchar(64) NOT NULL',
			'path_hash binary(16) NOT NULL',
			'path varchar(512) NOT NULL',
			'visits int(10) unsigned NOT NULL DEFAULT 0',
			'PRIMARY KEY  (day,operator_id,path_hash)',
		),
	);

	/**
	 * Full table names keyed by short name.
	 *
	 * @param string $prefix WordPress table prefix, e.g. `wp_`.
	 * @return array<string,string>
	 */
	public static function table_names( $prefix ) {
		$names = array();
		foreach ( self::TABLES as $table ) {
			$names[ $table ] = $prefix . 'crawlward_' . $table;
		}
		return $names;
	}

	/**
	 * CREATE TABLE statements keyed by short name.
	 *
	 * @param string $prefix          WordPress table prefix.
	 * @param string $charset_collate Clause from $wpdb->get_charset_collate(), may be empty.
	 * @return array<string,string>
	 */
	public static function create_statements( $prefix, $charset_collate ) {
		$statements = array();
		foreach ( self::table_names( $prefix ) as $table => $name ) {
			$statements[ $table ] = "CREATE TABLE {$name} (\n  "
				. implode( ",\n  ", self::DEFINITIONS[ $table ] )
				. "\n) " . $charset_collate . ';';
		}
		return $statements;
	}
}
