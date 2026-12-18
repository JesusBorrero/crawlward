<?php
/**
 * Rules routes.
 *
 * @package Crawlward
 */

namespace Crawlward\Rest;

use Crawlward\Data\Repository;
use Crawlward\Llms\Content;
use Crawlward\Llms\Status;
use Crawlward\Options;
use Crawlward\Policy\Policy;
use Crawlward\Policy\Robots;
use Crawlward\Policy\Writer;
use Crawlward\Referrals\Suggestion;
use Crawlward\Registry\Index;

defined( 'ABSPATH' ) || exit;

/**
 * Must keep working when our database tables do not: that is when someone needs to pause blocking.
 */
class Rules {

	/**
	 * Registers the routes.
	 */
	public static function register() {
		Api::route( '/rules', \WP_REST_Server::READABLE, array( __CLASS__, 'response' ) );
		Api::route( '/rules', \WP_REST_Server::EDITABLE, array( __CLASS__, 'save' ) );
		Api::route( '/rules/preset', \WP_REST_Server::EDITABLE, array( __CLASS__, 'preset' ) );
		Api::route( '/rules/enforcement', \WP_REST_Server::EDITABLE, array( __CLASS__, 'enforcement' ) );
		Api::route( '/rules/bots/(?P<id>[a-z0-9-]+)', \WP_REST_Server::EDITABLE, array( __CLASS__, 'bot' ) );
	}

	/**
	 * The Rules screen.
	 *
	 * @return array
	 */
	public static function response() {
		$stored  = get_option( Options::POLICY );
		$policy  = Policy::effective( $stored );
		$catalog = new Catalog( Index::read(), $policy );
		$bots    = array();
		foreach ( $catalog->bots() as $id => $bot ) {
			$bots[] = array(
				'id'            => $bot['id'],
				'name'          => $bot['name'],
				'operator_name' => $bot['operator_name'],
				'category'      => $bot['category'],
				'robots_only'   => $bot['robots_only'],
				'rule'          => $catalog->rule( $id, $bot['category'] ),
			);
		}
		return array(
			'enforcement'    => Writer::enforcement(),
			'policy'         => Writer::present( $policy ),
			'policy_invalid' => ! Policy::is_valid( $stored ),
			'presets'        => Settings::presets(),
			'bots'           => $bots,
			'robots'         => self::robots( $catalog ),
			'llms'           => Status::get() + array( 'preview' => self::preview() ),
		);
	}

	/**
	 * Saves the whole screen.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array|\WP_Error
	 */
	public static function save( $request ) {
		$body = Input::body( 'rules-save', $request->get_json_params() );
		if ( null === $body ) {
			return Api::invalid_input();
		}
		$policy = self::policy();
		foreach ( array_keys( $body['overrides'] ) as $bot_id ) {
			if ( ! self::known( $bot_id, $policy ) ) {
				return self::unknown_bot( 400 );
			}
		}
		foreach ( array( 'preset', 'categories', 'overrides', 'block_spoofed' ) as $part ) {
			$policy[ $part ] = $body[ $part ];
		}
		return self::write( $policy, $body['enforce'], $body );
	}

	/**
	 * Replaces all rules with a preset, per-bot exceptions included, and turns blocking on.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array|\WP_Error
	 */
	public static function preset( $request ) {
		$body = Input::body( 'preset', $request->get_json_params() );
		return null === $body ? Api::invalid_input() : self::write( Policy::preset( $body['preset'] ), true, $body );
	}

