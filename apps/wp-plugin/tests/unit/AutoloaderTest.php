<?php
/**
 * @package Crawlward
 */

namespace Crawlward\Tests\Unit;

use Crawlward\Autoloader;
use PHPUnit\Framework\TestCase;

class AutoloaderTest extends TestCase {

	public static function setUpBeforeClass(): void {
		Autoloader::register( __DIR__ . '/fixtures/includes', 'CrawlwardFixture\\' );
	}

	public function test_maps_namespace_to_path() {
		$this->assertTrue( class_exists( 'CrawlwardFixture\\Sample\\Thing' ) );
	}

	public function test_ignores_other_namespaces() {
		$this->assertFalse( class_exists( 'Other\\Thing' ) );
	}

	public function test_missing_file_is_not_an_error() {
		$this->assertFalse( class_exists( 'CrawlwardFixture\\Nope\\Missing' ) );
	}
}
