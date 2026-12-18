<?php
/**
 * CSV files of the daily tables.
 *
 * @package Crawlward
 */

namespace Crawlward\Data;

use Crawlward\Db\Schema;
use Crawlward\Registry\Index;

defined( 'ABSPATH' ) || exit;

/**
 * Columns and their English names are fixed: people build spreadsheets on them.
 */
class Csv {

	const HEADERS = array(
		'bots'     => array( 'day', 'bot_id', 'bot', 'company_id', 'company', 'category', 'verified', 'unverifiable', 'fake', 'blocked', 'pages_read' ),
		'pages'    => array( 'day', 'path', 'category', 'reads' ),
		'visitors' => array( 'day', 'company_id', 'company', 'path', 'visitors' ),
	);

	const TABLES = array(
		'bots'     => 'daily_bot',
		'pages'    => 'daily_page',
		'visitors' => 'daily_referral',
	);

	/** Primary key after `day`. */
	const KEYS = array(
		'bots'     => array( 'bot_id' ),
		'pages'    => array( 'path_hash', 'category' ),
		'visitors' => array( 'operator_id', 'path_hash' ),
	);

	/** Makes Excel read the file as UTF-8. */
	const BYTE_ORDER_MARK = "\xEF\xBB\xBF";

	/** Visitors to pages beyond the daily limit are stored without a path. */
	const OTHER_PAGES = '(other pages)';

	/**
	 * Rows per query.
	 *
	 * @var int
	 */
	public static $batch = 5000;

	/**
	 * One cell. Text a spreadsheet would run as a formula gets a leading apostrophe.
	 *
	 * @param string|int $value Value.
	 * @return string
	 */
	public static function cell( $value ) {
		if ( is_int( $value ) ) {
			return (string) $value;
		}
		$value = (string) $value;
		if ( '' !== $value && false !== strpos( "=+-@\t\r", $value[0] ) ) {
			$value = "'" . $value;
		}
		return 1 === preg_match( '/[",\r\n]/', $value ) ? '"' . str_replace( '"', '""', $value ) . '"' : $value;
	}

	/**
	 * First day a file has rows for.
	 *
	 * @param string $file Key of HEADERS.
	 * @return string|null Null when empty or unreadable (then Repository::failed() is true).
	 */
	public static function first_day( $file ) {
		global $wpdb;
		$day = $wpdb->get_var( $wpdb->prepare( 'SELECT MIN(day) FROM %i', self::table( $file ) ) ); // phpcs:ignore WordPress.DB
		return self::read_failed() ? null : $day;
	}

