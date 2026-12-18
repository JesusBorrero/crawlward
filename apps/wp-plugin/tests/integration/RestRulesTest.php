<?php
/**
 * Reading and changing the rules.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

use Crawlward\Llms\Content;
use Crawlward\Options;
use Crawlward\Policy\Policy;
use Crawlward\Policy\Writer;

class RestRulesTest extends RestCase {

	/** The Rules screen's form for a policy. */
	private static function form( array $policy, $enforce, array $changes = array() ) {
		return array_merge(
			array(
				'preset'        => $policy['preset'],
				'categories'    => $policy['categories'],
				'overrides'     => (object) $policy['overrides'],
				'block_spoofed' => $policy['block_spoofed'],
				'enforce'       => $enforce,
			),
			$changes
		);
	}

	private static function stored() {
		return array( get_option( Options::POLICY ), get_option( Options::SETTINGS ) );
	}

	private static function bot( array $data, $id ) {
		return array_column( $data['bots'], null, 'id' )[ $id ];
	}

	/** Refused first, with nothing saved; accepted once confirmed. */
	private function assert_asks( $path, array $body, array $names ) {
		$before   = self::stored();
		$response = $this->post( $path, $body );
		$this->assert_error( 409, 'crawlward_confirm_seo_block', $response );
		$asked = array_column( $response->get_data()['data']['bots'], 'name' );
		sort( $asked );
		$this->assertSame( $names, $asked );
		$this->assertSame( $before, self::stored() );
		$this->assert_error( 409, 'crawlward_confirm_seo_block', $this->post( $path, array( 'confirm_seo_block' => array( 'yandexbot' ) ) + $body ) );
		return $this->ok( 'rules', $this->post( $path, array( 'confirm_seo_block' => array_column( $response->get_data()['data']['bots'], 'id' ) ) + $body ) );
	}

	public function test_new_site() {
		$data = $this->ok( 'rules', $this->get( '/rules' ) );
		$this->assertSame(
			array(
				'on'            => false,
				'dormant_rules' => false,
				'allows_all'    => false,
			),
			$data['enforcement']
		);
		$this->assertFalse( $data['policy_invalid'] );
		$this->assertSame( '{}', wp_json_encode( $data['policy']['overrides'] ) );
		$this->assertCount( count( get_option( Options::REGISTRY_INDEX )['bots'] ) - 1, $data['bots'], 'All but our own test bot.' );
		$this->assertNotContains( 'crawlward-selftest', array_column( $data['bots'], 'id' ), 'Our own test visits are not a bot to decide about.' );
		$this->assertSame(
			array(
				'id'            => 'gptbot',
				'name'          => 'GPTBot',
				'operator_name' => 'OpenAI',
				'category'      => 'training',
				'robots_only'   => false,
				'rule'          => array(
					'action'   => 'block',
					'reason'   => 'category',
					'override' => null,
				),
			),
			self::bot( $data, 'gptbot' )
		);
		$this->assertTrue( self::bot( $data, 'google-extended' )['robots_only'] );
		$this->assertStringContainsString( 'User-agent: GPTBot', $data['robots']['block'] );
	}

	public function test_save_all() {
		$data = $this->ok( 'rules', $this->post( '/rules', self::form( Policy::preset( 'balanced' ), true, array( 'overrides' => array( 'gptbot' => 'allow' ) ) ) ) );
		$this->assertTrue( $data['enforcement']['on'] );
		$this->assertTrue( $data['policy']['customized'] );
		$this->assertSame( 'balanced', $data['policy']['preset'] );
		$this->assertSame(
			array(
				'action'   => 'allow',
				'reason'   => 'allowed',
				'override' => 'allow',
			),
			self::bot( $data, 'gptbot' )['rule']
		);
		$this->assertSame( array( 'gptbot' => 'allow' ), get_option( Options::POLICY )['overrides'] );
	}

	public function test_strict_with_one_change_stays_strict() {
		$this->ok( 'rules', $this->post( '/rules/preset', array( 'preset' => 'balanced' ) ) );
		$strict = Policy::preset( 'strict' );
		$policy = $this->ok( 'rules', $this->post( '/rules', self::form( $strict, true, array( 'overrides' => array( 'gptbot' => 'allow' ) ) ) ) )['policy'];
		$this->assertSame( array( 'strict', true ), array( $policy['preset'], $policy['customized'] ) );
		$policy = $this->ok( 'rules', $this->post( '/rules', self::form( $strict, true ) ) )['policy'];
		$this->assertSame( array( 'strict', false ), array( $policy['preset'], $policy['customized'] ) );
	}

	public function test_invalid_bodies_change_nothing() {
		$before = self::stored();
		foreach ( array(
			'/rules'             => array( 'enforce' => true ),
			'/rules/preset'      => array( 'preset' => 'none' ),
			'/rules/bots/gptbot' => array( 'action' => 'charge' ),
			'/rules/enforcement' => array( 'on' => 'yes' ),
		) as $path => $body ) {
			$this->assert_error( 400, 'crawlward_invalid_input', $this->post( $path, $body ) );
		}
		$this->assertSame( $before, self::stored() );
	}

	public function test_preset_clears_exceptions_and_turns_on() {
		Writer::save( array_merge( Policy::preset( 'balanced' ), array( 'overrides' => array( 'gptbot' => 'allow' ) ) ), false, array() );
		$data = $this->ok( 'rules', $this->post( '/rules/preset', array( 'preset' => 'strict' ) ) );
		$this->assertTrue( $data['enforcement']['on'] );
		$this->assertSame( Policy::preset( 'strict' ), get_option( Options::POLICY ) );
	}

	public function test_says_whether_the_training_signal_is_sent() {
		foreach ( array(
			'balanced' => true,
			'open'     => false,
		) as $preset => $sent ) {
			$data = $this->ok( 'rules', $this->post( '/rules/preset', array( 'preset' => $preset ) ) );
			$this->assertSame( $sent, $data['robots']['training_signal'], $preset );
		}
	}

	public function test_one_bot_while_on() {
		Writer::save( Policy::preset( 'open' ), true, array() );
		$data = $this->ok( 'rules', $this->post( '/rules/bots/ccbot', array( 'action' => 'block' ) ) );
		$this->assertSame( 'override', self::bot( $data, 'ccbot' )['rule']['reason'] );
		$this->assertTrue( $data['policy']['customized'] );
		$data = $this->ok( 'rules', $this->post( '/rules/bots/ccbot', array( 'action' => 'allow' ) ) );
		$this->assertSame( 'allow', self::bot( $data, 'ccbot' )['rule']['override'] );
		$data = $this->ok( 'rules', $this->post( '/rules/bots/ccbot', array( 'action' => null ) ) );
		$this->assertNull( self::bot( $data, 'ccbot' )['rule']['override'] );
		$this->assertFalse( $data['policy']['customized'] );
	}

	private static function blocked( array $data ) {
		$ids = array();
		foreach ( $data['bots'] as $bot ) {
			if ( 'block' === $bot['rule']['action'] ) {
				$ids[] = $bot['id'];
			}
		}
		return $ids;
	}

	public function test_one_bot_while_watching_blocks_only_it_on_a_new_site() {
		$data = $this->ok( 'rules', $this->post( '/rules/bots/perplexitybot', array( 'action' => 'block' ) ) );
		$this->assertTrue( $data['enforcement']['on'] );
		$this->assertSame( array( 'perplexitybot' ), self::blocked( $data ) );
	}

	public function test_one_bot_while_watching_brings_back_chosen_rules() {
		$this->post( '/rules/preset', array( 'preset' => 'balanced' ) );
		$data = $this->ok( 'rules', $this->post( '/rules/enforcement', array( 'on' => false ) ) );
		$this->assertTrue( $data['enforcement']['dormant_rules'] );
		$data = $this->ok( 'rules', $this->post( '/rules/bots/perplexitybot', array( 'action' => 'block' ) ) );
		$this->assertContains( 'perplexitybot', self::blocked( $data ) );
		$this->assertContains( 'gptbot', self::blocked( $data ) );
	}

	public function test_allow_while_watching_409() {
		$before = self::stored();
		foreach ( array( 'allow', null ) as $action ) {
			$this->assert_error( 409, 'crawlward_not_blocking', $this->post( '/rules/bots/gptbot', array( 'action' => $action ) ) );
		}
		$this->assertSame( $before, self::stored() );
	}

	public function test_unknown_bot() {
		$this->assert_error( 404, 'crawlward_unknown_bot', $this->post( '/rules/bots/nobody', array( 'action' => 'block' ) ) );
		$form = self::form( Policy::preset( 'open' ), true, array( 'overrides' => array( 'nobody' => 'block' ) ) );
		$this->assert_error( 400, 'crawlward_unknown_bot', $this->post( '/rules', $form ) );

		Writer::save( array_merge( Policy::preset( 'open' ), array( 'overrides' => array( 'nobody' => 'block' ) ) ), true, array() );
		$this->ok( 'rules', $this->post( '/rules', $form ) );
		$data = $this->ok( 'rules', $this->post( '/rules/bots/nobody', array( 'action' => null ) ) );
		$this->assertSame( array(), (array) $data['policy']['overrides'] );
	}

	public function test_search_engines_by_category() {
		$policy                             = Policy::preset( 'balanced' );
		$policy['categories']['seo_search'] = 'block';
		$data                               = $this->assert_asks( '/rules', self::form( $policy, true ), array( 'Applebot', 'Bingbot', 'DuckDuckBot', 'Googlebot' ) );
		$this->assertTrue( $data['policy']['allow_seo_block'] );
		$this->assertSame( 'block', self::bot( $data, 'googlebot' )['rule']['action'] );
	}

	public function test_search_engines_one_bot() {
		Writer::save( Policy::preset( 'open' ), true, array() );
		$this->assert_asks( '/rules/bots/googlebot', array( 'action' => 'block' ), array( 'Googlebot' ) );
		$this->ok( 'rules', $this->post( '/rules/bots/ccbot', array( 'action' => 'block' ) ) );
	}

	public function test_search_engines_on_resume_and_with_dormant_rules() {
		Writer::save( array_merge( Policy::preset( 'open' ), array( 'overrides' => array( 'googlebot' => 'block' ) ) ), true, array( 'googlebot' ) );
		$this->ok( 'rules', $this->post( '/rules/enforcement', array( 'on' => false ) ) );
		$this->assert_asks( '/rules/enforcement', array( 'on' => true ), array( 'Googlebot' ) );
		$this->ok( 'rules', $this->post( '/rules/enforcement', array( 'on' => false ) ) );
		$this->assert_asks( '/rules/bots/ccbot', array( 'action' => 'block' ), array( 'Googlebot' ) );
	}

	public function test_pause_and_resume_keep_rules() {
		Writer::save( array_merge( Policy::preset( 'strict' ), array( 'overrides' => array( 'gptbot' => 'allow' ) ) ), true, array() );
		$policy = get_option( Options::POLICY );
		$this->assertFalse( $this->ok( 'rules', $this->post( '/rules/enforcement', array( 'on' => false ) ) )['enforcement']['on'] );
		$this->assertSame( $policy, get_option( Options::POLICY ) );
		$this->assertTrue( $this->ok( 'rules', $this->post( '/rules/enforcement', array( 'on' => true ) ) )['enforcement']['on'] );
		$this->assertSame( $policy, get_option( Options::POLICY ) );
	}

	public function test_invalid_stored_policy() {
		update_option( Options::POLICY, array( 'schema_version' => 2 ) );
		$this->settings( array( 'enforce' => true ) );
		$data = $this->ok( 'rules', $this->get( '/rules' ) );
		$this->assertTrue( $data['policy_invalid'] );
		$this->assertSame( 'open', $data['policy']['preset'] );

		$this->ok( 'rules', $this->post( '/rules/enforcement', array( 'on' => false ) ) );
		$this->assertSame( array( 'schema_version' => 2 ), get_option( Options::POLICY ), 'Pausing does not touch the rules.' );
		$this->assert_error( 409, 'crawlward_invalid_policy', $this->post( '/rules/enforcement', array( 'on' => true ) ) );
		$this->assertFalse( Options::enforcing( Options::settings() ) );
		$this->assertFalse( $this->ok( 'rules', $this->post( '/rules/preset', array( 'preset' => 'balanced' ) ) )['policy_invalid'] );
	}

	public function test_stored_charge_reads_as_allow() {
		$policy                           = Policy::preset( 'balanced' );
		$policy['customized']             = true;
		$policy['categories']['training'] = 'charge';
		$policy['overrides']['ccbot']     = 'charge';
		update_option( Options::POLICY, $policy );
		$data = $this->ok( 'rules', $this->get( '/rules' ) );
		$this->assertSame( 'allow', $data['policy']['categories']['training'] );
		$this->assertSame( 'allow', self::bot( $data, 'ccbot' )['rule']['override'] );
	}

	public function test_not_saved() {
		add_filter(
			'pre_update_option_' . Options::POLICY,
			function ( $value, $old ) {
				return $old;
			},
			10,
			2
		);
		$this->assert_error( 500, 'crawlward_not_saved', $this->post( '/rules/preset', array( 'preset' => 'strict' ) ) );
		$this->assertFalse( Options::enforcing( Options::settings() ) );
	}

	public function test_shared_robots_token_is_a_list() {
		$index                                    = get_option( Options::REGISTRY_INDEX );
		$index['bots']['ccbot']['robots']         = array( 'Shared' );
		$index['bots']['perplexitybot']['robots'] = array( 'Shared' );
		update_option( Options::REGISTRY_INDEX, $index );
		$conflicts = $this->ok( 'rules', $this->get( '/rules' ) )['robots']['conflicts'];
		$this->assertContains(
			array(
				'token'   => 'Shared',
				'blocked' => array(
					array(
						'id'   => 'ccbot',
						'name' => 'CCBot',
					),
				),
				'allowed' => array(
					array(
						'id'   => 'perplexitybot',
						'name' => 'PerplexityBot',
					),
				),
			),
			$conflicts
		);
	}

	public function test_answers_without_registry_data() {
		delete_option( Options::REGISTRY_INDEX );
		$this->assertSame( array(), $this->ok( 'rules', $this->get( '/rules' ) )['bots'] );
	}

	public function test_answers_without_tables() {
		Writer::save( Policy::preset( 'balanced' ), true, array() );
		delete_transient( Content::CACHE );
		$repair = array_map( array( $this, 'break_table' ), array( 'events', 'daily_bot', 'daily_page', 'daily_referral' ) );
		$read   = $this->get( '/rules' );
		$pause  = $this->post( '/rules/enforcement', array( 'on' => false ) );
		array_map( 'call_user_func', array_reverse( $repair ) );
		$this->assertNull( $this->ok( 'rules', $read )['llms']['preview'] );
		$this->assertFalse( $this->ok( 'rules', $pause )['enforcement']['on'] );
	}

	public function test_preview_hides_private_posts() {
		global $wpdb;
		$this->set_permalink_structure( '/%postname%/' );
		foreach ( array(
			'open-post'    => 'publish',
			'private-post' => 'private',
			'draft-post'   => 'draft',
		) as $slug => $status ) {
			self::factory()->post->create(
				array(
					'post_name'   => $slug,
					'post_title'  => $slug,
					'post_status' => $status,
				)
			);
			$wpdb->insert(
				$this->table( 'daily_page' ),
				array(
					'day'       => gmdate( 'Y-m-d' ),
					'path_hash' => md5( "/$slug/", true ),
					'path'      => "/$slug/",
					'category'  => 'training',
					'crawls'    => 50,
				)
			);
		}
		delete_transient( Content::CACHE );
		$preview = $this->ok( 'rules', $this->get( '/rules' ) )['llms']['preview'];
		$this->assertStringContainsString( 'open-post', $preview );
		$this->assertStringNotContainsString( 'private-post', $preview );
		$this->assertStringNotContainsString( 'draft-post', $preview );
	}

	public function test_confirming_one_search_engine_does_not_cover_others() {
		Writer::save( Policy::preset( 'open' ), true, array() );
		$block = array( 'action' => 'block' );
		$this->assert_error( 409, 'crawlward_confirm_seo_block', $this->post( '/rules/bots/bingbot', $block ) );

		// Meanwhile, in another tab: saved without a question, because blocking is off.
		$policy                             = Policy::preset( 'open' );
		$policy['categories']['seo_search'] = 'block';
		$this->ok( 'rules', $this->post( '/rules', self::form( $policy, false ) ) );

		$before   = self::stored();
		$response = $this->post( '/rules/bots/bingbot', $block + array( 'confirm_seo_block' => array( 'bingbot' ) ) );
		$this->assert_error( 409, 'crawlward_confirm_seo_block', $response );
		$this->assertCount( 4, $response->get_data()['data']['bots'], 'The question lists all of them.' );
		$this->assertSame( $before, self::stored() );
	}

	/** @dataProvider damages */
	public function test_damaged_bot_list( callable $damage ) {
		update_option( Options::REGISTRY_INDEX, $damage( get_option( Options::REGISTRY_INDEX ) ) );
		foreach ( array( 'overview', 'operators', 'bots', 'pages', 'rules', 'health' ) as $screen ) {
			$this->ok( $screen, $this->get( '/' . $screen ) );
		}
		$this->ok( 'bot', $this->get( '/bots/ccbot' ) );
		$this->assertSame( 200, $this->get( '/export/bots' )->get_status() );
		$data = $this->ok( 'rules', $this->post( '/rules/preset', array( 'preset' => 'strict' ) ) );
		$this->assertTrue( $data['enforcement']['on'] );
		$this->assertContains( 'ccbot', array_column( $data['bots'], 'id' ) );
	}

	public static function damages() {
		$set   = function ( $key, $value ) {
			return array(
				function ( $index ) use ( $key, $value ) {
					$index['bots']['gptbot'][ $key ] = $value;
					return $index;
				},
			);
		};
		$whole = function ( $part, $id, $value ) {
			return array(
				function ( $index ) use ( $part, $id, $value ) {
					$index[ $part ][ $id ] = $value;
					return $index;
				},
			);
		};
		return array(
			'bot is text'            => $whole( 'bots', 'gptbot', 'x' ),
			'name is a list'         => $set( 'name', array( 'x' ) ),
			'operator is a list'     => $set( 'operator', array( 'x' ) ),
			'category is a list'     => $set( 'category', array( 'x' ) ),
			'link is a list'         => $set( 'docs_url', array( 'x' ) ),
			'company is text'        => $whole( 'operators', 'openai', 'x' ),
			'company name is a list' => $whole( 'operators', 'openai', array( 'name' => array( 'x' ) ) ),
		);
	}

	public function test_bot_list_is_text() {
		update_option( Options::REGISTRY_INDEX, 'x' );
		foreach ( array( 'overview', 'operators', 'bots', 'pages', 'rules', 'health' ) as $screen ) {
			$this->ok( $screen, $this->get( '/' . $screen ) );
		}
	}

	public function test_search_block_survives_saving_without_bot_list() {
		Writer::save( array_merge( Policy::preset( 'open' ), array( 'overrides' => array( 'bingbot' => 'block' ) ) ), true, array( 'bingbot' ) );
		$index = get_option( Options::REGISTRY_INDEX );
		delete_option( Options::REGISTRY_INDEX );
		$this->ok( 'rules', $this->post( '/rules/enforcement', array( 'on' => true ) ) );
		update_option( Options::REGISTRY_INDEX, $index );
		$this->assertSame( 'block', self::bot( $this->ok( 'rules', $this->get( '/rules' ) ), 'bingbot' )['rule']['action'] );
	}

	/** @dataProvider changes_saved */
	public function test_saved_but_the_answer_fails( $path, array $body, $read ) {
		$stored = function () {
			return array( self::stored(), get_option( Options::ONBOARDING ) );
		};
		$before = $stored();
		add_filter(
			'pre_option_' . $read,
			function () {
				throw new \RuntimeException( 'tests' );
			}
		);
		$answer = $this->post( $path, $body );
		remove_all_filters( 'pre_option_' . $read );
		$this->assert_error( 500, 'crawlward_saved', $answer );
		$this->assertNotSame( $before, $stored() );
	}

	public static function changes_saved() {
		return array(
			'preset'    => array( '/rules/preset', array( 'preset' => 'strict' ), 'blog_public' ),
			'pause'     => array( '/rules/enforcement', array( 'on' => false ), 'blog_public' ),
			'settings'  => array( '/settings', array( 'retention_days' => 60 ), 'crawlward_selftest' ),
			'first run' => array( '/onboarding', array( 'completed' => true ), 'crawlward_selftest' ),
		);
	}

	public function test_nothing_saved_is_not_reported_as_saved() {
		add_filter(
			'pre_option_blog_public',
			function () {
				throw new \RuntimeException( 'tests' );
			}
		);
		$answer = $this->get( '/rules' );
		remove_all_filters( 'pre_option_blog_public' );
		$this->assert_error( 500, 'crawlward_internal', $answer );
	}
}
