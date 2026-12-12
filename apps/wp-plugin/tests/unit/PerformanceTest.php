<?php
/**
 * Time budgets from the T04 design, measured on the pure path (averages, so noise evens out).
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Unit;

use Crawlward\Detection\Matcher;
use Crawlward\Detection\Verifier;
use Crawlward\Net\ClientIp;
use Crawlward\Registry\Compiler;
use PHPUnit\Framework\TestCase;

class PerformanceTest extends TestCase {

	const RUNS = 2000;

	public function test_human_path_under_0_2_ms() {
		$compiled = Compiler::compile( CompilerTest::snapshot(), '0.1.0' );
		$regex    = $compiled['matcher']['regex'];
		$ua       = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';
		$start    = microtime( true );
		for ( $i = 0; $i < self::RUNS; $i++ ) {
			preg_match( $regex, $ua );
		}
		$this->assertLessThan( 0.0002, ( microtime( true ) - $start ) / self::RUNS );
		$this->assertSame( 0, preg_match( $regex, $ua ) );
	}

	public function test_bot_path_under_2_ms() {
		$compiled = Compiler::compile( CompilerTest::snapshot(), '0.1.0' );
		$regex    = $compiled['matcher']['regex'];
		$tokens   = $compiled['index']['tokens'];
		$ranges   = $compiled['ranges']['googlebot'];
		$cf       = $compiled['index']['cloudflare'];
		$ua       = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)';
		$server   = array(
			'HTTP_USER_AGENT' => $ua,
			'REMOTE_ADDR'     => '9.9.9.9',
		);
		$start    = microtime( true );
		for ( $i = 0; $i < self::RUNS; $i++ ) {
			preg_match( $regex, $ua );
			$bot    = Matcher::match_bot( $ua, $tokens );
			$ip     = ClientIp::resolve( $server, $cf, null );
			$status = Verifier::verify( $ip['ip'], $ip['behind_proxy'], $ranges );
		}
		$this->assertLessThan( 0.002, ( microtime( true ) - $start ) / self::RUNS );
		$this->assertSame( 'googlebot', $bot );
		$this->assertSame( Verifier::SPOOFED, $status );
	}
}
