<?php
/**
 * Real plugin tables for integration tests. DDL and the rollup's own transactions commit the suite's
 * transaction, so tests using this trait create and drop the tables themselves.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

use Crawlward\Db\Migrator;
use Crawlward\Db\Schema;
use Crawlward\Lifecycle\Uninstaller;

trait Tables {

	protected function tables_set_up() {
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		Uninstaller::run();
		Migrator::maybe_upgrade();
	}

	protected function tables_tear_down() {
		Uninstaller::run();
	}

	protected function table( $short ) {
		global $wpdb;
		return Schema::table_names( $wpdb->prefix )[ $short ];
	}

	protected function insert_event( array $overrides = array() ) {
		global $wpdb;
		$row = array_merge(
			array(
				'ts'           => gmdate( 'Y-m-d H:i:s' ),
				'bot_id'       => 'gptbot',
				'operator_id'  => 'openai',
				'category'     => 'training',
				'verification' => 1,
				'action'       => 0,
				'path'         => '/a',
				'status'       => 200,
				'behind_proxy' => 0,
			),
			$overrides
		);
		$wpdb->insert( $this->table( 'events' ), $row );
	}

	protected function events() {
		global $wpdb;
		return $wpdb->get_results( 'SELECT * FROM ' . $this->table( 'events' ) . ' ORDER BY id', ARRAY_A );
	}

	/** Makes every query on one of our tables fail, silently, until the returned function is called. */
	protected function break_table( $short ) {
		global $wpdb;
		$table  = $this->table( $short );
		$filter = function ( $query ) use ( $table ) {
			return preg_replace( '/\b' . $table . '\b/', $table . '_missing', $query );
		};
		$show   = $wpdb->suppress_errors();
		add_filter( 'query', $filter );
		return function () use ( $filter, $show, $wpdb ) {
			remove_filter( 'query', $filter );
			$wpdb->suppress_errors( $show );
		};
	}

	/** A second MySQL connection, for holding locks the code under test must see. */
	protected static function second_connection() {
		$host = DB_HOST;
		$port = 3306;
		if ( preg_match( '/^(.+):(\d+)$/', $host, $m ) ) {
			$host = $m[1];
			$port = (int) $m[2];
		}
		return new \mysqli( $host, DB_USER, DB_PASSWORD, DB_NAME, $port );
	}
}
