<?php
/**
 * @package Crawlward
 */

namespace Crawlward\Tests\Unit;

use Crawlward\Db\Schema;
use PHPUnit\Framework\TestCase;

class SchemaTest extends TestCase {

	private static function lines( $sql ) {
		$body = substr( $sql, strpos( $sql, '(' ) + 1, strrpos( $sql, ')' ) - strpos( $sql, '(' ) - 1 );
		$out  = array();
		foreach ( explode( "\n", $body ) as $line ) {
			$line = rtrim( trim( $line ), ',' );
			if ( '' !== $line ) {
				$out[] = $line;
			}
		}
		return $out;
	}

	public function test_has_four_tables() {
		$this->assertSame( array( 'events', 'daily_bot', 'daily_page', 'daily_referral' ), Schema::TABLES );
		$this->assertSame( Schema::TABLES, array_keys( Schema::create_statements( 'wp_', '' ) ) );
	}

	public function test_table_names() {
		$this->assertSame(
			array(
				'events'         => 'wp_crawlward_events',
				'daily_bot'      => 'wp_crawlward_daily_bot',
				'daily_page'     => 'wp_crawlward_daily_page',
				'daily_referral' => 'wp_crawlward_daily_referral',
			),
			Schema::table_names( 'wp_' )
		);
	}

	public function test_tables_use_given_prefix() {
		foreach ( Schema::create_statements( 'wpx_', '' ) as $table => $sql ) {
			$this->assertStringStartsWith( "CREATE TABLE wpx_crawlward_{$table} (", $sql );
		}
	}

	public function test_charset_appended() {
		foreach ( Schema::create_statements( 'wp_', 'DEFAULT CHARSET=utf8mb4' ) as $sql ) {
			$this->assertStringEndsWith( ') DEFAULT CHARSET=utf8mb4;', $sql );
		}
	}

	/**
	 * @dataProvider tables
	 */
	public function test_columns_and_keys( $table, array $expected ) {
		$statements = Schema::create_statements( 'wp_', '' );
		$this->assertSame( $expected, self::lines( $statements[ $table ] ) );
	}

	/**
	 * @dataProvider tables
	 */
	public function test_every_column_not_null_except_ip_trunc( $table, array $expected ) {
		foreach ( $expected as $line ) {
			if ( 0 === strpos( $line, 'PRIMARY KEY' ) || 0 === strpos( $line, 'KEY ' ) ) {
				continue;
			}
			$nullable     = 0 === strpos( $line, 'ip_trunc ' );
			$has_not_null = false !== strpos( $line, 'NOT NULL' );
			$this->assertSame( ! $nullable, $has_not_null, $line );
		}
	}

	public function tables() {
		return array(
			'events'         => array(
				'events',
				array(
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
			),
			'daily_bot'      => array(
				'daily_bot',
				array(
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
			),
			'daily_page'     => array(
				'daily_page',
				array(
					'day DATE NOT NULL',
					'path_hash BINARY(16) NOT NULL',
					'path VARCHAR(512) NOT NULL',
					'category VARCHAR(16) NOT NULL',
					'crawls INT UNSIGNED NOT NULL DEFAULT 0',
					'PRIMARY KEY  (day,path_hash,category)',
				),
			),
			'daily_referral' => array(
				'daily_referral',
				array(
					'day DATE NOT NULL',
					'operator_id VARCHAR(64) NOT NULL',
					'path_hash BINARY(16) NOT NULL',
					'path VARCHAR(512) NOT NULL',
					'visits INT UNSIGNED NOT NULL DEFAULT 0',
					'PRIMARY KEY  (day,operator_id,path_hash)',
				),
			),
		);
	}
}
