<?php
/**
 * @package Crawlward
 */

namespace Crawlward\Tests\Unit;

use Crawlward\Data\Csv;
use PHPUnit\Framework\TestCase;

class CsvTest extends TestCase {

	/** @dataProvider cells */
	public function test_cell( $value, $expected ) {
		$this->assertSame( $expected, Csv::cell( $value ) );
	}

	public static function cells() {
		return array(
			'number'          => array( 12, '12' ),
			'zero'            => array( 0, '0' ),
			'text'            => array( '/about/', '/about/' ),
			'empty'           => array( '', '' ),
			'formula'         => array( '=1+1', "'=1+1" ),
			'plus'            => array( '+1', "'+1" ),
			'minus'           => array( '-1', "'-1" ),
			'at'              => array( '@x', "'@x" ),
			'tab'             => array( "\t=1", "'\t=1" ),
			'carriage return' => array( "\r=1", "\"'\r=1\"" ),
			'formula inside'  => array( '/a=1', '/a=1' ),
			'comma'           => array( '/a,b', '"/a,b"' ),
			'quote'           => array( '/a"b', '"/a""b"' ),
			'line break'      => array( "/a\nb", "\"/a\nb\"" ),
			'formula, quoted' => array( '=HYPERLINK("x","y")', "\"'=HYPERLINK(\"\"x\"\",\"\"y\"\")\"" ),
		);
	}
}
