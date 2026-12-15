<?php
/**
 * WP Fastest Cache's exclusion rules, reduced to what the adapter uses. Like the real plugin it does not escape spaces.
 *
 * @package Crawlward
 */

class WpFastestCache {

	/** @var string Folder of the .htaccess, with a trailing slash. */
	public $path;

	/** @var bool Whether a rewrite empties the file. */
	public $breaks = false;

	public function is_subdirectory_install() {
		return true;
	}

	public function getABSPATH() {
		return $this->path;
	}

	public function excludeRules() {
		$out = '';
		foreach ( (array) json_decode( (string) get_option( 'WpFastestCacheExclude' ) ) as $rule ) {
			if ( 'useragent' === $rule->type ) {
				$out .= 'RewriteCond %{HTTP_USER_AGENT} !' . preg_quote( $rule->content, '/' ) . " [NC]\n";
			}
		}
		return "# Start WPFC Exclude\n" . $out . "# End WPFC Exclude\n";
	}

	public function modify_htaccess_for_exclude() {
		$file = $this->path . '.htaccess';
		$text = $this->breaks ? '' : preg_replace( '/\#\s?Start\sWPFC\sExclude[^\#]*\#\s?End\sWPFC\sExclude\s+/', $this->excludeRules(), file_get_contents( $file ) );
		file_put_contents( $file, $text );
	}
}

$GLOBALS['wp_fastest_cache'] = new WpFastestCache();
