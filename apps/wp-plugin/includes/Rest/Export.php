<?php
/**
 * CSV download route.
 *
 * @package Crawlward
 */

namespace Crawlward\Rest;

use Crawlward\Data\Csv;
use Crawlward\Data\Days;
use Crawlward\Data\Rollup;

defined( 'ABSPATH' ) || exit;

/**
 * The REST server only sends JSON, so the finished file waits here until rest_pre_serve_request.
 */
class Export {

	const TYPE = 'text/csv; charset=utf-8';

	/**
	 * File to send with the current answer.
	 *
	 * @var resource|null
	 */
	private static $file = null;

	/**
	 * Registers the route.
	 */
	public static function register() {
		Api::route( '/export/(?P<file>bots|pages|visitors)', \WP_REST_Server::READABLE, array( __CLASS__, 'file' ), true );
		add_filter( 'rest_pre_serve_request', array( __CLASS__, 'serve' ), 10, 3 );
	}

	/**
	 * Builds the file. Without dates it covers everything stored.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function file( $request ) {
		self::$file = null;
		$name       = strtolower( $request->get_url_params()['file'] ); // WordPress matches routes in any case.
		$days       = array();
		foreach ( array( 'from', 'to' ) as $key ) {
			$value        = $request->get_param( $key );
			$days[ $key ] = Input::day( $value );
			if ( null !== $value && null === $days[ $key ] ) {
				return Api::invalid_input();
			}
		}
		Rollup::refresh( Api::now() );
		$to = null === $days['to'] ? Days::today( Api::now(), wp_timezone() ) : $days['to'];
		if ( null === $days['from'] ) {
			$first = Csv::first_day( $name );
			$from  = null === $first ? $to : min( $first, $to );
		} else {
			$from = $days['from'];
		}
		if ( $from > $to ) {
			return Api::invalid_input();
		}
		self::$file = Csv::build( $name, $from, $to );
		return new \WP_REST_Response(
			null,
			200,
			array(
				'Content-Type'        => self::TYPE,
				'Content-Disposition' => sprintf( 'attachment; filename="crawlward-%s-%s-%s.csv"', $name, $from, $to ),
			)
		);
	}

	/**
	 * Sends the file instead of JSON (rest_pre_serve_request). The status and headers are already sent.
	 *
	 * @param bool              $served  Whether something else has answered.
	 * @param \WP_HTTP_Response $result  Answer.
	 * @param \WP_REST_Request  $request Request.
	 * @return bool
	 */
	public static function serve( $served, $result, $request ) {
		$file       = self::$file;
		self::$file = null;
		$headers    = $result instanceof \WP_HTTP_Response ? $result->get_headers() : array();
		if ( $served || null === $file || ! isset( $headers['Content-Type'] ) || self::TYPE !== $headers['Content-Type'] ) {
			return $served;
		}
		if ( 'HEAD' !== $request->get_method() ) {
			fpassthru( $file );
		}
		fclose( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- php://temp.
		return true;
	}
}
