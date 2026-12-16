<?php
/**
 * Made-up weeks for the tests of the weekly email, in the form Email\Digest returns them.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

trait Digests {

	/** An ordinary week: nobody turned away, OpenAI read most. */
	protected static function digest( array $changes = array() ) {
		return array_merge(
			array(
				'from'             => '2026-12-07',
				'to'               => '2026-12-13',
				'partial'          => false,
				'untrusted'        => false,
				'lead'             => 'company',
				'quiet'            => false,
				'quiet_kind'       => null,
				'turned_away'      => self::turned_away( 0 ),
				'companies'        => array( self::company() ),
				'more'             => 0,
				'top'              => self::company(),
				'top_is_most'      => true,
				'show_turned_away' => true,
				'show_changes'     => false,
				'search_note'      => false,
				'read'             => 240,
				'visitors'         => 3,
				'search_visits'    => 0,
				'fakes'            => null,
				'page'             => null,
				'new_bots'         => array(
					'names' => array(),
					'more'  => 0,
				),
				'suggestion'       => null,
				'suggested_now'    => array(),
				'blocking'         => 'on',
				'warnings'         => array(),
			),
			$changes
		);
	}

	protected static function quiet( $kind = 'not_visited', array $changes = array() ) {
		return self::digest(
			$changes + array(
				'lead'       => 'quiet',
				'quiet'      => true,
				'quiet_kind' => $kind,
				'companies'  => array(),
				'top'        => null,
				'read'       => 0,
				'visitors'   => 0,
			)
		);
	}

	protected static function turned_away( $total, $type = null, $share = null, $name = null, $count = 0, $change = null ) {
		return array(
			'total'  => $total,
			'change' => $change,
			'whom'   => null === $type ? null : compact( 'type', 'share', 'name', 'count' ),
		);
	}

	protected static function company( array $changes = array() ) {
		return array_merge(
			array(
				'name'            => 'OpenAI',
				'unidentified'    => false,
				'read'            => 240,
				'read_change'     => null,
				'visitors'        => array(
					'type' => 'number',
					'n'    => 3,
				),
				'visitors_change' => null,
				'turned_away'     => 0,
			),
			$changes
		);
	}

	protected static function visitors( $type, $n = 0 ) {
		return array(
			'visitors' => array(
				'type' => $type,
				'n'    => $n,
			),
		);
	}

	protected static function suggestion( array $changes = array() ) {
		return array_merge(
			array(
				'operator_id'     => 'openai',
				'name'            => 'OpenAI',
				'reason'          => 'ratio',
				'read'            => 1240,
				'visits'          => 3,
				'ratio'           => 413.3,
				'block'           => array(
					array(
						'id'   => 'gptbot',
						'name' => 'GPTBot',
					),
				),
				'keep'            => array(
					array(
						'id'   => 'oai-searchbot',
						'name' => 'OAI-SearchBot',
					),
				),
				'period'          => array(
					'from' => '2026-11-15',
					'to'   => '2026-12-14',
				),
				'search_excluded' => false,
			),
			$changes
		);
	}

	protected static function warning( $code, array $data = array() ) {
		return array(
			'code' => $code,
			'data' => (object) $data,
		);
	}
}
