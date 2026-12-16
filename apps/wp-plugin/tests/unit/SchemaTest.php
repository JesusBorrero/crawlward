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
			),
			'daily_bot'      => array(
				'daily_bot',
				array(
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
			),
			'daily_page'     => array(
				'daily_page',
				array(
					'day date NOT NULL',
					'path_hash binary(16) NOT NULL',
					'path varchar(512) NOT NULL',
					'category varchar(16) NOT NULL',
					'crawls int(10) unsigned NOT NULL DEFAULT 0',
					'PRIMARY KEY  (day,path_hash,category)',
				),
			),
			'daily_referral' => array(
				'daily_referral',
				array(
					'day date NOT NULL',
					'operator_id varchar(64) NOT NULL',
					'path_hash binary(16) NOT NULL',
					'path varchar(512) NOT NULL',
					'visits int(10) unsigned NOT NULL DEFAULT 0',
					'PRIMARY KEY  (day,operator_id,path_hash)',
				),
			),
		);
	}
}
