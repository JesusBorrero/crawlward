<?php
/**
 * @package Crawlward
 */

namespace Crawlward\Tests\Unit;

use Crawlward\Referrals\Sources;
use PHPUnit\Framework\TestCase;

class ReferralSourcesTest extends TestCase {

	private static function operator( $id, array $domains, array $utm = array() ) {
		return array(
			'id'               => $id,
			'name'             => $id,
			'referral_domains' => $domains,
			'utm_sources'      => $utm,
		);
	}

	public function test_normalize() {
		$this->assertSame( 'chatgpt.com', Sources::normalize( 'WWW.ChatGPT.com' ) );
		$this->assertSame( 'www.x.com', Sources::normalize( 'www.www.x.com' ) );
		foreach ( array( 'a</script>', '', array(), null, 5, "x.com\n", '.x.com', 'x y', str_repeat( 'a', 101 ) ) as $bad ) {
			$this->assertSame( '', Sources::normalize( $bad ) );
		}
		$this->assertSame( 100, strlen( Sources::normalize( str_repeat( 'a', 100 ) ) ) );
	}

	public function test_bundled_registry() {
		$sources = Sources::from_operators( CompilerTest::snapshot()['operators'] );
		$this->assertSame( 'openai', $sources['chatgpt.com'] );
		$this->assertSame( 'openai', $sources['chat.openai.com'] );
		$this->assertSame( 'perplexity', $sources['perplexity.ai'] );
		$this->assertSame( 'google', $sources['gemini.google.com'] );
		foreach ( array_keys( $sources ) as $source ) {
			$this->assertStringStartsNotWith( 'www.', $source );
		}
	}

	public function test_domain_beats_utm() {
		$this->assertSame(
			array( 'x.com' => 'b' ),
			Sources::from_operators( array( self::operator( 'a', array(), array( 'x.com' ) ), self::operator( 'b', array( 'x.com' ) ) ) )
		);
	}

	public function test_first_operator_wins() {
		$this->assertSame(
			array( 'x.com' => 'a' ),
			Sources::from_operators( array( self::operator( 'a', array( 'x.com' ) ), self::operator( 'b', array( 'www.x.com' ) ) ) )
		);
	}

	public function test_cap_50() {
		$domains = array();
		for ( $i = 0; $i < 60; $i++ ) {
			$domains[] = "d{$i}.com";
		}
		$this->assertCount( 50, Sources::from_operators( array( self::operator( 'a', $domains ) ) ) );
	}

	public function test_garbage() {
		$this->assertSame( array(), Sources::from_operators( null ) );
		$this->assertSame( array(), Sources::from_operators( array( 'x', 5, array( 'id' => 'a' ), array( 'referral_domains' => array( 'x.com' ) ) ) ) );
		$this->assertSame(
			array(),
			Sources::from_operators(
				array(
					array(
						'id'               => 'a',
						'referral_domains' => 'x.com',
						'utm_sources'      => array( array() ),
					),
				)
			)
		);
	}
}
