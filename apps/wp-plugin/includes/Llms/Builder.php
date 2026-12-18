<?php
/**
 * The llms.txt text (llmstxt.org shape).
 *
 * @package Crawlward
 */

namespace Crawlward\Llms;

defined( 'ABSPATH' ) || exit;

/**
 * Pure: no WordPress.
 */
class Builder {

	/**
	 * Renders the file; '' when there is nothing to list.
	 *
	 * @param string $name      Site name (see site_name()).
	 * @param string $tagline   Site tagline.
	 * @param array  $most_read Entries array{title, url, description}.
	 * @param array  $recent    Entries array{title, url, description}.
	 * @return string
	 */
	public static function render( $name, $tagline, array $most_read, array $recent ) {
		if ( array() === $most_read && array() === $recent ) {
			return '';
		}
		$out     = '# ' . self::line_text( $name ) . "\n";
		$tagline = self::line_text( $tagline );
		if ( '' !== $tagline ) {
			$out .= "\n> " . $tagline . "\n";
		}
		$out .= self::section( 'Most read by AI', $most_read );
		$out .= self::section( 'Recent posts', $recent );
		return $out;
	}

	/**
	 * One line of plain text: tags stripped, entities decoded, whitespace collapsed.
	 *
	 * @param string $s Text or HTML.
	 * @return string
	 */
	public static function line_text( $s ) {
		$s = html_entity_decode( strip_tags( (string) $s ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- pure class, no WordPress.
		$s = preg_replace( '/[\s\x{00A0}]+/u', ' ', $s );
		return trim( null === $s ? '' : $s );
	}

	/**
	 * First $words words of plain text, with an ellipsis when cut.
	 *
	 * @param string $text  Plain text.
	 * @param int    $words Word limit.
	 * @return string
	 */
	public static function excerpt( $text, $words = 25 ) {
		$parts = preg_split( '/\s+/u', trim( (string) $text ), -1, PREG_SPLIT_NO_EMPTY );
		if ( ! is_array( $parts ) || array() === $parts ) {
			return '';
		}
		if ( count( $parts ) <= $words ) {
			return implode( ' ', $parts );
		}
		return implode( ' ', array_slice( $parts, 0, $words ) ) . '…';
	}

	/**
	 * Site name as one line, else the home host.
	 *
	 * @param string $name Site name.
	 * @param string $home Home URL.
	 * @return string
	 */
	public static function site_name( $name, $home ) {
		$name = self::line_text( $name );
		if ( '' !== $name ) {
			return $name;
		}
		$host = parse_url( (string) $home, PHP_URL_HOST ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- pure class, no WordPress.
		return is_string( $host ) ? $host : '';
	}

	/**
	 * Markdown-escapes the characters that could end or open a link: backslash first, then brackets.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function escape( $text ) {
		return str_replace( array( '\\', '[', ']' ), array( '\\\\', '\\[', '\\]' ), $text );
	}

	/**
	 * A "## Heading" section; '' for no entries.
	 *
	 * @param string $heading Heading.
	 * @param array  $entries Entries.
	 * @return string
	 */
	private static function section( $heading, array $entries ) {
		if ( array() === $entries ) {
			return '';
		}
		$out = "\n## " . $heading . "\n\n";
		foreach ( $entries as $e ) {
			$url   = str_replace( array( ' ', '(', ')' ), array( '%20', '%28', '%29' ), (string) $e['url'] );
			$title = self::line_text( $e['title'] );
			$title = '' === $title ? $url : self::escape( $title );
			$desc  = self::escape( self::line_text( $e['description'] ) );
			$out  .= '- [' . $title . '](' . $url . ')' . ( '' === $desc ? '' : ': ' . $desc ) . "\n";
		}
		return $out;
	}
}
