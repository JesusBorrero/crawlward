<?php
/**
 * Host and CDN cache detection.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Unit;

use Crawlward\Cache\Hosts;
use PHPUnit\Framework\TestCase;

class CacheHostsTest extends TestCase {

	/**
	 * @dataProvider signals
	 */
	public function test_detect( array $signals, array $expected ) {
		$this->assertSame( $expected, Hosts::detect( $signals ) );
	}

	public function signals() {
		return array(
			'nothing'                => array( array(), array() ),
			'wp engine constant'     => array( array( 'constants' => array( 'WPE_APIKEY' ) ), array( 'wp_engine' ) ),
			'wp engine class'        => array( array( 'classes' => array( 'WpeCommon' ) ), array( 'wp_engine' ) ),
			'wp engine header'       => array( array( 'headers' => array( 'x-wpe-request-id' => 'abc' ) ), array( 'wp_engine' ) ),
			'kinsta constant'        => array( array( 'constants' => array( 'KINSTAMU_VERSION' ) ), array( 'kinsta' ) ),
			'kinsta header'          => array( array( 'headers' => array( 'x-kinsta-cache' => 'MISS' ) ), array( 'kinsta' ) ),
			'siteground constant'    => array( array( 'constants' => array( 'SiteGround_Optimizer\VERSION' ) ), array( 'siteground' ) ),
			'siteground header'      => array( array( 'headers' => array( 'x-proxy-cache' => 'HIT' ) ), array( 'siteground' ) ),
			'cloudways path'         => array( array( 'server' => array( 'DOCUMENT_ROOT' => '/home/1.cloudwaysapps.com/x/public_html' ) ), array( 'cloudways' ) ),
			'cloudflare cache hit'   => array( array( 'headers' => array( 'cf-cache-status' => 'HIT' ) ), array( 'cloudflare' ) ),
			'cloudflare apo'         => array( array( 'headers' => array( 'cf-apo-via' => 'tcache' ) ), array( 'cloudflare' ) ),
			'cloudflare, no caching' => array( array( 'headers' => array( 'cf-cache-status' => 'DYNAMIC' ) ), array() ),
			'two, sorted, unique'    => array(
				array(
					'constants' => array( 'KINSTAMU_VERSION' ),
					'headers'   => array(
						'x-kinsta-cache'  => 'HIT',
						'cf-cache-status' => 'miss',
					),
				),
				array( 'cloudflare', 'kinsta' ),
			),
			'garbage'                => array(
				array(
					'server'  => array( 'DOCUMENT_ROOT' => null ),
					'headers' => array( 'cf-cache-status' => array( 'HIT' ) ),
				),
				array(),
			),
		);
	}
}
