<?php
/**
 * @package Crawlward
 */

namespace Crawlward\Tests\Unit;

use Crawlward\Llms\Server;
use PHPUnit\Framework\TestCase;

class LlmsServerTest extends TestCase {

	public function test_matches_paths() {
		foreach ( array( '/llms.txt', '/llms.txt?ver=2', 'https://example.com/llms.txt' ) as $uri ) {
			$this->assertTrue( Server::matches( array( 'REQUEST_URI' => $uri ) ), $uri );
		}
		foreach ( array( '/llms.txt/', '/LLMS.TXT', '/blog/llms.txt', '/llms.txt.bak', '/' ) as $uri ) {
			$this->assertFalse( Server::matches( array( 'REQUEST_URI' => $uri ) ), $uri );
		}
		$this->assertFalse( Server::matches( array() ) );
		$this->assertFalse( Server::matches( array( 'REQUEST_URI' => array( '/llms.txt' ) ) ) );
	}
}
