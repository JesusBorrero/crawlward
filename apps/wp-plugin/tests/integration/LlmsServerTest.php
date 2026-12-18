<?php
/**
 * Serving /llms.txt as a 404 fallback.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration;

use Crawlward\Llms\Content;
use Crawlward\Llms\Server;
use Crawlward\Options;
use WP_UnitTestCase;

class LlmsServerTest extends WP_UnitTestCase {

	/** @var array|null Last response the recorder captured. */
	private $response = null;

	/** @var bool Whether the terminator ran. */
	private $terminated = false;

	public function set_up() {
		parent::set_up();
		$this->set_permalink_structure( '/%postname%/' );
		update_option( 'blogname', 'Example Blog' );
		delete_transient( Content::CACHE );
		self::switch_on( true );
		$this->response   = null;
		$this->terminated = false;
		$this->record( true );
	}

	public function tear_down() {
		Server::reset();
		delete_transient( Content::CACHE );
		parent::tear_down();
	}

	private static function switch_on( $on ) {
		update_option( Options::SETTINGS, array_merge( Options::settings(), array( 'llms_txt' => $on ) ) );
	}

	private function record( $sent ) {
		Server::$responder  = function ( $status, $headers, $body ) use ( $sent ) {
			$this->response = array(
				'status'  => $status,
				'headers' => $headers,
				'body'    => $body,
			);
			return $sent;
		};
		Server::$terminator = function () {
			$this->terminated = true;
		};
	}

	private function publish() {
		return self::factory()->post->create(
			array(
				'post_title'  => 'Rye week',
				'post_status' => 'publish',
			)
		);
	}

	private function serve() {
		$this->go_to( '/llms.txt' );
		Server::maybe_serve();
	}

	public function test_serves() {
		$this->publish();
		$this->serve();
		$this->assertSame( 200, $this->response['status'] );
		$this->assertSame(
			array(
				'Content-Type' => 'text/plain; charset=utf-8',
				'X-Crawlward'  => 'llms',
				'X-Robots-Tag' => 'noindex',
			),
			$this->response['headers']
		);
		$this->assertStringStartsWith( "# Example Blog\n", $this->response['body'] );
		$this->assertStringContainsString( '- [Rye week](', $this->response['body'] );
		$this->assertTrue( $this->terminated );
	}

	public function test_off_does_nothing() {
		$this->publish();
		self::switch_on( false );
		$this->serve();
		$this->assertNull( $this->response );
		$this->assertFalse( $this->terminated );
	}

	public function test_not_404_not_served() {
		$id = $this->publish();
		add_filter(
			'request',
			function () use ( $id ) {
				return array( 'p' => $id );
			}
		);
		$this->serve();
		$this->assertNull( $this->response );
	}

	public function test_mode_blocks() {
		$this->publish();
		update_option( 'blog_public', '0' );
		$this->serve();
		$this->assertNull( $this->response, 'discouraged' );
		update_option( 'blog_public', '1' );
		$this->set_permalink_structure( '' );
		$this->go_to( '/?p=999999' ); // A real 404, so only the mode can stop serving.
		$this->assertTrue( is_404() );
		Server::maybe_serve();
		$this->assertNull( $this->response, 'plain_permalinks' );
		$this->set_permalink_structure( '/%postname%/' );
		$this->serve();
		$this->assertSame( 200, $this->response['status'], 'the same 404 path serves with pretty permalinks' );
	}

	public function test_conflict_blocks() {
		$this->publish();
		LlmsStatusTest::activate_stand_ins();
		update_option( 'rank_math_modules', array( 'llms-txt' ) );
		$this->serve();
		$this->assertTrue( is_404() );
		$this->assertNull( $this->response );
	}

	public function test_empty_content_not_served() {
		$this->serve();
		$this->assertNull( $this->response );
	}

	public function test_responder_false_no_exit() {
		$this->publish();
		$this->record( false );
		$this->serve();
		$this->assertNotNull( $this->response );
		$this->assertFalse( $this->terminated );
	}

	public function test_register_only_for_llms() {
		remove_all_actions( 'template_redirect' );
		Server::register( array( 'REQUEST_URI' => '/about/' ) );
		$this->assertFalse( has_action( 'template_redirect', array( Server::class, 'maybe_serve' ) ) );
		$this->assertFalse( has_action( 'template_redirect', array( Server::class, 'prepare' ) ) );
		Server::register( array( 'REQUEST_URI' => '/llms.txt' ) );
		$this->assertSame( Server::SERVE_PRIORITY, has_action( 'template_redirect', array( Server::class, 'maybe_serve' ) ) );
		$this->assertSame( 1, has_action( 'template_redirect', array( Server::class, 'prepare' ) ) );
	}

	public function test_access_walls_run_first_and_canonical_guessing_is_off() {
		$this->publish();
		$this->go_to( '/llms.txt' );
		remove_all_actions( 'template_redirect' );
		add_action( 'template_redirect', 'redirect_canonical' );
		$walled = null;
		add_action(
			'template_redirect',
			function () use ( &$walled ) {
				$walled = null === $this->response; // A login wall at the default priority sees the request before we answer.
			}
		);
		Server::register( array( 'REQUEST_URI' => '/llms.txt' ) );
		do_action( 'template_redirect' );
		$this->assertTrue( $walled );
		$this->assertFalse( has_action( 'template_redirect', 'redirect_canonical' ) );
		$this->assertSame( 200, $this->response['status'] );
	}

	public function test_boot_wires_flush_hooks() {
		$this->assertSame( 10, has_action( 'transition_post_status', array( Content::class, 'flush_on_status' ) ) );
		$this->assertSame( 10, has_action( 'updated_post_meta', array( Content::class, 'flush_on_meta' ) ) );
	}
}
