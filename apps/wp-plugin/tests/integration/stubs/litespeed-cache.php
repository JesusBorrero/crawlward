<?php
/**
 * LiteSpeed Cache's configuration classes, reduced to what the adapter uses.
 *
 * @package Crawlward
 */

namespace LiteSpeed;

// phpcs:disable Generic.Files.OneObjectStructurePerFile

define( 'LSCWP_V', '7.9.5' );

class Conf {

	/** @var array */
	public static $stored = array( 'cache-exc_useragents' => array() );

	/** @var bool Whether updates are silently refused, as LiteSpeed does on failure. */
	public static $refuses = false;

	public static function cls() {
		return new self();
	}

	public function conf( $id ) {
		return self::$stored[ $id ];
	}

	public function update_confs( $matrix ) {
		if ( ! self::$refuses ) {
			self::$stored = array_merge( self::$stored, $matrix );
		}
	}
}

class Htaccess {

	/** @var bool */
	public static $writable = true;

	public static function cls() {
		return new self();
	}

	public function writable() {
		return self::$writable;
	}
}
