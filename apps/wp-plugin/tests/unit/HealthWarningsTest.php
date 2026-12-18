<?php
/**
 * @package Crawlward
 */

namespace Crawlward\Tests\Unit;

use Crawlward\Health\Warnings;
use PHPUnit\Framework\TestCase;

class HealthWarningsTest extends TestCase {

	const NOW  = 1800000000;
	const DAY  = 86400;
	const WEEK = 604800;

	/** A site where everything works. */
	private static function healthy() {
		return array(
			'cache'      => array(
				'enabled'               => true,
				'adapters'              => array( self::adapter() ),
				'hosts'                 => array(),
				'multisite_unsupported' => false,
				'selftest'              => array( 'result' => 'ok' ),
			),
			'referrals'  => array(
				'status' => 'working',
				'result' => 'ok',
			),
			'llms'       => array(
				'enabled'   => true,
				'mode'      => 'virtual',
				'conflicts' => array(),
				'check'     => array( 'result' => 'ours' ),
			),
			'robots'     => array( 'mode' => 'virtual' ),
			'ip'         => array(
				'visits'           => array(
					'total'        => 100,
					'behind_proxy' => 0,
				),
				'suggested_header' => null,
			),
			'spoof_gate' => array( 'companies' => array() ),
			'registry'   => array(
				'sync'             => true,
				'last_sync'        => self::NOW - 60,
				'last_error'       => null,
				'install_error'    => null,
				'signed_build'     => true,
				'signature_failed' => false,
			),
			'system'     => array(
				'db_expected'  => 3,
				'db_installed' => 3,
			),
			'facts'      => array(
				'policy_invalid'   => false,
				'registry_missing' => false,
				'enforcing'        => true,
				'verified_total'   => 50,
				'fake_total'       => 50,
				'read_failed'      => false,
				'rollup_due'       => self::NOW + 60,
			),
		);
	}

	private static function adapter( array $changes = array() ) {
		return array_merge(
			array(
				'id'             => 'one',
				'name'           => 'One',
				'active'         => true,
				'supported'      => true,
				'error'          => null,
				'pending_revert' => false,
				'pending_rules'  => false,
			),
			$changes
		);
	}

	public function test_server_rules_waiting_are_named() {
		$found = Warnings::from(
			array_replace_recursive(
				self::healthy(),
				array(
					'cache' => array(
						'adapters' => array(
							self::adapter(
								array(
									'pending_rules' => true,
									'name'          => 'WP Rocket',
								)
							),
						),
					),
				)
			),
			self::NOW
		);
		$this->assertEquals(
			(object) array(
				'plugins' => array(),
				'pending' => array(
					array(
						'id'   => 'one',
						'name' => 'WP Rocket',
					),
				),
			),
			$found[0]['data']
		);
	}

	private static function codes( array $changes ) {
		return array_column( Warnings::from( array_replace_recursive( self::healthy(), $changes ), self::NOW ), 'code' );
	}

	public function test_healthy_site_has_none() {
		$this->assertSame( array(), self::codes( array() ) );
	}

	/** @dataProvider situations */
	public function test_code( array $changes, array $codes ) {
		$this->assertSame( $codes, self::codes( $changes ) );
	}

