<?php
/**
 * Plain-text body of the 403 (English only: translations are not loaded at plugin-file time).
 *
 * @package Crawlward
 */

namespace Crawlward\Policy;

defined( 'ABSPATH' ) || exit;

/**
 * Pure: no WordPress.
 */
class BlockPage {

	const CATEGORY_SENTENCES = array(
		'training'   => 'this site does not allow AI training crawlers.',
		'ai_search'  => 'this site does not allow AI search crawlers.',
		'user_fetch' => 'this site does not allow AI agents fetching pages for users.',
		'seo_search' => 'this site does not allow search engine crawlers.',
		'ai_other'   => 'this site does not allow this kind of AI crawler.',
		'scraper'    => 'this site does not allow scrapers.',
	);

	/**
	 * The response body.
	 *
	 * @param string $reason    Evaluator reason (spoofed, override or category).
	 * @param string $category  Bot category.
	 * @param string $bot_name  Bot display name.
	 * @param string $site_name Site name (see site_name()).
	 * @param string $home_url  Home URL.
	 * @return string
	 */
	public static function body( $reason, $category, $bot_name, $site_name, $home_url ) {
		if ( Evaluator::SPOOFED === $reason ) {
			$sentence = 'your IP address does not match the crawler you claim to be.';
		} elseif ( Evaluator::OVERRIDE === $reason ) {
			$sentence = 'this site does not allow ' . $bot_name . '.';
		} else {
			$sentence = isset( self::CATEGORY_SENTENCES[ $category ] ) ? self::CATEGORY_SENTENCES[ $category ] : self::CATEGORY_SENTENCES['ai_other'];
		}
		return "403 Forbidden\n\nBlocked by Crawlward on " . $site_name . ': ' . $sentence . "\nQuestions: " . $home_url . "\n";
	}

	/**
	 * Site name for plain text: the decoded blog name, else the home URL's host.
	 *
	 * @param string $blogname Stored blog name (HTML-escaped by WordPress).
	 * @param string $home_url Home URL.
	 * @return string
	 */
	public static function site_name( $blogname, $home_url ) {
		$name = trim( html_entity_decode( (string) $blogname, ENT_QUOTES, 'UTF-8' ) );
		if ( '' !== $name ) {
			return $name;
		}
		$host = parse_url( (string) $home_url, PHP_URL_HOST ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- pure class, no WordPress.
		return is_string( $host ) ? $host : '';
	}
}
