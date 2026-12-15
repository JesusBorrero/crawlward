<?php
/**
 * A cache plugin whose list lives in memory.
 *
 * @package Crawlward
 */

namespace Crawlward\Tests\Integration\Stubs;

use Crawlward\Cache\Adapter;
use Crawlward\Cache\AdapterError;

class FakeAdapter implements Adapter {

	/** @var string */
	public $id;

	/** @var string[] The plugin's list. */
	public $tokens;

	/** @var bool */
	public $active = true;

	/** @var string|null */
	public $problem = null;

	/** @var string|null Message of the AdapterError write() throws; null = works. */
	public $fails = null;

	/** @var bool Whether a failing write() still changed the list. */
	public $fails_after_write = false;

	/** @var string[] Tokens the plugin cannot hold. */
	public $refuses = array();

	/** @var int */
	public $writes = 0;

	public function __construct( $id, array $tokens = array() ) {
		$this->id     = $id;
		$this->tokens = $tokens;
	}

	public function id() {
		return $this->id;
	}

	public function name() {
		return 'Fake ' . $this->id;
	}

	public function basename() {
		return $this->id . '/' . $this->id . '.php';
	}

	public function active() {
		return $this->active;
	}

	public function problem() {
		return $this->problem;
	}

	public function accepts( $token ) {
		return ! in_array( $token, $this->refuses, true );
	}

	public function current() {
		return $this->tokens;
	}

	public function write( array $tokens ) {
		if ( null !== $this->fails && ! $this->fails_after_write ) {
			throw new AdapterError( $this->fails ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}
		$this->tokens = $tokens;
		++$this->writes;
		if ( null !== $this->fails ) {
			throw new AdapterError( $this->fails ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}
	}
}
