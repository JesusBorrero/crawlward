<?php
/**
 * The problems in the weekly email say the same as the screens.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

use Crawlward\Email\Words;
use WP_UnitTestCase;

class EmailWordsTest extends WP_UnitTestCase {

	use Digests;

	const DATA = array(
		'plugins' => array(
			array(
				'id'    => 'x',
				'name'  => 'SOME-PLUGIN',
				'error' => 'secret path /var/www',
			),
		),
		'error'   => 'secret reason',
	);

	private static function codes() {
		$schema = json_decode( file_get_contents( __DIR__ . '/schemas/health.schema.json' ), true );
		return $schema['properties']['warnings']['items']['properties']['code']['enum'];
	}

	private static function problem( $code, array $data = array() ) {
		$problems = Words::problems( array( self::warning( $code, $data ) ) );
		return isset( $problems[0] ) ? $problems[0] : null;
	}

	public function test_every_problem_is_worded_or_left_out_on_purpose() {
		$screens = file_get_contents( CRAWLWARD_DIR . 'admin/src/logic/warnings.ts' );
		$links   = array( admin_url( 'admin.php?page=crawlward&tab=rules' ), admin_url( 'admin.php?page=crawlward&tab=health' ) );
		$this->assertGreaterThan( 10, count( self::codes() ) );
		foreach ( self::codes() as $code ) {
			$problem = self::problem( $code, self::DATA );
			if ( in_array( $code, Words::LEFT_OUT, true ) ) {
				$this->assertNull( $problem, $code );
				continue;
			}
			$this->assertSame( array( 'code', 'title', 'text', 'link' ), array_keys( (array) $problem ), $code );
			$this->assertStringContainsString( '"' . str_replace( 'SOME-PLUGIN', '%s', $problem['title'] ) . '"', $screens, $code );
			$this->assertNotSame( '', $problem['text'] );
			$this->assertNotSame( '', $problem['link']['label'] );
			$this->assertContains( $problem['link']['url'], $links, $code );
			$this->assertStringNotContainsString( 'secret', wp_json_encode( $problem ), 'no technical reasons' );
		}
		$this->assertSame( array(), array_diff( Words::LEFT_OUT, self::codes() ) );
	}

	public function test_server_rules_waiting_are_worded_apart() {
		$problem = self::problem(
			'cache_plugin',
			array(
				'plugins' => array(),
				'pending' => array(
					array(
						'id'   => 'wp-rocket',
						'name' => 'WP Rocket',
					),
				),
			)
		);
		$this->assertSame( 'WP Rocket needs one more step', $problem['title'] );
		$this->assertSame( "Open any page of your site's admin as an administrator to finish setting it up.", $problem['text'] );
	}

	public function test_signature_failure_is_worded() {
		$problem = self::problem( 'registry_signature' );
		$this->assertSame( 'The latest bot list failed its signature check', $problem['title'] );
		$this->assertSame( 'The old one is still used.', $problem['text'] );
	}

	public function test_same_order_as_the_overview() {
		$screens = file_get_contents( CRAWLWARD_DIR . 'admin/src/logic/warnings.ts' );
		$this->assertSame( 1, preg_match( '/const FIRST: [^=]+= \[([^\]]+)\]/', $screens, $m ) );
		$this->assertSame( json_decode( "[{$m[1]}]" ), Words::ORDER );
		$all = array_column( Words::problems( array_map( array( __CLASS__, 'warning' ), self::codes() ) ), 'code' );
		$this->assertSame( array_merge( Words::ORDER, array( 'cache_plugin', 'robots_file', 'robots_not_root', 'registry_install', 'registry_stale', 'registry_signature' ) ), $all );
	}

	public function test_advice_depends_on_the_cause() {
		$text = function ( $code, array $data = array() ) {
			return self::problem( $code, $data )['text'];
		};
		$this->assertStringContainsString( 'SOME-PLUGIN can let AI bots through', $text( 'cache_cached', self::DATA ) );
		$this->assertStringContainsString( 'Cloudflare keeps copies', $text( 'cache_cached', array( 'hosts' => array( 'cloudflare' ) ) ) );
		$this->assertStringContainsString( 'Your host, SiteGround,', $text( 'cache_cached', array( 'hosts' => array( 'siteground' ) ) ) );
		$this->assertStringContainsString( 'lower than reality', $text( 'cache_cached' ) );
		$this->assertStringContainsString( 'Your theme does not load', $text( 'counting_broken', array( 'result' => 'no_script' ) ) );
		$this->assertStringContainsString( 'in X-Real-IP.', $text( 'proxy', array( 'suggested_header' => 'X-Real-IP' ) ) );
		$this->assertStringNotContainsString( 'seems to pass', $text( 'proxy', array( 'suggested_header' => null ) ) );
		$this->assertSame( 'Your cache plugin could not be configured', self::problem( 'cache_plugin' )['title'] );
	}
}
