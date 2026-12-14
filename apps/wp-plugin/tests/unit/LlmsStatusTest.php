<?php
/**
 * @package Crawlward
 */

namespace Crawlward\Tests\Unit;

use Crawlward\Llms\Status;
use PHPUnit\Framework\TestCase;

class LlmsStatusTest extends TestCase {

	private static function signals( array $overrides = array() ) {
		return array_merge(
			array(
				'yoast_active'     => false,
				'wpseo'            => false,
				'rank_math_active' => false,
				'rank_math_mods'   => false,
				'aioseo_active'    => false,
				'aioseo_options'   => false,
				'website_llms_txt' => false,
			),
			$overrides
		);
	}

	public function test_none() {
		$this->assertSame( array(), Status::detect( self::signals() ) );
	}

	public function test_each_generator() {
		$this->assertSame(
			array( 'yoast' ),
			Status::detect(
				self::signals(
					array(
						'yoast_active' => true,
						'wpseo'        => array( 'enable_llms_txt' => true ),
					)
				)
			)
		);
		$this->assertSame(
			array( 'rank_math' ),
			Status::detect(
				self::signals(
					array(
						'rank_math_active' => true,
						'rank_math_mods'   => array( 'sitemap', 'llms-txt' ),
					)
				)
			)
		);
		$this->assertSame(
			array( 'aioseo' ),
			Status::detect(
				self::signals(
					array(
						'aioseo_active'  => true,
						'aioseo_options' => '{"sitemap":{"llms":{"enable":true}}}',
					)
				)
			)
		);
		$this->assertSame( array( 'website_llms_txt' ), Status::detect( self::signals( array( 'website_llms_txt' => true ) ) ) );
	}

	public function test_inactive_or_off_ignored() {
		$this->assertSame(
			array(),
			Status::detect(
				self::signals(
					array(
						'wpseo'          => array( 'enable_llms_txt' => true ),
						'rank_math_mods' => array( 'llms-txt' ),
						'aioseo_options' => '{"sitemap":{"llms":{"enable":true}}}',
					)
				)
			)
		);
		$this->assertSame(
			array(),
			Status::detect(
				self::signals(
					array(
						'yoast_active'     => true,
						'wpseo'            => array( 'enable_llms_txt' => false ),
						'rank_math_active' => true,
						'rank_math_mods'   => 'llms-txt',
						'aioseo_active'    => true,
						'aioseo_options'   => '{"sitemap":{"llms":{"enable":false}}}',
					)
				)
			)
		);
		$this->assertSame(
			array(),
			Status::detect(
				self::signals(
					array(
						'aioseo_active'  => true,
						'aioseo_options' => 'not json',
					)
				)
			)
		);
	}
}