	/**
	 * Builds a whole file, on disk when it is large, before anything is sent: a query that fails half way must not give
	 * a file that looks complete.
	 *
	 * @param string $file Key of HEADERS.
	 * @param string $from First day.
	 * @param string $to   Last day.
	 * @return resource|null Rewound stream; null when a read failed.
	 * @throws \RuntimeException When the temporary file cannot be written.
	 */
	public static function build( $file, $from, $to ) {
		$index  = Index::read();
		$stream = fopen( 'php://temp', 'w+b' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- not a file of the site.
		self::write( $stream, self::BYTE_ORDER_MARK . implode( ',', self::HEADERS[ $file ] ) . "\r\n" );
		$last = null;
		do {
			$rows = self::rows( $file, $from, $to, $last );
			if ( null === $rows ) {
				return null;
			}
			$text = '';
			foreach ( $rows as $row ) {
				$text .= implode( ',', array_map( array( __CLASS__, 'cell' ), self::cells( $file, $row, $index ) ) ) . "\r\n";
			}
			self::write( $stream, $text );
			$last = end( $rows );
			$more = count( $rows ) === self::$batch;
		} while ( $more );
		rewind( $stream );
		return $stream;
	}

	/**
	 * The next batch in primary key order.
	 *
	 * @param string     $file Key of HEADERS.
	 * @param string     $from First day.
	 * @param string     $to   Last day.
	 * @param array|null $last Last row of the batch before.
	 * @return array[]|null Null when the query failed.
	 */
	private static function rows( $file, $from, $to, $last ) {
		global $wpdb;
		$keys   = self::KEYS[ $file ];
		$hash   = in_array( 'path_hash', $keys, true ) ? ', LOWER(HEX(path_hash)) AS path_hash_hex' : '';
		$where  = 'day BETWEEN %s AND %s';
		$values = array( null === $last ? $from : $last['day'], $to );
		if ( null !== $last ) {
			$after = '';
			$args  = array();
			foreach ( array_reverse( $keys ) as $key ) { // k1 > a OR ( k1 = a AND k2 > b ).
				$is_hash = 'path_hash' === $key;
				$holder  = $is_hash ? 'UNHEX(%s)' : '%s';
				$value   = $last[ $is_hash ? 'path_hash_hex' : $key ];
				$after   = '' === $after ? "{$key} > {$holder}" : "{$key} > {$holder} OR ( {$key} = {$holder} AND ( {$after} ) )";
				$args    = array() === $args ? array( $value ) : array_merge( array( $value, $value ), $args );
			}
			$where .= " AND ( day > %s OR ( day = %s AND ( {$after} ) ) )";
			$values = array_merge( $values, array( $last['day'], $last['day'] ), $args );
		}
		$values[] = self::$batch;
		$sql      = "SELECT *{$hash} FROM " . self::table( $file ) . " WHERE {$where} ORDER BY day, " . implode( ', ', $keys ) . ' LIMIT %d';
		$rows     = $wpdb->get_results( $wpdb->prepare( $sql, $values ), ARRAY_A ); // phpcs:ignore WordPress.DB -- names from constants, values prepared.
		return self::read_failed() || ! is_array( $rows ) ? null : $rows;
	}

	/**
	 * A row's values in the order of HEADERS.
	 *
	 * @param string $file  Key of HEADERS.
	 * @param array  $row   Table row.
	 * @param mixed  $index Registry index, for names.
	 * @return array
	 */
	private static function cells( $file, array $row, $index ) {
		if ( 'pages' === $file ) {
			return array( $row['day'], $row['path'], $row['category'], (int) $row['crawls'] );
		}
		$operator = $row['operator_id'];
		$company  = isset( $index['operators'][ $operator ]['name'] ) ? $index['operators'][ $operator ]['name'] : $operator;
		if ( 'visitors' === $file ) {
			return array( $row['day'], $operator, $company, '' === $row['path'] ? self::OTHER_PAGES : $row['path'], (int) $row['visits'] );
		}
		$bot = $row['bot_id'];
		return array(
			$row['day'],
			$bot,
			isset( $index['bots'][ $bot ]['name'] ) ? $index['bots'][ $bot ]['name'] : $bot,
			$operator,
			$company,
			$row['category'],
			(int) $row['verified'],
			(int) $row['unverifiable'],
			(int) $row['spoofed'],
			(int) $row['blocked'],
			(int) $row['delivered'],
		);
	}

	/**
	 * Table of a file.
	 *
	 * @param string $file Key of HEADERS.
	 * @return string
	 */
	private static function table( $file ) {
		global $wpdb;
		return Schema::table_names( $wpdb->prefix )[ self::TABLES[ $file ] ];
	}

	/**
	 * Whether the query just made failed; remembers it for the caller.
	 *
	 * @return bool
	 */
	private static function read_failed() {
		global $wpdb;
		if ( '' === (string) $wpdb->last_error ) {
			return false;
		}
		Repository::remember_failure();
		return true;
	}

	/**
	 * Writes all of a text, or throws (disk full).
	 *
	 * @param resource $stream Stream.
	 * @param string   $text   Text.
	 * @throws \RuntimeException When not everything was written.
	 */
	private static function write( $stream, $text ) {
		if ( strlen( $text ) !== fwrite( $stream, $text ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions -- php://temp.
			throw new \RuntimeException( 'could not write the temporary export file' );
		}
	}
}
