<?php
/**
 * The site's problems in the words of the Overview.
 *
 * @package Crawlward
 */

namespace Crawlward\Email;

use Crawlward\Admin\Page;

defined( 'ABSPATH' ) || exit;

/**
 * The screens word the same problems in admin/src/logic/warnings.ts; a test compares the titles. An email can't repair
 * anything, so every problem has a link to the tab that can. Technical reasons stay on Health.
 */
class Words {

	/** Not worth an email: three are only on Health, and scheduled tasks do run if this email is sent. */
	const LEFT_OUT = array( 'counting_unconfirmed', 'cache_error', 'llms', 'cron' );

	/** The most serious first, as on the Overview; the others follow in the order they come. */
	const ORDER = array( 'database', 'registry_missing', 'policy_invalid', 'cache_cached', 'counting_broken', 'only_fakes', 'proxy' );

	/**
	 * The problems worth telling, most serious first.
	 *
	 * @param array[] $warnings Warnings::current().
	 * @return array[] code, title, text, link (label, url).
	 */
	public static function problems( array $warnings ) {
		$problems = array();
		foreach ( $warnings as $warning ) {
			$problem = in_array( $warning['code'], self::LEFT_OUT, true ) ? null : self::problem( $warning['code'], (array) $warning['data'] );
			if ( null !== $problem ) {
				$problems[ $warning['code'] ] = array(
					'code'  => $warning['code'],
					'title' => $problem[0],
					'text'  => $problem[1],
					'link'  => array(
						'label' => $problem[2],
						'url'   => Page::url( array( 'tab' => $problem[3] ) ),
					),
				);
			}
		}
		$first = array_intersect_key( array_flip( self::ORDER ), $problems );
		return array_values( array_replace( $first, $problems ) );
	}

	/**
	 * One problem, or null for a code without words.
	 *
	 * @param string $code Code.
	 * @param array  $data Its details.
	 * @return string[]|null Title, text, link label, tab.
	 */
	private static function problem( $code, array $data ) {
		$health = __( 'See Health', 'crawlward' );
		switch ( $code ) {
			case 'database':
				return array(
					__( 'Visit data could not be read', 'crawlward' ),
					__( 'Deactivate and activate Crawlward; your data is kept. If it stays, ask your host.', 'crawlward' ),
					$health,
					'health',
				);
			case 'registry_missing':
				return array(
					__( 'There is no usable bot list, so no bot is recognised', 'crawlward' ),
					__( 'Open Crawlward; that usually repairs it.', 'crawlward' ),
					$health,
					'health',
				);
			case 'policy_invalid':
				return array(
					__( 'Your rules are damaged, so nothing is blocked', 'crawlward' ),
					__( 'Choose a starting point and save it again.', 'crawlward' ),
					__( 'Open Rules', 'crawlward' ),
					'rules',
				);
			case 'cache_cached':
				return array(
					__( 'Some bot visits are hidden from us', 'crawlward' ),
					__( 'Cached pages are answered before we see the bot.', 'crawlward' ) . ' ' . self::cached( self::plugins( $data ), self::part( $data, 'hosts' ) ),
					$health,
					'health',
				);
			case 'counting_broken':
				return array(
					__( 'Visitors from AI companies are not being counted', 'crawlward' ),
					self::counting( isset( $data['result'] ) ? $data['result'] : null ),
					$health,
					'health',
				);
			case 'only_fakes':
				return array(
					__( 'Every checked bot looks fake', 'crawlward' ),
					__( "Most likely your site sees a proxy's address, not the bot's.", 'crawlward' ),
					__( 'Check visitor addresses', 'crawlward' ),
					'health',
				);
			case 'proxy':
				$text = __( "So we can't confirm genuine bots.", 'crawlward' );
				if ( isset( $data['suggested_header'] ) ) {
					/* translators: %s: name of an HTTP header */
					$text .= ' ' . sprintf( __( 'Your host seems to pass the real address in %s.', 'crawlward' ), $data['suggested_header'] );
				}
				return array( __( "Many visits come through a proxy we don't know", 'crawlward' ), $text, __( 'Choose where addresses come from', 'crawlward' ), 'health' );
			case 'cache_plugin':
				$plugins = self::plugins( $data );
				$waiting = implode( ', ', array_column( self::part( $data, 'pending' ), 'name' ) );
				if ( '' === $plugins && '' !== $waiting ) {
					return array(
						/* translators: %s: name of a cache plugin */
						sprintf( __( '%s needs one more step', 'crawlward' ), $waiting ),
						__( "Open any page of your site's admin as an administrator to finish setting it up.", 'crawlward' ),
						$health,
						'health',
					);
				}
				return array(
					/* translators: %s: name of a cache plugin */
					sprintf( __( '%s could not be configured', 'crawlward' ), '' === $plugins ? __( 'Your cache plugin', 'crawlward' ) : $plugins ),
					__( 'Some bot visits may stay hidden.', 'crawlward' ),
					$health,
					'health',
				);
			case 'robots_file':
				return array(
					__( 'A robots.txt file on your server replaces ours', 'crawlward' ),
					__( 'Blocked bots are still turned away when they visit. To tell them beforehand, add our lines to that file.', 'crawlward' ),
					__( 'Copy the lines', 'crawlward' ),
					'rules',
				);
			case 'robots_not_root':
				return array(
					__( 'robots.txt only works at the root of your domain', 'crawlward' ),
					__( 'Blocked bots are still turned away when they visit. To tell them beforehand, add our lines to the robots.txt there.', 'crawlward' ),
					__( 'Copy the lines', 'crawlward' ),
					'rules',
				);
			case 'registry_install':
				return array( __( 'The bot list could not be installed', 'crawlward' ), __( 'An older list is used.', 'crawlward' ), $health, 'health' );
			case 'registry_signature':
				return array( __( 'The latest bot list failed its signature check', 'crawlward' ), __( 'The old one is still used.', 'crawlward' ), $health, 'health' );
			case 'registry_stale':
				return array( __( 'The bot list has not been updated for a while', 'crawlward' ), __( 'New bots are missed.', 'crawlward' ), $health, 'health' );
			default:
				return null;
		}
	}