	/**
	 * Sets or removes one bot's exception. While only watching, blocking a bot turns blocking on, starting from the
	 * rules Suggestion::base() picks.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array|\WP_Error
	 */
	public static function bot( $request ) {
		$body = Input::body( 'bot-rule', $request->get_json_params() );
		if ( null === $body ) {
			return Api::invalid_input();
		}
		$bot_id = $request->get_url_params()['id'];
		$policy = self::policy();
		if ( ! self::known( $bot_id, $policy ) ) {
			return self::unknown_bot( 404 );
		}
		$settings = Options::settings();
		if ( ! Options::enforcing( $settings ) ) {
			if ( 'block' !== $body['action'] ) {
				return Api::error( 'crawlward_not_blocking', __( 'Blocking is switched off, so no bot is being blocked.', 'crawlward' ), 409 );
			}
			return self::write( Suggestion::policy( get_option( Options::POLICY ), false, array( $bot_id ), Options::flag( $settings, 'rules_confirmed' ) ), true, $body );
		}
		if ( null === $body['action'] ) {
			unset( $policy['overrides'][ $bot_id ] );
		} else {
			$policy['overrides'][ $bot_id ] = $body['action'];
		}
		return self::write( $policy, true, $body );
	}

	/**
	 * Pauses or resumes blocking; the rules stay.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array|\WP_Error
	 */
	public static function enforcement( $request ) {
		$body = Input::body( 'enforcement', $request->get_json_params() );
		if ( null === $body ) {
			return Api::invalid_input();
		}
		if ( ! $body['on'] ) {
			return self::answer( Writer::pause() );
		}
		if ( ! Policy::is_valid( get_option( Options::POLICY ) ) ) {
			return Api::error( 'crawlward_invalid_policy', __( 'The saved rules are damaged. Choose a preset or save your rules again.', 'crawlward' ), 409 );
		}
		return self::write( self::policy(), true, $body );
	}

	/**
	 * Saves and answers with the new state.
	 *
	 * @param array $policy Policy.
	 * @param bool  $on     Whether blocking is to be on.
	 * @param array $body   Valid request body.
	 * @return array|\WP_Error
	 */
	private static function write( array $policy, $on, array $body ) {
		return self::answer( Writer::save( $policy, $on, isset( $body['confirm_seo_block'] ) ? $body['confirm_seo_block'] : array() ) );
	}

	/**
	 * The new state after a change, or why it was not made.
	 *
	 * @param true|\WP_Error $saved Outcome.
	 * @return array|\WP_Error
	 */
	private static function answer( $saved ) {
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		Api::saved();
		return self::response();
	}

	/**
	 * Robots.txt state with bot names; a list, because PHP would turn a numeric token into a number.
	 *
	 * @param Catalog $catalog Catalog.
	 * @return array
	 */
	public static function robots( Catalog $catalog ) {
		$status    = Robots::status();
		$conflicts = array();
		foreach ( $status['conflicts'] as $token => $bots ) {
			$conflicts[] = array(
				'token'   => (string) $token,
				'blocked' => $catalog->refs( $bots['blocked'] ),
				'allowed' => $catalog->refs( $bots['allowed'] ),
			);
		}
		return array(
			'mode'            => $status['mode'],
			'block'           => $status['block'],
			'training_signal' => $status['training_signal'],
			'conflicts'       => $conflicts,
		);
	}

	/**
	 * The llms.txt text, or null when the visit data it is ordered by could not be read.
	 *
	 * @return string|null
	 */
	private static function preview() {
		Repository::forget_failures();
		$text = Content::get();
		return Repository::failed() ? null : $text;
	}

	/**
	 * The policy in force.
	 *
	 * @return array
	 */
	private static function policy() {
		return Policy::effective( get_option( Options::POLICY ) );
	}

	/**
	 * Whether an exception for this bot makes sense: the registry has it, or had it when the exception was saved.
	 *
	 * @param string $bot_id Bot id.
	 * @param array  $policy Policy in force.
	 * @return bool
	 */
	private static function known( $bot_id, array $policy ) {
		$index = Index::read();
		return isset( $index['bots'][ $bot_id ] ) || isset( $policy['overrides'][ $bot_id ] );
	}

	/**
	 * The answer for a bot nobody knows.
	 *
	 * @param int $status HTTP status.
	 * @return \WP_Error
	 */
	private static function unknown_bot( $status ) {
		return Api::error( 'crawlward_unknown_bot', __( 'Crawlward does not know this bot.', 'crawlward' ), $status );
	}
}
