<?php
/**
 * @package Crawlward
 */

namespace Crawlward\Tests\Unit;

use Crawlward\Llms\Builder;
use PHPUnit\Framework\TestCase;

class LlmsBuilderTest extends TestCase {

	private static function entry( $title, $url, $description ) {
		return array(
			'title'       => $title,
			'url'         => $url,
			'description' => $description,
		);
	}

	public function test_render_both_sections() {
		$this->assertSame(
			"# Example Blog\n\n> Notes on bread\n\n## Most read by AI\n\n- [A](https://e.test/a/): Desc A\n\n## Recent posts\n\n- [B](https://e.test/b/): Desc B\n",
			Builder::render(
				'Example Blog',
				'Notes on bread',
				array( self::entry( 'A', 'https://e.test/a/', 'Desc A' ) ),
				array( self::entry( 'B', 'https://e.test/b/', 'Desc B' ) )
			)
		);
	}

	public function test_backslashes_and_brackets_cannot_break_links() {
		$out = Builder::render( 'S', '', array( self::entry( 'Path C:\\', 'https://e.test/a/', 'See [this](https://evil.test)' ) ), array() );
		$this->assertStringContainsString( '- [Path C:\\\\](https://e.test/a/): See \\[this\\](https://evil.test)', $out );
	}

	public function test_render_omits_empty_parts() {
		$out = Builder::render( 'Example Blog', '', array(), array( self::entry( 'B', 'https://e.test/b/', '' ) ) );
		$this->assertSame( "# Example Blog\n\n## Recent posts\n\n- [B](https://e.test/b/)\n", $out );
		$this->assertSame( '', Builder::render( 'Example Blog', 'Tagline', array(), array() ) );
	}

	public function test_title_sanitised() {
		$out = Builder::render( 'S', '', array(), array( self::entry( "Bread [part 1]\n&amp; <b>rye</b>", 'https://e.test/b/', "Line one\n\nline <i>two</i>" ) ) );
		$this->assertStringContainsString( "- [Bread \\[part 1\\] & rye](https://e.test/b/): Line one line two\n", $out );
	}

	public function test_url_encoded() {
		$out = Builder::render( 'S', '', array(), array( self::entry( 'T', 'https://e.test/a b/(x)/', '' ) ) );
		$this->assertStringContainsString( '- [T](https://e.test/a%20b/%28x%29/)', $out );
	}

	public function test_empty_title_uses_url() {
		$out = Builder::render( 'S', '', array(), array( self::entry( ' <b></b> ', 'https://e.test/b/', '' ) ) );
		$this->assertStringContainsString( '- [https://e.test/b/](https://e.test/b/)', $out );
	}

	public function test_site_name_falls_back_to_host() {
		$this->assertSame( 'e.test', Builder::site_name( '', 'https://e.test/blog/' ) );
		$this->assertSame( 'e.test', Builder::site_name( '  ', 'https://e.test/' ) );
		$this->assertSame( 'Bread & Butter', Builder::site_name( 'Bread &amp; Butter', 'https://e.test/' ) );
	}

	public function test_excerpt() {
		$thirty = implode( ' ', range( 1, 30 ) );
		$this->assertSame( implode( ' ', range( 1, 25 ) ) . '…', Builder::excerpt( $thirty ) );
		$this->assertSame( implode( ' ', range( 1, 25 ) ), Builder::excerpt( implode( ' ', range( 1, 25 ) ) ) );
		$this->assertSame( '', Builder::excerpt( '' ) );
		$this->assertSame( '', Builder::excerpt( "  \n " ) );
		$this->assertSame( 'pão de forma…', Builder::excerpt( 'pão de forma ácido', 3 ) );
	}

	public function test_line_text() {
		$this->assertSame( 'a b & c', Builder::line_text( " a\t\n b &amp; <em>c</em> " ) );
		$this->assertSame( 'x y', Builder::line_text( "x\u{00A0}y" ) );
	}
}