	/**
	 * What to do about cached bot visits, depending on what keeps the copies.
	 *
	 * @param string   $plugins Names of cache plugins we can set up.
	 * @param string[] $hosts   Hosts that keep copies.
	 * @return string
	 */
	private static function cached( $plugins, array $hosts ) {
		if ( '' !== $plugins ) {
			/* translators: %s: name of a cache plugin */
			return sprintf( __( '%s can let AI bots through to us. Readers and search engines keep the fast pages.', 'crawlward' ), $plugins );
		}
		if ( array() === $hosts ) {
			return __( 'The numbers are lower than reality.', 'crawlward' );
		}
		$names = array(
			'cloudways'  => 'Cloudways',
			'kinsta'     => 'Kinsta',
			'siteground' => 'SiteGround',
			'wp_engine'  => 'WP Engine',
		);
		$text  = array();
		foreach ( $hosts as $host ) {
			$text[] = 'cloudflare' === $host
				? __( 'Cloudflare keeps copies of your pages. Add a cache rule there that skips the cache for AI bots.', 'crawlward' )
				/* translators: %s: name of a hosting company */
				: sprintf( __( 'Your host, %s, keeps copies of your pages. Ask its support to exclude AI bots from the page cache.', 'crawlward' ), isset( $names[ $host ] ) ? $names[ $host ] : $host );
		}
		return implode( ' ', $text );
	}

	/**
	 * Why visitors are not counted.
	 *
	 * @param string|null $result Result of the last check.
	 * @return string
	 */
	private static function counting( $result ) {
		if ( 'no_script' === $result ) {
			return __( 'Your theme does not load our counting script.', 'crawlward' );
		}
		if ( 'endpoint_blocked' === $result ) {
			return __( 'Something on your site, often a security plugin, closes the address our script reports to.', 'crawlward' );
		}
		return __( 'Our last test of the counting failed.', 'crawlward' );
	}

	/**
	 * The names of the plugins a problem is about.
	 *
	 * @param array $data Details.
	 * @return string
	 */
	private static function plugins( array $data ) {
		return implode( ', ', array_column( self::part( $data, 'plugins' ), 'name' ) );
	}

	/**
	 * A list from the details.
	 *
	 * @param array  $data Details.
	 * @param string $key  Key.
	 * @return array
	 */
	private static function part( array $data, $key ) {
		return isset( $data[ $key ] ) ? (array) $data[ $key ] : array();
	}
}
