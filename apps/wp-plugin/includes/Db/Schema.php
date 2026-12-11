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
	 */
	const DEFINITIONS = array(
		'events'         => array(
			'id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT',
			'ts DATETIME NOT NULL',
			'bot_id VARCHAR(64) NOT NULL',
			'operator_id VARCHAR(64) NOT NULL',
			'category VARCHAR(16) NOT NULL',
			'verification TINYINT UNSIGNED NOT NULL',
			'action TINYINT UNSIGNED NOT NULL',
			'path VARCHAR(512) NOT NULL',
			'status SMALLINT UNSIGNED NOT NULL DEFAULT 0',
			'ip_trunc VARBINARY(16) NULL',
			'PRIMARY KEY  (id)',
			'KEY ts (ts)',
			'KEY bot_ts (bot_id,ts)',
		),
		'daily_bot'      => array(
			'day DATE NOT NULL',
			'bot_id VARCHAR(64) NOT NULL',
			'operator_id VARCHAR(64) NOT NULL',
			'category VARCHAR(16) NOT NULL',
			'verified INT UNSIGNED NOT NULL DEFAULT 0',
			'unverifiable INT UNSIGNED NOT NULL DEFAULT 0',
			'spoofed INT UNSIGNED NOT NULL DEFAULT 0',
			'blocked INT UNSIGNED NOT NULL DEFAULT 0',
			'PRIMARY KEY  (day,bot_id)',
		),
		'daily_page'     => array(
			'day DATE NOT NULL',
			'path_hash BINARY(16) NOT NULL',
			'path VARCHAR(512) NOT NULL',
			'category VARCHAR(16) NOT NULL',
			'crawls INT UNSIGNED NOT NULL DEFAULT 0',
			'PRIMARY KEY  (day,path_hash,category)',
		),
		'daily_referral' => array(
			'day DATE NOT NULL',
			'operator_id VARCHAR(64) NOT NULL',
			'path_hash BINARY(16) NOT NULL',
			'path VARCHAR(512) NOT NULL',
			'visits INT UNSIGNED NOT NULL DEFAULT 0',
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