	public static function situations() {
		$adapter  = function ( array $changes, $enabled = true ) {
			return array(
				'cache' => array(
					'enabled'  => $enabled,
					'adapters' => array( self::adapter( $changes ) ),
				),
			);
		};
		$visits   = function ( $total, $behind ) {
			return array(
				'ip' => array(
					'visits' => array(
						'total'        => $total,
						'behind_proxy' => $behind,
					),
				),
			);
		};
		$fakes    = function ( $verified, $fake ) {
			return array(
				'facts' => array(
					'verified_total' => $verified,
					'fake_total'     => $fake,
				),
			);
		};
		$facts    = function ( $name, $value ) {
			return array( 'facts' => array( $name => $value ) );
		};
		$robots   = function ( $mode, $enforcing ) {
			return array(
				'robots' => array( 'mode' => $mode ),
				'facts'  => array( 'enforcing' => $enforcing ),
			);
		};
		$registry = function ( array $changes ) {
			return array( 'registry' => $changes );
		};
		return array(
			'cached pages'                   => array( array( 'cache' => array( 'selftest' => array( 'result' => 'cached' ) ) ), array( 'cache_cached' ) ),
			'self-test failed'               => array( array( 'cache' => array( 'selftest' => array( 'result' => 'error' ) ) ), array( 'cache_error' ) ),
			'self-test not run yet'          => array( array( 'cache' => array( 'selftest' => array( 'result' => 'unknown' ) ) ), array() ),
			'cache plugin error'             => array( $adapter( array( 'error' => 'x' ) ), array( 'cache_plugin' ) ),
			'server rules waiting'           => array( $adapter( array( 'pending_rules' => true ) ), array( 'cache_plugin' ) ),
			'inactive cache plugin error'    => array(
				$adapter(
					array(
						'error'  => 'x',
						'active' => false,
					)
				),
				array(),
			),
			'switch off, cannot configure'   => array( $adapter( array( 'error' => 'x' ), false ), array() ),
			'switch off, undo failed'        => array(
				$adapter(
					array(
						'error'          => 'x',
						'pending_revert' => true,
					),
					false
				),
				array( 'cache_plugin' ),
			),
			'counting broken'                => array( array( 'referrals' => array( 'status' => 'broken' ) ), array( 'counting_broken' ) ),
			'counting unconfirmed'           => array( array( 'referrals' => array( 'status' => 'unconfirmed' ) ), array( 'counting_unconfirmed' ) ),
			'counting off'                   => array( array( 'referrals' => array( 'status' => 'off' ) ), array() ),
			'9 visits, all behind a proxy'   => array( $visits( 9, 9 ), array() ),
			'10 visits, half'                => array( $visits( 10, 5 ), array( 'proxy' ) ),
			'10 visits, less than half'      => array( $visits( 10, 4 ), array() ),
			'9 fakes'                        => array( $fakes( 0, 9 ), array() ),
			'10 fakes'                       => array( $fakes( 0, 10 ), array( 'only_fakes' ) ),
			'fakes and one verified'         => array( $fakes( 1, 10 ), array() ),
			'damaged policy'                 => array( $facts( 'policy_invalid', true ), array( 'policy_invalid' ) ),
			'robots.txt file'                => array( $robots( 'physical', true ), array( 'robots_file' ) ),
			'robots.txt file, watching'      => array( $robots( 'physical', false ), array() ),
			'not at the root'                => array( $robots( 'not_root', true ), array( 'robots_not_root' ) ),
			'not at the root, watching'      => array( $robots( 'not_root', false ), array() ),
			'llms.txt file'                  => array( array( 'llms' => array( 'mode' => 'physical' ) ), array( 'llms' ) ),
			'llms.txt off'                   => array(
				array(
					'llms' => array(
						'mode'    => 'physical',
						'enabled' => false,
					),
				),
				array(),
			),
			'other llms.txt plugin'          => array( array( 'llms' => array( 'conflicts' => array( 'yoast' ) ) ), array( 'llms' ) ),
			'llms.txt from someone else'     => array( array( 'llms' => array( 'check' => array( 'result' => 'other' ) ) ), array( 'llms' ) ),
			'llms.txt missing'               => array( array( 'llms' => array( 'check' => array( 'result' => 'missing' ) ) ), array( 'llms' ) ),
			'llms.txt could not be asked'    => array( array( 'llms' => array( 'check' => array( 'result' => 'error' ) ) ), array() ),
			'install failed'                 => array( $registry( array( 'install_error' => 'x' ) ), array( 'registry_install' ) ),
			'synced 7 days ago'              => array( $registry( array( 'last_sync' => self::NOW - self::WEEK ) ), array() ),
			'synced more than 7 days ago'    => array( $registry( array( 'last_sync' => self::NOW - self::WEEK - 1 ) ), array( 'registry_stale' ) ),
			'one failure after a good sync'  => array( $registry( array( 'last_error' => 'x' ) ), array() ),
			'signature failed'               => array( $registry( array( 'signature_failed' => true ) ), array( 'registry_signature' ) ),
			'signature failed, also stale'   => array(
				$registry(
					array(
						'signature_failed' => true,
						'last_sync'        => self::NOW - self::WEEK - 1,
						'last_error'       => 'Bad signature',
					)
				),
				array( 'registry_signature' ),
			),
			'signature failed, sync off'     => array(
				$registry(
					array(
						'signature_failed' => true,
						'sync'             => false,
					)
				),
				array(),
			),
			'build without keys, stale'      => array(
				$registry(
					array(
						'signed_build' => false,
						'last_sync'    => null,
						'last_error'   => 'x',
					)
				),
				array(),
			),
			'never synced, no error'         => array( $registry( array( 'last_sync' => null ) ), array() ),
			'never synced, failed'           => array(
				$registry(
					array(
						'last_sync'  => null,
						'last_error' => 'x',
					)
				),
				array( 'registry_stale' ),
			),
			'sync off'                       => array(
				$registry(
					array(
						'sync'       => false,
						'last_sync'  => null,
						'last_error' => 'x',
					)
				),
				array(),
			),
			'older tables'                   => array( array( 'system' => array( 'db_installed' => 2 ) ), array( 'database' ) ),
			'failed read'                    => array( $facts( 'read_failed', true ), array( 'database' ) ),
			'hourly job 24 hours late'       => array( $facts( 'rollup_due', self::NOW - self::DAY ), array() ),
			'hourly job more than that late' => array( $facts( 'rollup_due', self::NOW - self::DAY - 1 ), array( 'cron' ) ),
			'hourly job missing'             => array( $facts( 'rollup_due', null ), array( 'cron' ) ),
		);
	}

