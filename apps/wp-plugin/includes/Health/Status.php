<?php
/**
 * Everything that tells whether Crawlward works on this site.
 *
 * @package Crawlward
 */

namespace Crawlward\Health;

use Crawlward\Data\Repository;
use Crawlward\Data\Rollup;
use Crawlward\Db\Migrator;
use Crawlward\Llms\Status as LlmsStatus;
use Crawlward\Net\ClientIp;
use Crawlward\Options;
use Crawlward\Policy\Evaluator;
use Crawlward\Policy\Policy;
use Crawlward\Referrals\Check;
use Crawlward\Registry\Index;
use Crawlward\Registry\Keys;
use Crawlward\Registry\Store;
use Crawlward\Rest\Catalog;
use Crawlward\Rest\Input;
use Crawlward\Rest\Rules;
use Crawlward\Rest\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Has to answer when the database tables are broken: each part that needs them is null then.
 */
class Status {

	/** Days of visits looked at. */
	const DAYS = 7;

	/**
	 * All facts.
	 *
	 * @param int   $now    Unix time.
	 * @param array $server $_SERVER-shaped array of the administrator's own request.
	 * @return array The `health` response without `warnings`, plus `facts` for Warnings.
	 */
	public static function get( $now, array $server ) {
		$stored   = get_option( Options::POLICY );
		$policy   = Policy::effective( $stored );
		$index    = Index::read();
		$catalog  = new Catalog( $index, $policy );
		$settings = Settings::values();
		$robots   = Rules::robots( $catalog );

		$enforcing = Options::enforcing( Options::settings() );

		$referrals = self::read(
			function () use ( $now ) {
				$result = Check::result();
				return array(
					'status' => Check::status( $now ),
					'result' => $result['result'],
					'time'   => $result['time'],
					'broken' => $result['broken'],
				);
			}
		);
		$visits    = self::read(
			function () use ( $now ) {
				return Repository::proxy_share( self::DAYS, $now );
			}
		);
		$verified  = self::read(
			function () use ( $now ) {
				return Repository::verification_by_operator( self::DAYS, $now );
			}
		);
		$due       = wp_next_scheduled( 'crawlward_rollup' );

		return array(
			'cache'      => Settings::cache(),
			'referrals'  => $referrals,
			'llms'       => LlmsStatus::get(),
			'robots'     => array(
				'mode'      => $robots['mode'],
				'conflicts' => $robots['conflicts'],
			),
			'ip'         => array( 'trusted_header' => $settings['trusted_header'] ) + array( 'visits' => $visits )
				+ self::headers( $server, $index['cloudflare'] ),
			'spoof_gate' => array(
				'on'        => $enforcing && $policy['block_spoofed'], // In force now, not just chosen.
				'companies' => null === $verified ? null : self::companies( $catalog, $verified, $now ),
			),
			'registry'   => self::registry( $settings['registry_sync'] ),
			'system'     => array(
				'db_expected'  => CRAWLWARD_DB_VERSION,
				'db_installed' => (int) get_option( Options::DB_VERSION, 0 ),
				'updated_at'   => Rollup::updated_at(),
			),
			'facts'      => array(
				'policy_invalid'   => ! Policy::is_valid( $stored ),
				'registry_missing' => array() === $index['bots'],
				'enforcing'        => $enforcing,
				'verified_total'   => null === $verified ? null : array_sum( array_column( $verified, 'verified' ) ),
				'fake_total'       => null === $verified ? null : array_sum( array_column( $verified, 'spoofed' ) ),
				'read_failed'      => null === $referrals || null === $visits || null === $verified || array() !== Migrator::missing_tables(),
				'rollup_due'       => false === $due ? null : $due,
			),
		);
	}

	/**
	 * Runs reads of our tables; null when one failed. A failure stays remembered for the caller.
	 *
	 * @param callable $reads Reads.
	 * @return mixed
	 */
	private static function read( callable $reads ) {
		$before = Repository::failed();
		Repository::forget_failures();
		$result = $reads();
		$failed = Repository::failed();
		if ( $before ) {
			Repository::remember_failure();
		}
		return $failed ? null : $result;
	}

	/**
	 * Which supported address headers this request carries, and the first that would give a usable public address. Names
	 * only: an address never leaves the server.
	 *
	 * @param array    $server     $_SERVER-shaped array.
	 * @param string[] $cloudflare Cloudflare edge ranges.
	 * @return array{headers_present: string[], suggested_header: ?string}
	 */
	private static function headers( array $server, array $cloudflare ) {
		$present   = array();
		$suggested = null;
		$hidden    = ClientIp::resolve( $server, $cloudflare, null )['behind_proxy'];
		foreach ( Input::TRUSTED_HEADERS as $name ) {
			$key = ClientIp::HEADERS[ strtolower( $name ) ];
			if ( empty( $server[ $key ] ) ) {
				continue;
			}
			$present[] = $name;
			$with      = ClientIp::resolve( $server, $cloudflare, $name );
			if ( null === $suggested && $hidden && null !== $with['ip'] && ! $with['behind_proxy'] ) {
				$suggested = $name;
			}
		}
		return array(
			'headers_present'  => $present,
			'suggested_header' => $suggested,
		);
	}

	/**
	 * Companies whose bots can be verified, with the state of the protection against fakes.
	 *
	 * @param Catalog $catalog  Catalog.
	 * @param array   $verified Repository::verification_by_operator().
	 * @param int     $now      Unix time.
	 * @return array[]
	 */
	private static function companies( Catalog $catalog, array $verified, $now ) {
		$gate = get_option( Options::SPOOF_GATE );
		$out  = array();
		foreach ( $catalog->bots() as $bot ) {
			$id = $bot['operator_id'];
			if ( ! $bot['verifiable'] || isset( $out[ $id ] ) ) {
				continue;
			}
			$out[ $id ] = array(
				'operator_id'   => $id,
				'name'          => $bot['operator_name'],
				'state'         => Evaluator::gate_open( $gate, $id, $now ) ? 'active' : 'waiting',
				'last_verified' => isset( $verified[ $id ] ) ? $verified[ $id ]['last_verified'] : null,
				'fake'          => isset( $verified[ $id ] ) ? $verified[ $id ]['spoofed'] : 0,
			);
		}
		ksort( $out );
		return array_values( $out );
	}

	/**
	 * State of the bot list.
	 *
	 * @param bool $sync Whether daily updates are on.
	 * @return array
	 */
	private static function registry( $sync ) {
		$stored = get_option( Options::REGISTRY_META );
		$failed = get_transient( Store::FAILED_TRANSIENT );
		$text   = function ( $key ) use ( $stored ) {
			return isset( $stored[ $key ] ) && is_string( $stored[ $key ] ) ? $stored[ $key ] : null;
		};
		$time   = function ( $key ) use ( $stored ) {
			return isset( $stored[ $key ] ) ? Options::time( $stored[ $key ] ) : null;
		};
		return array(
			'version'          => $text( 'version' ),
			'source'           => in_array( $text( 'source' ), array( 'bundled', 'downloaded' ), true ) ? $text( 'source' ) : null,
			'sync'             => $sync,
			'last_sync'        => $time( 'last_sync' ),
			'last_attempt'     => $time( 'last_attempt' ),
			'last_error'       => $text( 'last_error' ),
			'install_error'    => false === $failed ? null : (string) $failed,
			'signed_build'     => array() !== Keys::trusted(), // False: this build downloads nothing (no signing key yet).
			'signature_failed' => isset( $stored['signature_failed'] ) && true === $stored['signature_failed'],
		);
	}
}
