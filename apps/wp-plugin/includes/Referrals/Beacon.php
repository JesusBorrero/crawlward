<?php
/**
 * Inline script that tells this site when a visitor arrives from an AI assistant.
 *
 * @package Crawlward
 */

namespace Crawlward\Referrals;

use Crawlward\FailSafe;

defined( 'ABSPATH' ) || exit;

/**
 * Runs in the browser because most visitors get cached pages, which PHP never sees. No cookies, no ids; it sends only
 * the page's own address and the name of the source.
 */
class Beacon {

	/** Id of the script element; Check looks for it in the page. */
	const ID = 'crawlward-beacon';

	/**
	 * Keeps script optimisers from delaying it (they would miss visitors who leave without touching the page):
	 * WP Rocket, LiteSpeed Cache (two), Cloudflare Rocket Loader.
	 */
	const ATTRIBUTES = array(
		'id'               => self::ID,
		'nowprocket'       => true,
		'data-no-optimize' => '1',
		'data-no-defer'    => '1',
		'data-cfasync'     => 'false',
	);

	/**
	 * The script. Stops on reload and back/forward (the referrer stays set) and on links within the site. A known
	 * referrer wins over utm_source. tests/js/beacon.test.js runs exactly this text.
	 */
	const SCRIPT = <<<'JS'
(function(){try{var w=window,p=w.performance,n=p&&p.getEntriesByType&&p.getEntriesByType("navigation")[0],l=location,r=document.referrer,h=r?new URL(r).hostname:"",s=__SOURCES__,f=function(v){v=(v||"").toLowerCase().replace(/^www\./,"");return s.indexOf(v)<0?"":v},q;if(n&&n.type!="navigate"||h==l.hostname)return;q=f(h)||f(new URLSearchParams(l.search).get("utm_source"));if(q)navigator.sendBeacon(__URL__,new URLSearchParams({path:l.pathname+l.search,source:q}))}catch(e){}})()
JS;

	/**
	 * Prints the script (wp_footer).
	 */
	public static function output() {
		echo FailSafe::run( array( __CLASS__, 'html' ), '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by wp_get_inline_script_tag() from fixed text and JSON.
	}

	/**
	 * The script element, or '' when this page must not have it. Reads autoloaded options only.
	 *
	 * @return string
	 */
	public static function html() {
		if ( ! Tracking::enabled() || is_customize_preview() || ( function_exists( 'amp_is_request' ) && amp_is_request() ) ) {
			return '';
		}
		$sources = array();
		foreach ( array_keys( Sources::all() ) as $source ) {
			$source = Sources::normalize( (string) $source );
			if ( '' !== $source ) {
				$sources[] = $source;
			}
		}
		if ( array() === $sources ) {
			return '';
		}
		$script = strtr(
			self::SCRIPT,
			array(
				'__SOURCES__' => self::json( $sources ),
				'__URL__'     => self::json( self::url() ),
			)
		);
		return wp_get_inline_script_tag( $script, self::ATTRIBUTES );
	}

	/**
	 * The endpoint without scheme and host, so a site answering on several hosts calls the one the visitor is on.
	 *
	 * @return string
	 */
	public static function url() {
		return wp_make_link_relative( rest_url( Endpoint::REST_NAMESPACE . Endpoint::ROUTE ) );
	}

	/**
	 * JSON that is safe inside a script element.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function json( $value ) {
		return (string) wp_json_encode( $value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES );
	}
}