	public function test_no_check_yet() {
		$status                  = self::healthy();
		$status['llms']['check'] = null;
		$this->assertSame( array(), Warnings::from( $status, self::NOW ) );
	}

	public function test_parts_that_could_not_be_read() {
		$status                            = self::healthy();
		$status['referrals']               = null;
		$status['ip']['visits']            = null;
		$status['facts']['verified_total'] = null;
		$status['facts']['fake_total']     = null;
		$status['facts']['read_failed']    = true;
		$this->assertSame( array( 'database' ), array_column( Warnings::from( $status, self::NOW ), 'code' ) );
	}

	/** The data of the only warning. */
	private static function data( array $changes ) {
		$warnings = Warnings::from( array_replace_recursive( self::healthy(), $changes ), self::NOW );
		self::assertCount( 1, $warnings );
		return (array) $warnings[0]['data'];
	}

	public function test_causes() {
		$broken = array(
			'status' => 'broken',
			'result' => 'no_script',
		);
		$this->assertSame( array( 'result' => 'no_script' ), self::data( array( 'referrals' => $broken ) ) );

		$cache = array(
			'selftest' => array( 'result' => 'cached' ),
			'hosts'    => array( 'kinsta' ),
			'adapters' => array(
				self::adapter(),
				self::adapter(
					array(
						'id'     => 'two',
						'active' => false,
					)
				),
				self::adapter(
					array(
						'id'        => 'three',
						'supported' => false,
					)
				),
			),
		);
		$one   = array(
			array(
				'id'   => 'one',
				'name' => 'One',
			),
		);
		$this->assertSame(
			array(
				'plugins' => $one,
				'hosts'   => array( 'kinsta' ),
			),
			self::data( array( 'cache' => $cache ) )
		);
		$this->assertSame( array(), self::data( array( 'cache' => array( 'multisite_unsupported' => true ) + $cache ) )['plugins'] );
	}

	public function test_data_and_order() {
		$status = array_replace_recursive(
			self::healthy(),
			array(
				'cache'    => array( 'adapters' => array( self::adapter( array( 'error' => 'Disk full' ) ) ) ),
				'llms'     => array( 'mode' => 'physical' ),
				'ip'       => array(
					'visits'           => array(
						'total'        => 20,
						'behind_proxy' => 20,
					),
					'suggested_header' => 'X-Real-IP',
				),
				'registry' => array( 'install_error' => 'bad file' ),
				'facts'    => array(
					'verified_total' => 0,
					'fake_total'     => 12,
					'rollup_due'     => null,
				),
			)
		);
		$this->assertEquals(
			array(
				array(
					'code' => 'cache_plugin',
					'data' => (object) array(
						'plugins' => array(
							array(
								'id'    => 'one',
								'name'  => 'One',
								'error' => 'Disk full',
							),
						),
						'pending' => array(),
					),
				),
				array(
					'code' => 'proxy',
					'data' => (object) array(
						'total'            => 20,
						'behind_proxy'     => 20,
						'suggested_header' => 'X-Real-IP',
					),
				),
				array(
					'code' => 'only_fakes',
					'data' => (object) array( 'fake' => 12 ),
				),
				array(
					'code' => 'llms',
					'data' => (object) array(
						'mode'      => 'physical',
						'conflicts' => array(),
						'check'     => array( 'result' => 'ours' ),
					),
				),
				array(
					'code' => 'registry_install',
					'data' => (object) array( 'error' => 'bad file' ),
				),
				array(
					'code' => 'cron',
					'data' => (object) array(),
				),
			),
			Warnings::from( $status, self::NOW )
		);
	}
}
