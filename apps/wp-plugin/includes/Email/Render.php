<?php
/**
 * The weekly email as HTML and as plain text.
 *
 * @package Crawlward
 */

namespace Crawlward\Email;

defined( 'ABSPATH' ) || exit;

/**
 * Both versions say the same. Mail programs ignore style sheets, so every style is inline; nothing is loaded from
 * anywhere. Everything is escaped here: bots choose page addresses.
 */
class Render {

	const PARAGRAPH = 'margin:0 0 12px;';
	const SMALL     = 'margin:0 0 8px;font-size:13px;color:#50575e;';
	const LINK      = 'color:#2145e6;';

	/**
	 * The HTML version.
	 *
	 * @param array $letter Letter::write().
	 * @return string
	 */
	public static function html( array $letter ) {
		$body = self::tag( 'p', self::SMALL, esc_html( $letter['site'] . ' · ' . $letter['dates'] ) );
		foreach ( $letter['lead'] as $i => $sentence ) {
			$body .= 0 === $i
				? self::tag( 'h1', 'margin:0 0 12px;font-size:20px;line-height:1.35;font-weight:600;', esc_html( $sentence ) )
				: self::tag( 'p', self::PARAGRAPH, esc_html( $sentence ) );
		}
		if ( null !== $letter['table'] ) {
			$body .= self::table( $letter['table'] );
		}
		foreach ( $letter['lines'] as $line ) {
			$body .= self::tag( 'p', self::PARAGRAPH, self::segments( $line ) );
		}
		$body .= self::problems( $letter['problems'], $letter['more_problems'] );

		$button = 'display:inline-block;padding:10px 18px;background:#2145e6;color:#ffffff;text-decoration:none;border-radius:4px;font-weight:600;';
		$body  .= self::tag( 'p', 'margin:20px 0 24px;', self::link( $letter['button'], $button ) );
		$body  .= self::tag( 'p', self::SMALL . 'border-top:1px solid #dcdcde;padding-top:12px;', self::segments( $letter['end'] ) );

		$font = 'font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif;font-size:15px;line-height:1.5;color:#1e1e1e;';
		return '<!DOCTYPE html>' . "\n"
			. '<html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '" dir="' . ( is_rtl() ? 'rtl' : 'ltr' ) . '">'
			. '<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . esc_html( $letter['subject'] ) . '</title></head>'
			. '<body style="margin:0;padding:0;background:#ffffff;">'
			. '<table role="presentation" align="center" width="600" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px;margin:0 auto;">' . "\n"
			. '<tr><td style="padding:24px 16px;' . $font . 'text-align:' . self::start() . ';">' . "\n"
			. $body
			. '</td></tr></table></body></html>' . "\n";
	}

	/**
	 * The text version.
	 *
	 * @param array $letter Letter::write().
	 * @return string
	 */
	public static function text( array $letter ) {
		$blocks = array( $letter['site'] . ' · ' . $letter['dates'], implode( "\n", $letter['lead'] ) );
		if ( null !== $letter['table'] ) {
			$blocks[] = implode( "\n", array_column( $letter['table']['rows'], 'text' ) );
			$blocks[] = implode( "\n", $letter['table']['notes'] );
		}
		foreach ( $letter['lines'] as $line ) {
			$blocks[] = self::plain( $line );
		}
		foreach ( $letter['problems'] as $problem ) {
			$blocks[] = $problem['title'] . "\n" . $problem['text'] . "\n" . self::address( $problem['link'] );
		}
		$blocks[] = (string) $letter['more_problems'];
		$blocks[] = self::address( $letter['button'] );
		$blocks[] = '-- ' . "\n" . self::plain( $letter['end'] );
		return implode( "\n\n", array_filter( $blocks ) ) . "\n";
	}

