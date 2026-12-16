<?php
/**
 * Saving rules: confirmation, order of writes, failures.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

use Crawlward\Options;
use Crawlward\Policy\Evaluator;
use Crawlward\Policy\Policy;
use Crawlward\Policy\Writer;
use Crawlward\Registry\Store;
use WP_UnitTestCase;

class PolicyWriterSaveTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		foreach ( Options::defaults() as $name => $option ) {
			update_option( $name, $option['value'] );
		}
		Store::install( Store::bundled( CRAWLWARD_DIR . 'data/registry.snapshot.json' ) );
	}

	private static function raw() {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name IN (%s, %s) ORDER BY option_name", Options::POLICY, Options::SETTINGS ), ARRAY_A );
	}

	private static function without_googlebot() {
		$policy                           = Policy::preset( 'balanced' );
		$policy['overrides']['googlebot'] = 'block';
		return $policy;
	}

	/** Names of our options in the order they are written. */
	private function record_writes( array &$order ) {
		foreach ( array( Options::POLICY, Options::SETTINGS ) as $name ) {
			add_action(
				'update_option_' . $name,
				function () use ( &$order, $name ) {
					$order[] = $name;
				}
			);
		}
	}

	public function test_saves_and_remembers_the_choice() {
		$this->assertFalse( Options::flag( Options::settings(), 'rules_confirmed' ) );
		$this->assertTrue( Writer::save( Policy::preset( 'strict' ), true, array() ) );
		$this->assertSame( Policy::preset( 'strict' ), get_option( Options::POLICY ) );
		$this->assertTrue( Options::enforcing( Options::settings() ) );
		$this->assertTrue( Options::flag( Options::settings(), 'rules_confirmed' ) );
	}

	public function test_saving_the_same_again_is_fine() {
		$this->assertTrue( Writer::save( Policy::preset( 'strict' ), true, array() ) );
		$this->assertTrue( Writer::save( Policy::preset( 'strict' ), true, array() ) );
	}

	public function test_search_block_needs_confirmation() {
		$before = self::raw();
		$error  = Writer::save( self::without_googlebot(), true, array() );
		$this->assertWPError( $error );
		$this->assertSame( 'crawlward_confirm_seo_block', $error->get_error_code() );
		$this->assertSame( 409, $error->get_error_data()['status'] );
		$this->assertSame(
			array(
				array(
					'id'   => 'googlebot',
					'name' => 'Googlebot',
				),
			),
			$error->get_error_data()['bots']
		);
		$this->assertSame( $before, self::raw() );

		$this->assertTrue( Writer::save( self::without_googlebot(), true, array( 'googlebot' ) ) );
		$this->assertTrue( Evaluator::by_rule( get_option( Options::POLICY ), 'googlebot', 'seo_search' )['block'] );
		$this->assertTrue( Writer::save( self::without_googlebot(), true, array() ), 'Already blocked: not asked again.' );
	}

	public function test_turning_on_writes_policy_first() {
		$order = array();
		$this->record_writes( $order );
		Writer::save( Policy::preset( 'strict' ), true, array() );
		$this->assertSame( array( Options::POLICY, Options::SETTINGS ), $order );
	}

	public function test_turning_off_writes_switch_first() {
		Writer::save( Policy::preset( 'strict' ), true, array() );
		$order = array();
		$this->record_writes( $order );
		Writer::save( Policy::preset( 'open' ), false, array() );
		$this->assertSame( array( Options::SETTINGS, Options::POLICY ), $order );
		$this->assertFalse( Options::enforcing( Options::settings() ) );
	}

	public function test_policy_not_saved_leaves_switch_alone() {
		add_filter(
			'pre_update_option_' . Options::POLICY,
			function ( $value, $old ) {
				return $old;
			},
			10,
			2
		);
		$before = self::raw();
		$error  = Writer::save( Policy::preset( 'strict' ), true, array() );
		$this->assertSame( 'crawlward_not_saved', $error->get_error_code() );
		$this->assertSame( 500, $error->get_error_data()['status'] );
		$this->assertSame( $before, self::raw() );
	}

	public function test_switch_not_saved_is_reported() {
		add_filter(
			'pre_update_option_' . Options::SETTINGS,
			function ( $value, $old ) {
				return $old;
			},
			10,
			2
		);
		$this->assertSame( 'crawlward_not_saved', Writer::save( Policy::preset( 'strict' ), true, array() )->get_error_code() );
	}

	public function test_works_when_settings_are_missing() {
		delete_option( Options::SETTINGS );
		$this->assertTrue( Writer::save( Policy::preset( 'strict' ), true, array() ) );
		$this->assertTrue( Options::enforcing( Options::settings() ) );
		$this->assertTrue( Options::flag( Options::settings(), 'registry_sync' ) );
	}

	public function test_enforcement_dormant() {
		$state = function ( $on, $dormant, $allows_all = false ) {
			return array(
				'on'            => $on,
				'dormant_rules' => $dormant,
				'allows_all'    => $allows_all,
			);
		};
		$this->assertSame( $state( false, false ), Writer::enforcement(), 'never chose rules' );
		Writer::save( Policy::preset( 'balanced' ), true, array() );
		$this->assertSame( $state( true, false ), Writer::enforcement() );
		Writer::save( Policy::preset( 'balanced' ), false, array() );
		$this->assertSame( $state( false, true ), Writer::enforcement(), 'paused' );
		Writer::save( Policy::preset( 'open' ), false, array() );
		$this->assertSame( $state( false, false ), Writer::enforcement() );
		Writer::save( Policy::preset( 'open' ), true, array() );
		$this->assertSame( $state( true, false, true ), Writer::enforcement(), 'on, but nothing is blocked' );
		$fakes                  = Policy::preset( 'open' );
		$fakes['block_spoofed'] = true;
		Writer::save( $fakes, false, array() );
		$this->assertSame( $state( false, true ), Writer::enforcement(), 'only fakes' );
		Writer::save( $fakes, true, array() );
		$this->assertSame( $state( true, false ), Writer::enforcement(), 'only fakes, on' );
	}
}
