<?php
/**
 * Fills the local test site with made-up visits, for looking at the screens and for the browser tests. Run by
 * scripts/demo.mjs: wp eval-file demo.php <busy|blocking|new|first-week|problems|reset>. Prints one JSON line.
 *
 * Everything Crawlward stored on the site is replaced, so it refuses to run anywhere but on a local test site.
 *
 * @package Crawlward
 */

use Crawlward\Cache\SelfTest;
use Crawlward\Data\Days;
use Crawlward\Data\Rollup;
use Crawlward\Data\Scheduler;
use Crawlward\Db\Schema;
use Crawlward\Email\State as EmailState;
use Crawlward\Email\Week;
use Crawlward\Email\Weekly;
use Crawlward\Llms\Check as LlmsCheck;
use Crawlward\Options;
use Crawlward\Policy\Policy;
use Crawlward\Policy\SpoofGate;
use Crawlward\Registry\Index;
use Crawlward\Registry\Store;

// phpcs:disable WordPress.DB, WordPress.NamingConventions.PrefixAllGlobals
global $wpdb; // WP-CLI runs this file inside a function.
$scenario = isset( $args[0] ) ? $args[0] : '';
if ( 'local' !== wp_get_environment_type() ) {
	WP_CLI::error( 'This is not a local test site (WP_ENVIRONMENT_TYPE is not "local"). Nothing was changed.' );
}
if ( ! in_array( $scenario, array( 'busy', 'blocking', 'new', 'first-week', 'problems', 'reset' ), true ) ) {
	WP_CLI::error( 'Unknown scenario.' );
}

$now      = time();
$tz       = wp_timezone();
$today    = Days::today( $now, $tz );
$tables   = Schema::table_names( $wpdb->prefix );
$index    = Index::read();
$defaults = Options::merge_settings( null );

/*
 * Back to the state after activation.
 */
foreach ( $tables as $table ) {
	$wpdb->query( "TRUNCATE TABLE {$table}" );
}
update_option( Options::SETTINGS, $defaults );
update_option( Options::POLICY, Policy::preset( 'balanced' ) );
foreach ( array( Options::ROLLUP_LAST_DAY, Options::ROLLUP_STATUS, Options::DISMISSED, Options::REFERRALS_SINCE, Options::REFERRAL_CHECK, Options::REFERRAL_OPERATORS_SINCE, SelfTest::OPTION, LlmsCheck::OPTION, Options::EMAIL ) as $name ) {
	delete_option( $name );
}
delete_transient( Store::FAILED_TRANSIENT );
$meta = array_merge(
	(array) get_option( Options::REGISTRY_META ),
	array(
		'last_sync'        => null,
		'last_attempt'     => null,
		'last_error'       => null,
		'signature_failed' => false,
	)
);
update_option( Options::REGISTRY_META, $meta, false );
update_option( Options::ONBOARDING, array( 'completed_at' => 'new' === $scenario ? null : $now - 40 * DAY_IN_SECONDS ) );
SpoofGate::refresh( $now );
wp_clear_scheduled_hook( 'crawlward_rollup' );
Scheduler::ensure();
wp_clear_scheduled_hook( Weekly::HOOK ); // The email is off in every scenario.
// Long enough ago for a whole week without a visit.
EmailState::update( array( 'active_since' => Days::add( $today, 'first-week' === $scenario ? -3 : -30 ) ) );

if ( in_array( $scenario, array( 'new', 'reset' ), true ) ) {
	echo wp_json_encode( array( 'scenario' => $scenario ) ), "\n";
	return;
}

/*
 * What visited. Reads are pages the bot really got; fakes only use its name. Visitors are people sent by the company.
 */
$first_week = 'first-week' === $scenario;
$days       = $first_week ? 4 : 30;
$reads      = $first_week
	? array(
		'gptbot'        => 120,
		'claudebot'     => 48,
		'perplexitybot' => 26,
		'chatgpt-user'  => 18,
		'googlebot'     => 64,
	)
	: array(
		'gptbot'             => 1010,
		'oai-searchbot'      => 160,
		'chatgpt-user'       => 70,
		'claudebot'          => 520,
		'claude-searchbot'   => 55,
		'claude-user'        => 35,
		'bytespider'         => 455,
		'perplexitybot'      => 150,
		'perplexity-user'    => 32,
		'googleother'        => 96,
		'ccbot'              => 64,
		'mistralai-training' => 72,
		'mistralai-user'     => 16,
		'brightbot'          => 38,
		'googlebot'          => 380,
		'bingbot'            => 210,
	);
$fakes      = $first_week ? array( 'googlebot' => 6 ) : array(
	'gptbot'    => 12,
	'googlebot' => 29,
);
if ( 'problems' === $scenario ) {
	$fakes = array( 'googlebot' => 400 ); // Enough in the last days to look like a wrong address, not like fakes.
}
$visitors = $first_week
	? array(
		'openai'     => 2,
		'perplexity' => 3,
	)
	: array(
		'openai'     => 3,
		'anthropic'  => 4,
		'perplexity' => 37,
		'google'     => 12,
		'microsoft'  => 5,
	);