	/**
	 * The companies.
	 *
	 * @param array $table head, rows, notes.
	 * @return string
	 */
	private static function table( array $table ) {
		$cell = function ( $i ) {
			return 'padding:8px 6px;border-bottom:1px solid #dcdcde;vertical-align:top;font-size:14px;text-align:' . ( 0 === $i ? self::start() : self::end() ) . ';';
		};
		$html = '<tr>';
		foreach ( $table['head'] as $i => $head ) {
			$html .= '<th scope="col" style="' . $cell( $i ) . 'font-weight:600;color:#50575e;">' . esc_html( $head ) . '</th>';
		}
		$html .= "</tr>\n";
		foreach ( $table['rows'] as $row ) {
			$html .= '<tr>';
			foreach ( $row['cells'] as $i => $text ) {
				$html .= 0 === $i
					? '<th scope="row" style="' . $cell( $i ) . 'font-weight:400;">' . esc_html( $text ) . '</th>'
					: '<td style="' . $cell( $i ) . '">' . esc_html( $text ) . '</td>';
			}
			$html .= "</tr>\n";
		}
		$html = '<table cellpadding="0" cellspacing="0" style="width:100%;border-collapse:collapse;margin:16px 0 12px;">' . "\n" . $html . "</table>\n";
		foreach ( $table['notes'] as $note ) {
			$html .= self::tag( 'p', self::SMALL, esc_html( $note ) );
		}
		return $html;
	}

	/**
	 * The problems in a box each.
	 *
	 * @param array[]     $problems Problems.
	 * @param string|null $more     How many others there are.
	 * @return string
	 */
	private static function problems( array $problems, $more ) {
		$html = '';
		foreach ( $problems as $problem ) {
			$html .= self::tag(
				'div',
				'margin:16px 0 8px;padding:12px;background:#fcf9e8;border:1px solid #dba617;border-radius:4px;',
				'<strong>' . esc_html( $problem['title'] ) . '</strong><br>' . esc_html( $problem['text'] ) . '<br>' . self::link( $problem['link'], self::LINK )
			);
		}
		return null === $more ? $html : $html . self::tag( 'p', self::SMALL, esc_html( $more ) );
	}

	/**
	 * An element with a style. The content is HTML.
	 *
	 * @param string $name  Element.
	 * @param string $style Inline style.
	 * @param string $html  Escaped content.
	 * @return string
	 */
	private static function tag( $name, $style, $html ) {
		return "<{$name} style=\"{$style}\">{$html}</{$name}>\n";
	}

	/**
	 * A link. An address without spaces must not make the email wider than a phone.
	 *
	 * @param array  $link  label, url.
	 * @param string $style Inline style.
	 * @return string
	 */
	private static function link( array $link, $style ) {
		return '<a href="' . esc_url( $link['url'] ) . '" style="' . $style . 'word-break:break-word;overflow-wrap:anywhere;">' . esc_html( $link['label'] ) . '</a>';
	}

	/**
	 * A line as HTML.
	 *
	 * @param array $segments Segments.
	 * @return string
	 */
	private static function segments( array $segments ) {
		$html = '';
		foreach ( $segments as $segment ) {
			$html .= is_array( $segment ) ? self::link( $segment, self::LINK ) : esc_html( $segment );
		}
		return $html;
	}

	/**
	 * A line as text, addresses in brackets behind their words.
	 *
	 * @param array $segments Segments.
	 * @return string
	 */
	private static function plain( array $segments ) {
		$text = '';
		foreach ( $segments as $segment ) {
			$text .= is_array( $segment ) ? $segment['label'] . ' [' . $segment['url'] . ']' : $segment;
		}
		return $text;
	}

	/**
	 * A link on a line of its own.
	 *
	 * @param array $link label, url.
	 * @return string
	 */
	private static function address( array $link ) {
		return $link['label'] . ': ' . $link['url'];
	}

	/**
	 * Where lines start in the site's language.
	 *
	 * @return string
	 */
	private static function start() {
		return is_rtl() ? 'right' : 'left';
	}

	/**
	 * Where lines end.
	 *
	 * @return string
	 */
	private static function end() {
		return is_rtl() ? 'left' : 'right';
	}
}
