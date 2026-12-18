<?php
/**
 * W3 Total Cache's configuration classes, reduced to what the adapter uses.
 *
 * @package Crawlward
 */

namespace W3TC;

// phpcs:disable Generic.Files.OneObjectStructurePerFile, Universal.Files.SeparateFunctionsFromOO

define( 'W3TC_VERSION', '2.11.1' );

class Config {

	/** @var array Stored configuration. */
	public static $stored = array();

	/** @var string[] Rejected user agents a broken save keeps. */
	public static $sticky = array();

	/** @var array */
	private $data;

	public function __construct() {
		$this->data = self::$stored;
	}

	public function get_array( $key ) {
		return isset( $this->data[ $key ] ) ? (array) $this->data[ $key ] : array();
	}

	public function get_boolean( $key ) {
		return ! empty( $this->data[ $key ] );
	}

	public function set( $key, $value ) {
		$this->data[ $key ] = $value;
	}

	public function save() {
		do_action( 'w3tc_config_save', $this );
		if ( array() !== self::$sticky ) {
			$this->data['pgcache.reject.ua'] = array_values( array_unique( array_merge( (array) $this->data['pgcache.reject.ua'], self::$sticky ) ) );
		}
		self::$stored = $this->data;
	}
}

class Util_Environment_Exceptions extends \Exception {

	public function getCombinedMessage() {
		return "<strong>/.htaccess</strong> could not be written\r\n";
	}
}

class PgCache_Environment {

	/** @var array[] Rejected user agents at each rule generation. */
	public static $rules = array();

	/** @var bool */
	public static $fails = false;

	public function fix_on_wpadmin_request( $config, $force ) {
		if ( self::$fails ) {
			throw new Util_Environment_Exceptions();
		}
		if ( $force ) {
			self::$rules[] = $config->get_array( 'pgcache.reject.ua' );
		}
	}
}