// Share of the reads, or of the visitors, each page gets.
$pages = array(
	'/'                                            => 18,
	'/guides/sourdough-for-beginners/'             => 22,
	'/guides/how-to-feed-a-starter/'               => 15,
	'/recipes/rye-bread/'                          => 12,
	'/recipes/focaccia/'                           => 9,
	'/recipes/' . rawurlencode( 'крендель' ) . '/' => 6,
	'/shop/?p=42'                                  => 5,
	'/about/'                                      => 4,
	'/archive/' . str_repeat( 'a-very-long-address-', 19 ) . 'end/' => 3,
	''                                             => 2,
);

/**
 * Splits a total into whole parts that add up to it exactly.
 *
 * @param int     $total   Total.
 * @param float[] $weights Weight by key.
 * @return int[]
 */
$split = function ( $total, array $weights ) {
	$sum  = array_sum( $weights );
	$seen = 0;
	$done = 0;
	$out  = array();
	foreach ( $weights as $key => $weight ) {
		$seen       += $weight;
		$upto        = (int) round( $total * $seen / $sum );
		$out[ $key ] = $upto - $done;
		$done        = $upto;
	}
	return $out;
};

// Weekdays are busier, and it grows a little.
$by_day = array();
for ( $i = 0; $i < $days; $i++ ) {
	$day            = Days::add( $today, $i + 1 - $days );
	$weekend        = in_array( gmdate( 'N', strtotime( $day . ' UTC' ) ), array( '6', '7' ), true );
	$by_day[ $day ] = ( 10 + $i / 5 ) * ( $weekend ? 0.6 : 1 ) * ( 0 === $i % 5 ? 1.4 : 1 );
}

/*
 * Rules.
 */
$settings = array();
$stopped  = array(); // Bots turned away since the rules are on.
if ( 'blocking' === $scenario ) {
	$policy               = Policy::preset( 'balanced' );
	$policy['customized'] = true;
	$policy['overrides']  = array(
		'ccbot'      => 'allow',
		'bytespider' => 'block',
		'doubaobot'  => 'block',
	);
	update_option( Options::POLICY, $policy );
	$settings = array(
		'enforce'         => true,
		'rules_confirmed' => true,
	);
	foreach ( $reads as $bot => $total ) {
		if ( 'ccbot' !== $bot && in_array( $index['bots'][ $bot ]['category'], array( 'training', 'scraper' ), true ) ) {
			$stopped[] = $bot;
		}
	}
}
$problems = 'problems' === $scenario;
// Rules on since before last week began, whatever the weekday: the email about last week must see them on every day.
$blocked_since = min( Days::add( $today, -9 ), Days::add( Week::last( $now, $tz )['from'], -1 ) );

/*
 * Days before yesterday go straight into the totals; yesterday and today are rebuilt from single visits whenever a screen
 * opens, so those are written as single visits.
 */
$live   = Days::add( $today, -1 );
$events = array();
$totals = array(
	'bot'   => array(),
	'page'  => array(),
	'visit' => array(),
);
foreach ( $reads as $bot => $total ) {
	$info     = $index['bots'][ $bot ];
	$fake     = $split( isset( $fakes[ $bot ] ) ? $fakes[ $bot ] : 0, $by_day );
	$verified = ! empty( $info['has_ranges'] ) && ! $problems;
	foreach ( $split( $total, $by_day ) as $day => $count ) {
		$blocked = in_array( $bot, $stopped, true ) && $day >= $blocked_since;
		$on      = $split( $count, $pages );
		$caught  = 'blocking' === $scenario && $day >= $blocked_since ? $fake[ $day ] : 0;
		if ( $day < $live ) {
			$totals['bot'][] = array( $day, $bot, $info['operator'], $info['category'], $verified ? $count : 0, $verified ? 0 : $count, $fake[ $day ], ( $blocked ? $count : 0 ) + $caught, $blocked ? 0 : $count, $caught );
			foreach ( $blocked ? array() : array_filter( $on ) as $path => $n ) {
				$key                    = $day . ' ' . $info['category'] . ' ' . $path;
				$totals['page'][ $key ] = array( $day, md5( $path ), $path, $info['category'], $n + ( isset( $totals['page'][ $key ] ) ? $totals['page'][ $key ][4] : 0 ) );
			}
			continue;
		}
		$visits = array();
		foreach ( $on as $path => $n ) {
			$visits = array_merge( $visits, array_fill( 0, $n, array( (string) $path, $verified ? 1 : 0, $blocked ? 1 : 0 ) ) );
		}
		$visits = array_merge( $visits, array_fill( 0, $fake[ $day ], array( '/', 2, $caught > 0 ? 1 : 0 ) ) );
		$range  = Days::bounds( $day, $tz );
		$start  = strtotime( $range['start'] . ' UTC' );
		$length = min( $now, strtotime( $range['end'] . ' UTC' ) ) - $start;
		foreach ( $visits as $i => $visit ) {
			$events[] = array( gmdate( 'Y-m-d H:i:s', $start + (int) ( $length * $i / count( $visits ) ) ), $bot, $info['operator'], $info['category'], $visit[1], $visit[2], $visit[0], $visit[2] ? 403 : 200, $problems ? 1 : 0 );
		}
	}
}
foreach ( $visitors as $operator => $total ) {
	foreach ( array_filter( $split( $total, $by_day ) ) as $day => $count ) {
		if ( $problems && $day > Days::add( $today, -10 ) ) {
			continue; // Counting broke ten days ago.
		}
		foreach ( array_filter( $split( $count, $pages ) ) as $path => $n ) {
			$totals['visit'][] = array( $day, $operator, md5( $path ), $path, $n );
		}
	}
}

