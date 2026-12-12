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
}
