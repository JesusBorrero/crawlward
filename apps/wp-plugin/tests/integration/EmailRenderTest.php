<?php
/**
 * The two versions of the weekly email.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

use Crawlward\Email\Letter;
use Crawlward\Email\Render;
use WP_UnitTestCase;

class EmailRenderTest extends WP_UnitTestCase {

	use Digests;

	private static function letters() {
		$full   = self::digest(
			array(
				'lead'         => 'turned_away',
				'turned_away'  => self::turned_away( 320, 'company', 'most', 'ByteDance', 200, 45 ),
				'companies'    => array( self::company( array( 'read_change' => 30 ) ), self::company( array( 'name' => 'Google' ) + self::visitors( 'none' ) ) ),
				'more'         => 4,
				'show_changes' => true,
				'search_note'  => true,
				'fakes'        => array(
					'total'   => 41,
					'blocked' => 30,
				),
				'page'         => array(
					'path'   => '/guides/sourdough/',
					'crawls' => 43,
				),
				'new_bots'     => array(
					'names' => array(
						array(
							'bot'     => 'GPTBot',
							'company' => 'OpenAI',
						),
					),
					'more'  => 2,
				),
				'suggestion'   => self::suggestion(),
				'warnings'     => array( self::warning( 'cache_cached' ), self::warning( 'robots_file' ) ),
			)
		);
		$quiet  = self::quiet( 'not_visited', array( 'warnings' => array( self::warning( 'registry_stale' ), self::warning( 'proxy' ) ) ) );
		$unread = self::quiet( null, array( 'lead' => 'unreadable' ) );
		return array(
			'full'   => Letter::write( $full, null, 'week' ),
			'plain'  => Letter::write( self::digest(), null, 'test' ),
			'quiet'  => Letter::write( $quiet, array( 'registry_stale', 'proxy' ), 'week' ),
			'unread' => Letter::write( $unread, array(), 'week' ),
		);
	}

	/** Every string of a letter except the codes. */
	private static function strings( array $part ) {
		$strings = array();
		foreach ( $part as $key => $value ) {
			if ( is_array( $value ) ) {
				$strings = array_merge( $strings, self::strings( $value ) );
			} elseif ( is_string( $value ) && 'code' !== $key && '' !== trim( $value ) ) {
				$strings[] = trim( $value );
			}
		}
		return $strings;
	}

	public function test_both_versions_say_the_same() {
		foreach ( self::letters() as $name => $letter ) {
			$html  = html_entity_decode( Render::html( $letter ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			$text  = Render::text( $letter );
			$table = $letter['table'];
			if ( null !== $table ) {
				foreach ( $table['rows'] as $row ) {
					$this->assertStringContainsString( $row['text'], $text, $name );
					foreach ( $row['cells'] as $cell ) {
						$this->assertStringContainsString( '>' . $cell . '<', $html, $name );
					}
				}
				foreach ( $table['head'] as $head ) {
					$this->assertStringContainsString( $head . '</th>', $html, $name );
				}
				$letter['table'] = $table['notes'];
			}
			$this->assertStringContainsString( $letter['subject'], $html );
			unset( $letter['subject'] );
			foreach ( self::strings( $letter ) as $string ) {
				$this->assertStringContainsString( $string, $html, $name );
				$this->assertStringContainsString( $string, $text, $name );
			}
		}
	}

	public function test_hostile_values_are_harmless() {
		add_filter(
			'pre_option_blogname',
			function () {
				return '<b>"x"';
			}
		);
		$digest = self::digest(
			array(
				'companies'  => array( self::company( array( 'name' => '<b>"x"' ) ) ),
				'top'        => self::company( array( 'name' => '<b>"x"' ) ),
				'suggestion' => self::suggestion( array( 'name' => '<b>"x"' ) ),
				'page'       => array(
					'path'   => '/<script>alert(1)</script>"onclick="x',
					'crawls' => 43,
				),
			)
		);
		$html   = Render::html( Letter::write( $digest, null, 'week' ) );
		$this->assertStringNotContainsString( '<script', $html );
		$this->assertStringNotContainsString( '<b>', $html );
		$this->assertStringNotContainsString( '"onclick', $html );
		$this->assertStringContainsString( '/&lt;script&gt;alert(1)&lt;/script&gt;', $html );
		$this->assertStringContainsString( '&lt;b&gt;&quot;x&quot;', $html );
	}

	public function test_loads_nothing_and_has_real_headings() {
		foreach ( self::letters() as $name => $letter ) {
			$html = Render::html( $letter );
			foreach ( array( '<img', 'src=', '<link', '@import', 'url(', '<form', '<script' ) as $loads ) {
				$this->assertStringNotContainsString( $loads, $html, $name );
			}
			$this->assertSame( null === $letter['table'] ? 0 : count( $letter['table']['head'] ), substr_count( $html, '<th scope="col"' ), $name );
		}
	}

	public function test_direction_follows_the_language() {
		global $wp_locale;
		$letter = self::letters()['plain'];
		$this->assertStringContainsString( 'dir="ltr"', Render::html( $letter ) );
		$before                    = $wp_locale->text_direction;
		$wp_locale->text_direction = 'rtl';
		$html                      = Render::html( $letter );
		$wp_locale->text_direction = $before;
		$this->assertStringContainsString( 'dir="rtl"', $html );
		$this->assertStringContainsString( 'color:#1e1e1e;text-align:right;', $html );
		$this->assertStringContainsString( 'text-align:left;">240</td>', $html, 'numbers stand at the end of the line' );
	}

	public function test_no_internal_words() {
		foreach ( self::letters() as $name => $letter ) {
			$this->assertDoesNotMatchRegularExpression(
				'/operator|spoof|crawl ratio|enforc|overrid|registry|rollup|user.agent/i',
				Render::html( $letter ) . Render::text( $letter ),
				$name
			);
		}
	}

	public function test_text_is_plain() {
		$text = Render::text( self::letters()['full'] );
		$this->assertStringNotContainsString( '<', $text );
		$this->assertStringNotContainsString( '&amp;', $text );
		$this->assertStringContainsString( 'Decide in Crawlward: ' . admin_url( 'admin.php?page=crawlward' ), $text );
		$this->assertStringContainsString( '/guides/sourdough/ [' . home_url( '/guides/sourdough/' ) . '] (43 times)', $text );
	}
}