/**
 * Writes rows; a failed one stops the script.
 *
 * @param string  $table  Table.
 * @param string  $row    Columns, then "|", then the placeholders.
 * @param array[] $values Rows.
 */
$insert = function ( $table, $row, array $values ) use ( $wpdb, $tables ) {
	list( $columns, $tuple ) = explode( '|', $row );
	foreach ( array_chunk( $values, 300 ) as $chunk ) {
		$sql = array();
		foreach ( $chunk as $value ) {
			$sql[] = $wpdb->prepare( "({$tuple})", $value );
		}
		if ( false === $wpdb->query( "INSERT INTO {$tables[ $table ]} ({$columns}) VALUES " . implode( ',', $sql ) ) ) {
			WP_CLI::error( "{$table}: {$wpdb->last_error}" );
		}
	}
};
$insert( 'daily_bot', 'day,bot_id,operator_id,category,verified,unverifiable,spoofed,blocked,delivered,fake_blocked|%s,%s,%s,%s,%d,%d,%d,%d,%d,%d', $totals['bot'] );
$insert( 'daily_page', 'day,path_hash,path,category,crawls|%s,UNHEX(%s),%s,%s,%d', array_values( $totals['page'] ) );
$insert( 'daily_referral', 'day,operator_id,path_hash,path,visits|%s,%s,UNHEX(%s),%s,%d', $totals['visit'] );
$insert( 'events', 'ts,bot_id,operator_id,category,verification,action,path,status,behind_proxy|%s,%s,%s,%s,%d,%d,%s,%d,%d', $events );

/*
 * Checks.
 */
$check = function ( $result ) use ( $now ) {
	return array(
		'result' => $result,
		'time'   => $now - 2 * DAY_IN_SECONDS,
		'pages'  => array(
			array(
				'url'           => home_url( '/' ),
				'results'       => array(
					array(
						'result' => 'ok',
						'reason' => null,
						'http'   => 200,
					),
					array(
						'result' => $result,
						'reason' => null,
						'http'   => 200,
					),
				),
				'cache_headers' => 'cached' === $result ? array( 'x-cache' => 'HIT' ) : array(),
			),
		),
		'hosts'  => array(),
	);
};
if ( $problems ) {
	$settings = array( 'llms_txt' => true );
	update_option( Options::POLICY, array( 'schema_version' => 1 ) );
	set_transient( Store::FAILED_TRANSIENT, 'Bundled registry file does not match its checksum.', DAY_IN_SECONDS );
	$meta['last_sync']        = $now - 12 * DAY_IN_SECONDS;
	$meta['last_attempt']     = $now - DAY_IN_SECONDS;
	$meta['last_error']       = 'Bad signature';
	$meta['signature_failed'] = true; // Shows in any build; "not updated for a while" needs a signing key.
	update_option( Options::REGISTRY_META, $meta, false );
}
update_option( Options::SETTINGS, array_merge( $defaults, $settings ) );
update_option( SelfTest::OPTION, $check( $problems ? 'cached' : 'ok' ), false );
update_option(
	Options::REFERRAL_CHECK,
	array(
		'result' => $problems ? 'no_script' : 'ok',
		'time'   => $now - 2 * DAY_IN_SECONDS,
		'broken' => $problems ? $now - 10 * DAY_IN_SECONDS : null,
	),
	false
);
if ( $problems ) {
	update_option(
		LlmsCheck::OPTION,
		array(
			'result' => 'missing',
			'http'   => 404,
			'time'   => $now - DAY_IN_SECONDS,
		),
		false
	);
}

update_option( Options::ROLLUP_LAST_DAY, $live, false );
Rollup::run( $now );
SpoofGate::refresh( $now );
wp_clear_scheduled_hook( SelfTest::ONCE_HOOK );
if ( $problems ) {
	wp_clear_scheduled_hook( 'crawlward_rollup' );
	wp_schedule_event( $now - 2 * DAY_IN_SECONDS, 'hourly', 'crawlward_rollup' );
}
echo wp_json_encode(
	array(
		'scenario' => $scenario,
		'reads'    => array_sum( $reads ),
		'events'   => count( $events ),
		'visitors' => array_sum( $visitors ),
	)
), "\n";
