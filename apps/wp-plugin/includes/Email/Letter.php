<?php
/**
 * The weekly email in words.
 *
 * @package Crawlward
 */

namespace Crawlward\Email;

use Crawlward\Admin\Page;
use Crawlward\Data\PageAddress;

defined( 'ABSPATH' ) || exit;

/**
 * Turns what Digest found out into sentences; Render makes HTML and text of them. Nothing is escaped here.
 *
 * A line is a list of segments: plain strings, or links (label, url).
 */
class Letter {

	/** Characters of a page address. */
	const ADDRESS = 80;

	/** Days of the test email, and of a suggestion's numbers when there is enough data. */
	const TEST_DAYS       = 7;
	const SUGGESTION_DAYS = 30;

	/**
	 * Writes the letter.
	 *
	 * @param array         $digest Digest::from().
	 * @param string[]|null $codes  Problems to list; null for an ordinary week, which names the most serious one.
	 * @param string        $period `week` or `test`.
	 * @return array subject, site, dates, lead, table, lines, problems, more_problems, button, end.
	 */
	public static function write( array $digest, $codes, $period ) {
		$test = 'test' === $period;
		$when = self::when( $digest, $test );
		$site = self::site();

		/* translators: 1: the result of the week, e.g. "320 bot visits turned away", 2: name of the site */
		$subject = sprintf( __( '%1$s · %2$s', 'crawlward' ), self::subject( $digest, $when ), $site );
		if ( $test ) {
			/* translators: %s: subject of the weekly email */
			$subject = sprintf( __( 'Test: %s', 'crawlward' ), $subject );
		}
		$problems = Words::problems( $digest['warnings'] );
		$listed   = null === $codes ? array_slice( self::explaining( $problems, $digest['untrusted'] ), 0, 1 ) : self::with_codes( $problems, $codes );
		$more     = null === $codes ? count( $problems ) - count( $listed ) : 0;

		return array(
			'subject'       => $subject,
			'site'          => $site,
			'dates'         => self::dates( $digest['from'], $digest['to'] ),
			'lead'          => array_values( array_filter( self::lead( $digest, $when, $test ) ) ),
			'table'         => $digest['quiet'] || array() === $digest['companies'] ? null : self::table( $digest ),
			'lines'         => self::lines( $digest ),
			'problems'      => $listed,
			/* translators: %s: number of other problems */
			'more_problems' => $more > 0 ? sprintf( __( 'and %s more on the Health tab', 'crawlward' ), self::number( $more ) ) : null,
			'button'        => array(
				'label' => null === $digest['suggestion'] ? __( 'Open Crawlward', 'crawlward' ) : __( 'Decide in Crawlward', 'crawlward' ),
				'url'   => Page::url(),
			),
			'end'           => self::ending( $test ),
		);
	}

	/**
	 * The period in a sentence.
	 *
	 * @param array $digest Digest.
	 * @param bool  $test   Whether this is the test email.
	 * @return string
	 */
	private static function when( array $digest, $test ) {
		if ( $digest['partial'] ) {
			return self::since( $digest['from'] );
		}
		return $test ? self::last_days( self::TEST_DAYS ) : __( 'last week', 'crawlward' );
	}

	/**
	 * The result in a few words.
	 *
	 * @param array  $digest Digest.
	 * @param string $when   The period.
	 * @return string
	 */
	private static function subject( array $digest, $when ) {
		switch ( $digest['lead'] ) {
			case 'unreadable':
				return __( 'Visit data could not be read', 'crawlward' );
			case 'unchecked':
				return __( 'Bot visits could not be checked', 'crawlward' );
			case 'turned_away':
				$total = $digest['turned_away']['total'];
				/* translators: %s: number of visits */
				return sprintf( _n( '%s bot visit turned away', '%s bot visits turned away', $total, 'crawlward' ), self::number( $total ) );
			case 'company':
				$visitors = $digest['top']['visitors'];
				if ( 'number' !== $visitors['type'] ) {
					/* translators: 1: company, 2: e.g. "455 pages" */
					return sprintf( __( '%1$s read %2$s', 'crawlward' ), $digest['top']['name'], self::pages( $digest['top']['read'] ) );
				}
				/* translators: 1: company, 2: e.g. "240 pages", 3: e.g. "3 visitors" or "no visitors" */
				return sprintf( __( '%1$s read %2$s, sent %3$s', 'crawlward' ), $digest['top']['name'], self::pages( $digest['top']['read'] ), self::visitors( $visitors['n'] ) );
			case 'bots':
				/* translators: %s: e.g. "38 pages" */
				return sprintf( __( 'AI bots read %s', 'crawlward' ), self::pages( $digest['read'] ) );
			case 'visitors':
				if ( null === $digest['visitors'] ) {
					return __( 'AI companies sent visitors', 'crawlward' );
				}
				/* translators: %s: e.g. "5 visitors" */
				return sprintf( __( 'AI companies sent %s', 'crawlward' ), self::visitors( $digest['visitors'] ) );
			default:
				return 'not_read' === $digest['quiet_kind']
					/* translators: %s: e.g. "last week" or "since 10 December" */
					? sprintf( __( 'No AI bot read your pages %s', 'crawlward' ), $when )
					/* translators: %s: e.g. "last week" or "since 10 December" */
					: sprintf( __( 'No AI bot visited %s', 'crawlward' ), $when );
		}
	}

	/**
	 * The first sentences, what matters most first.
	 *
	 * @param array  $digest Digest.
	 * @param string $when   The period.
	 * @param bool   $test   Whether this is the test email.
	 * @return array<string|null>
	 */
	private static function lead( array $digest, $when, $test ) {
		switch ( $digest['lead'] ) {
			case 'unreadable':
				return array(
					$test || $digest['partial']
						? __( 'Crawlward could not read its visit data, so there are no numbers.', 'crawlward' )
						: __( 'Crawlward could not read its visit data, so there are no numbers for last week.', 'crawlward' ),
				);
			case 'unchecked':
				/* translators: %s: e.g. "last week" or "since 10 December" */
				return array( sprintf( __( "Bots came %s, but we can't tell real ones from fakes.", 'crawlward' ), $when ) );
			case 'turned_away':
				$whom = $digest['turned_away']['whom'];
				return array(
					self::turned_away( $digest['turned_away']['total'], $whom, $when ),
					self::change( $digest['turned_away']['change'] ),
					null !== $whom && 'top' === $whom['type'] ? sprintf(
						/* translators: 1: company, 2: number of visits */
						_n( '%1$s was turned away most: %2$s visit.', '%1$s was turned away most: %2$s visits.', $whom['count'], 'crawlward' ),
						$whom['name'],
						self::number( $whom['count'] )
					) : null,
					in_array( $digest['blocking'], array( 'off', 'allows_all' ), true ) ? __( 'Nothing is being blocked at the moment.', 'crawlward' ) : null,
				);
			case 'company':
				return array( self::company( $digest['top'], $digest['top_is_most'], $when ), self::blocking( $digest['blocking'] ) );
			case 'bots':
				return array(
					/* translators: 1: number of pages, 2: e.g. "last week" */
					sprintf( _n( 'AI bots read %1$s of your pages %2$s.', 'AI bots read %1$s of your pages %2$s.', $digest['read'], 'crawlward' ), self::number( $digest['read'] ), $when ),
					self::blocking( $digest['blocking'] ),
				);
			case 'visitors':
				return array(
					null === $digest['visitors']
						/* translators: %s: e.g. "last week" or "since 10 December" */
						? sprintf( __( 'AI companies sent you visitors %s.', 'crawlward' ), $when )
						/* translators: 1: e.g. "5 visitors", 2: e.g. "last week" */
						: sprintf( __( 'AI companies sent you %1$s %2$s.', 'crawlward' ), self::visitors( $digest['visitors'] ), $when ),
					self::blocking( $digest['blocking'] ),
				);
			default:
				return array( self::nobody( $digest['quiet_kind'], $when ), $test ? null : __( "We'll write again when one does.", 'crawlward' ) );
		}
	}

	/**
	 * What the company that read most did. "Read you most" only when nobody else read as much.
	 *
	 * @param array  $top  Digest's `top`.
	 * @param bool   $most Digest's `top_is_most`.
	 * @param string $when The period.
	 * @return string
	 */
	private static function company( array $top, $most, $when ) {
		if ( 'number' === $top['visitors']['type'] ) {
			$text = $most
				/* translators: 1: company, 2: e.g. "last week", 3: e.g. "240 pages", 4: e.g. "3 visitors" or "no visitors" */
				? __( '%1$s read you most %2$s: %3$s, and it sent you %4$s.', 'crawlward' )
				/* translators: 1: company, 2: e.g. "last week", 3: e.g. "240 pages", 4: e.g. "3 visitors" or "no visitors" */
				: __( '%1$s read %3$s %2$s, and it sent you %4$s.', 'crawlward' );
		} else {
			$text = $most
				/* translators: 1: company, 2: e.g. "last week", 3: e.g. "455 pages" */
				? __( '%1$s read you most %2$s: %3$s.', 'crawlward' )
				/* translators: 1: company, 2: e.g. "last week", 3: e.g. "455 pages" */
				: __( '%1$s read %3$s %2$s.', 'crawlward' );
		}
		return sprintf( $text, $top['name'], $when, self::pages( $top['read'] ), self::visitors( $top['visitors']['n'] ) );
	}

	/**
	 * A quiet week.
	 *
	 * @param string $kind Digest's quiet_kind.
	 * @param string $when The period.
	 * @return string
	 */
	private static function nobody( $kind, $when ) {
		if ( 'never' === $kind ) {
			return __( 'No AI bot has visited yet. That is normal in the first days.', 'crawlward' );
		}
		return 'not_read' === $kind
			/* translators: %s: e.g. "last week" or "since 10 December" */
			? sprintf( __( 'No AI bot read your pages %s.', 'crawlward' ), $when )
			/* translators: %s: e.g. "last week" or "since 10 December" */
			: sprintf( __( 'No AI bot visited your site %s.', 'crawlward' ), $when );
	}

	/**
	 * How many visits were turned away, and whose if that can be said. Whole sentences, so that they can be translated.
	 *
	 * @param int        $total Visits.
	 * @param array|null $whom  Digest's `whom`.
	 * @param string     $when  The period.
	 * @return string
	 */
	private static function turned_away( $total, $whom, $when ) {
		$case = null === $whom ? '' : $whom['type'] . '/' . $whom['share'];
		$name = null === $whom ? '' : (string) $whom['name'];
		switch ( $case ) {
			case 'company/all':
				/* translators: 1: number of visits, 2: e.g. "last week", 3: company */
				$text = _n( 'Crawlward turned away %1$s bot visit %2$s, from %3$s.', 'Crawlward turned away %1$s bot visits %2$s, all of them from %3$s.', $total, 'crawlward' );
				break;
			case 'company/most':
				/* translators: 1: number of visits, 2: e.g. "last week", 3: company */
				$text = _n( 'Crawlward turned away %1$s bot visit %2$s, most of them from %3$s.', 'Crawlward turned away %1$s bot visits %2$s, most of them from %3$s.', $total, 'crawlward' );
				break;
			case 'fakes/all':
				/* translators: 1: number of visits, 2: e.g. "last week" */
				$text = _n( 'Crawlward turned away %1$s bot visit %2$s, from a fake bot.', 'Crawlward turned away %1$s bot visits %2$s, all of them fake bots.', $total, 'crawlward' );
				break;
			case 'fakes/most':
				/* translators: 1: number of visits, 2: e.g. "last week" */
				$text = _n( 'Crawlward turned away %1$s bot visit %2$s, most of them fake bots.', 'Crawlward turned away %1$s bot visits %2$s, most of them fake bots.', $total, 'crawlward' );
				break;
			case 'fakes_as/all':
				/* translators: 1: number of visits, 2: e.g. "last week", 3: company whose name they used */
				$text = _n( 'Crawlward turned away %1$s bot visit %2$s, from a fake bot posing as %3$s.', 'Crawlward turned away %1$s bot visits %2$s, all of them fakes posing as %3$s.', $total, 'crawlward' );
				break;
			case 'fakes_as/most':
				/* translators: 1: number of visits, 2: e.g. "last week", 3: company whose name they used */
				$text = _n( 'Crawlward turned away %1$s bot visit %2$s, most of them fakes posing as %3$s.', 'Crawlward turned away %1$s bot visits %2$s, most of them fakes posing as %3$s.', $total, 'crawlward' );
				break;
			default:
				/* translators: 1: number of visits, 2: e.g. "last week" */
				$text = _n( 'Crawlward turned away %1$s bot visit %2$s.', 'Crawlward turned away %1$s bot visits %2$s.', $total, 'crawlward' );
		}
		return sprintf( $text, self::number( $total ), $when, $name );
	}

	/**
	 * Compared with the week before.
	 *
	 * @param int|null $change Difference.
	 * @return string|null
	 */
	private static function change( $change ) {
		if ( null === $change ) {
			return null;
		}
		if ( 0 === $change ) {
			return __( 'That is about as many as the week before.', 'crawlward' );
		}
		return $change > 0
			/* translators: %s: number of visits */
			? sprintf( __( 'That is %s more than the week before.', 'crawlward' ), self::number( $change ) )
			/* translators: %s: number of visits */
			: sprintf( __( 'That is %s fewer than the week before.', 'crawlward' ), self::number( -$change ) );
	}

	/**
	 * Why nothing was turned away. Only today's state is known, so it only speaks about now.
	 *
	 * @param string|null $blocking Digest's `blocking`.
	 * @return string|null
	 */
	private static function blocking( $blocking ) {
		switch ( $blocking ) {
			case 'on':
				return __( 'Nothing was turned away. Blocking is on.', 'crawlward' );
			case 'allows_all':
				return __( 'Your rules currently allow every bot.', 'crawlward' );
			case 'off':
				return __( 'Crawlward is only watching, so nothing is blocked.', 'crawlward' );
			default:
				return null;
		}
	}

	/**
	 * The table of companies.
	 *
	 * @param array $digest Digest.
	 * @return array{head: string[], rows: array[], notes: string[]}
	 */
	private static function table( array $digest ) {
		$head = array( __( 'Company', 'crawlward' ), __( 'Pages read', 'crawlward' ), __( 'Visitors sent', 'crawlward' ) );
		if ( $digest['show_turned_away'] ) {
			$head[] = __( 'Turned away', 'crawlward' );
		}
		$notes = array();
		if ( $digest['more'] > 0 ) {
			/* translators: %s: number of companies */
			$notes[] = sprintf( __( 'and %s more in Crawlward', 'crawlward' ), self::number( $digest['more'] ) );
		}
		if ( $digest['show_changes'] ) {
			$notes[] = __( 'In brackets: the change from the week before.', 'crawlward' );
		}
		if ( $digest['search_note'] ) {
			$notes[] = __( 'Search engines are not included in pages read.', 'crawlward' );
		}
		$rows = array();
		foreach ( $digest['companies'] as $company ) {
			$rows[] = self::row( $company, $digest['show_turned_away'] );
		}
		return compact( 'head', 'rows', 'notes' );
	}

	/**
	 * One company: its cells, and the same as one line of text.
	 *
	 * @param array $company          Digest's row.
	 * @param bool  $show_turned_away Whether that column is shown.
	 * @return array{cells: string[], text: string}
	 */
	private static function row( array $company, $show_turned_away ) {
		$name        = $company['unidentified'] ? __( 'Unidentified bots', 'crawlward' ) : $company['name'];
		$read_change = self::brackets( $company['read_change'] );
		$sent        = $company['visitors'];
		$sent_change = self::brackets( $company['visitors_change'] );
		$n           = self::number( $sent['n'] );

		/* translators: %s: number of pages */
		$parts = array( sprintf( _n( '%s page read', '%s pages read', $company['read'], 'crawlward' ), self::number( $company['read'] ) ) . $read_change );
		switch ( $sent['type'] ) {
			case 'number':
				$cell = $n . $sent_change;
				/* translators: %s: number of visitors */
				$parts[] = sprintf( _n( '%s visitor sent', '%s visitors sent', $sent['n'], 'crawlward' ), $n ) . $sent_change;
				break;
			case 'at_least':
				/* translators: %s: number of visitors */
				$cell = sprintf( __( 'at least %s', 'crawlward' ), $n );
				/* translators: %s: number of visitors */
				$parts[] = sprintf( _n( 'at least %s visitor sent', 'at least %s visitors sent', $sent['n'], 'crawlward' ), $n );
				break;
			case 'cant_tell':
				$cell    = __( "can't be told", 'crawlward' );
				$parts[] = __( "visitors can't be told", 'crawlward' );
				break;
			case 'not_confirmed':
				$cell    = __( 'not confirmed', 'crawlward' );
				$parts[] = __( 'visitors not confirmed', 'crawlward' );
				break;
			case 'not_counted':
				$cell    = __( 'not counted', 'crawlward' );
				$parts[] = __( 'visitors not counted', 'crawlward' );
				break;
			default:
				$cell = '—';
		}

		$cells = array( $name, self::number( $company['read'] ) . $read_change, $cell );
		if ( $show_turned_away ) {
			$cells[] = self::number( $company['turned_away'] );
			/* translators: %s: number of visits */
			$parts[] = sprintf( __( '%s turned away', 'crawlward' ), self::number( $company['turned_away'] ) );
		}
		return array(
			'cells' => $cells,
			'text'  => $name . ': ' . implode( ', ', $parts ),
		);
	}

	/**
	 * A change behind a number; none when nothing changed.
	 *
	 * @param int|null $change Difference.
	 * @return string
	 */
	private static function brackets( $change ) {
		if ( null === $change || 0 === $change ) {
			return '';
		}
		return ' (' . ( $change > 0 ? '+' : '−' ) . self::number( abs( $change ) ) . ')';
	}

	/**
	 * What else is worth saying.
	 *
	 * @param array $digest Digest.
	 * @return array[] Lists of segments.
	 */
	private static function lines( array $digest ) {
		$lines = array();
		if ( 'unreadable' === $digest['lead'] ) {
			return $lines;
		}
		if ( 'quiet' === $digest['lead'] && $digest['search_visits'] > 0 ) {
			/* translators: %s: number of visits */
			$lines[] = array( sprintf( _n( 'Search engines came %s time.', 'Search engines came %s times.', $digest['search_visits'], 'crawlward' ), self::number( $digest['search_visits'] ) ) );
		}
		if ( null !== $digest['fakes'] ) {
			$lines[] = array( self::fakes( $digest['fakes']['total'], $digest['fakes']['blocked'] ) );
		}
		if ( $digest['quiet'] ) {
			return $lines;
		}
		if ( null !== $digest['page'] ) {
			/* translators: %s: how often the page was read. {link} is the address of the page: keep it as it is. */
			$text    = sprintf( _n( 'The page AI read most: {link} (%s time).', 'The page AI read most: {link} (%s times).', $digest['page']['crawls'], 'crawlward' ), self::number( $digest['page']['crawls'] ) );
			$lines[] = self::linked( $text, self::page( $digest['page']['path'] ) );
		}
		if ( array() !== $digest['new_bots']['names'] ) {
			/* translators: %s: names of bots */
			$lines[] = array( sprintf( __( 'Here for the first time: %s.', 'crawlward' ), self::bots( $digest['new_bots'] ) ) );
		}
		if ( null !== $digest['suggestion'] ) {
			$lines[] = array( self::suggestion( $digest['suggestion'] ) );
		}
		return $lines;
	}

	/**
	 * Bots with a false name.
	 *
	 * @param int $total   Their visits.
	 * @param int $blocked Those turned away.
	 * @return string
	 */
	private static function fakes( $total, $blocked ) {
		if ( 0 === $blocked ) {
			/* translators: %s: number of visits */
			$text = _n( '%s visit came from a bot using a false name. It was not turned away.', '%s visits came from bots using a false name. None was turned away.', $total, 'crawlward' );
		} elseif ( $blocked >= $total ) {
			/* translators: %s: number of visits */
			$text = _n( '%s visit came from a bot using a false name. It was turned away.', '%s visits came from bots using a false name. All were turned away.', $total, 'crawlward' );
		} else {
			/* translators: 1: number of visits (always several), 2: how many of them were turned away */
			$text = _n( '%1$s visits came from bots using a false name; %2$s of them was turned away.', '%1$s visits came from bots using a false name; %2$s of them were turned away.', $blocked, 'crawlward' );
		}
		return sprintf( $text, self::number( $total ), self::number( $blocked ) );
	}

	/**
	 * A page as a link. Bots choose the address, so it may be very long.
	 *
	 * @param string $path Stored path.
	 * @return array{label: string, url: string}
	 */
	private static function page( $path ) {
		$page  = PageAddress::describe( $path );
		$label = '/' === $path ? __( 'Home page (/)', 'crawlward' ) : $page['label'];
		return array(
			'label' => mb_strlen( $label, 'UTF-8' ) > self::ADDRESS ? mb_substr( $label, 0, self::ADDRESS, 'UTF-8' ) . '…' : $label,
			'url'   => $page['url'],
		);
	}

	/**
	 * New bots as a list in the site's language.
	 *
	 * @param array $bots Digest's new_bots.
	 * @return string
	 */
	private static function bots( array $bots ) {
		$names = array();
		foreach ( $bots['names'] as $bot ) {
			/* translators: 1: bot, 2: company */
			$names[] = null === $bot['company'] ? $bot['bot'] : sprintf( __( '%1$s (%2$s)', 'crawlward' ), $bot['bot'], $bot['company'] );
		}
		if ( $bots['more'] > 0 ) {
			/* translators: %s: number of bots */
			$names[] = sprintf( __( '%s more', 'crawlward' ), self::number( $bots['more'] ) );
		}
		return wp_sprintf_l( '%l', $names );
	}

	/**
	 * A suggestion as on the Overview, and what can be done. Its numbers cover other days than the rest of the email.
	 *
	 * @param array $suggestion Rest\Suggestions::current().
	 * @return string
	 */
	private static function suggestion( array $suggestion ) {
		$name = $suggestion['name'];
		$days = (int) round( ( strtotime( $suggestion['period']['to'] . ' UTC' ) - strtotime( $suggestion['period']['from'] . ' UTC' ) ) / DAY_IN_SECONDS ) + 1;
		$when = $days >= self::SUGGESTION_DAYS ? self::last_days( self::SUGGESTION_DAYS ) : self::since( $suggestion['period']['from'] );

		$text = array(
			'not_measurable' === $suggestion['reason']
				/* translators: 1: company, 2: e.g. "455 pages" */
				? sprintf( __( '%1$s read %2$s.', 'crawlward' ), $name, self::pages( $suggestion['read'] ) )
				/* translators: 1: company, 2: e.g. "1,240 pages", 3: e.g. "3 visitors" or "no visitors" */
				: sprintf( __( '%1$s read %2$s and sent you %3$s.', 'crawlward' ), $name, self::pages( $suggestion['read'] ), self::visitors( (int) $suggestion['visits'] ) ),
			'ratio' === $suggestion['reason']
				/* translators: 1: number of pages, 2: e.g. "in the last 30 days" or "since 3 December" */
				? sprintf( __( 'That is 1 visitor for every %1$s pages, %2$s.', 'crawlward' ), self::number( (int) round( $suggestion['ratio'] ) ), $when )
				/* translators: %s: e.g. "in the last 30 days" or "since 3 December" */
				: sprintf( __( 'Counted %s.', 'crawlward' ), $when ),
		);
		if ( 'not_measurable' === $suggestion['reason'] ) {
			/* translators: %s: company */
			$text[] = sprintf( __( "We have no way to recognise visitors from %s, so we can't tell if it sends any.", 'crawlward' ), $name );
		}
		if ( $suggestion['search_excluded'] ) {
			$text[] = __( 'Its search engine is not included.', 'crawlward' );
		}
		$text[] = __( 'You can block its training bots.', 'crawlward' );
		if ( array() !== $suggestion['keep'] ) {
			$text[] = __( 'Those that can cite you stay allowed.', 'crawlward' );
		}
		return implode( ' ', $text );
	}

	/**
	 * Problems with the one first that explains why nobody is named.
	 *
	 * @param array[] $problems  Words::problems().
	 * @param bool    $untrusted Digest's `untrusted`.
	 * @return array[]
	 */
	private static function explaining( array $problems, $untrusted ) {
		return $untrusted ? array_merge( self::with_codes( $problems, array( 'only_fakes' ) ), $problems ) : $problems;
	}

	/**
	 * Only some problems, in their own order.
	 *
	 * @param array[]  $problems Words::problems().
	 * @param string[] $codes    Codes.
	 * @return array[]
	 */
	private static function with_codes( array $problems, array $codes ) {
		return array_values(
			array_filter(
				$problems,
				function ( $problem ) use ( $codes ) {
					return in_array( $problem['code'], $codes, true );
				}
			)
		);
	}

	/**
	 * Why this email came, and where to change that.
	 *
	 * @param bool $test Whether this is the test email.
	 * @return array Segments.
	 */
	private static function ending( $test ) {
		$address = preg_replace( '#^https?://#i', '', untrailingslashit( home_url() ) );
		$text    = $test
			/* translators: %s: address of the site. {link} is a link called "Settings": keep it as it is. */
			? __( 'This is a test from Crawlward at %s. The weekly email can be switched on and off in {link}.', 'crawlward' )
			/* translators: %s: address of the site. {link} is a link called "Settings": keep it as it is. */
			: __( 'You get this email because the weekly email is switched on in Crawlward at %s. Change it in {link}.', 'crawlward' );
		return self::linked(
			sprintf( $text, $address ),
			array(
				'label' => __( 'Settings', 'crawlward' ),
				'url'   => Page::url( array( 'tab' => 'settings' ) ),
			)
		);
	}

	/**
	 * Puts a link where a sentence says {link}.
	 *
	 * @param string $text Sentence.
	 * @param array  $link label, url.
	 * @return array Segments.
	 */
	private static function linked( $text, array $link ) {
		$parts = explode( '{link}', $text, 2 );
		return array( $parts[0], $link, isset( $parts[1] ) ? $parts[1] : '' );
	}

	/**
	 * The site's name as plain text on one line; its address when it has none.
	 *
	 * @return string
	 */
	private static function site() {
		$name = html_entity_decode( (string) get_option( 'blogname' ), ENT_QUOTES | ENT_XHTML, 'UTF-8' );
		$name = trim( (string) preg_replace( array( PageAddress::UNSAFE, '/\s+/u' ), ' ', $name ) );
		return '' === $name ? (string) wp_parse_url( home_url(), PHP_URL_HOST ) : $name;
	}

	/**
	 * E.g. "7–13 December".
	 *
	 * @param string $from First day.
	 * @param string $to   Last day.
	 * @return string
	 */
	private static function dates( $from, $to ) {
		if ( $from === $to ) {
			return self::day( $to );
		}
		return substr( $from, 0, 7 ) === substr( $to, 0, 7 )
			/* translators: first and last day in the same month, e.g. "7–13 December". 1: number of the first day, 2: last day with its month, 3: first day with its month */
			? sprintf( __( '%1$s–%2$s', 'crawlward' ), (int) substr( $from, 8 ), self::day( $to ), self::day( $from ) )
			/* translators: first and last day in different months, e.g. "28 December – 3 January" */
			: sprintf( __( '%1$s – %2$s', 'crawlward' ), self::day( $from ), self::day( $to ) );
	}

	/**
	 * A day such as "10 December". Site days have no time zone: noon is the same day everywhere we look at it.
	 *
	 * @param string $day Day.
	 * @return string
	 */
	private static function day( $day ) {
		/* translators: date format for a day and its month, see https://www.php.net/manual/datetime.format.php */
		return wp_date( __( 'j F', 'crawlward' ), strtotime( $day . ' 12:00:00 UTC' ), new \DateTimeZone( 'UTC' ) );
	}

	/**
	 * "since 10 December".
	 *
	 * @param string $day Day.
	 * @return string
	 */
	private static function since( $day ) {
		/* translators: %s: day, e.g. "10 December" */
		return sprintf( __( 'since %s', 'crawlward' ), self::day( $day ) );
	}

	/**
	 * "in the last 7 days".
	 *
	 * @param int $days Days.
	 * @return string
	 */
	private static function last_days( $days ) {
		/* translators: %s: number of days, 7 or 30 */
		return sprintf( __( 'in the last %s days', 'crawlward' ), self::number( $days ) );
	}

	/**
	 * "240 pages".
	 *
	 * @param int $n Number.
	 * @return string
	 */
	private static function pages( $n ) {
		/* translators: %s: number of pages */
		return sprintf( _n( '%s page', '%s pages', $n, 'crawlward' ), self::number( $n ) );
	}

	/**
	 * "3 visitors", "no visitors".
	 *
	 * @param int $n Number, really counted.
	 * @return string
	 */
	private static function visitors( $n ) {
		/* translators: %s: number of visitors */
		return 0 === $n ? __( 'no visitors', 'crawlward' ) : sprintf( _n( '%s visitor', '%s visitors', $n, 'crawlward' ), self::number( $n ) );
	}

	/**
	 * A number in the site's language. WordPress separates thousands with HTML in some languages.
	 *
	 * @param int $n Number.
	 * @return string
	 */
	private static function number( $n ) {
		return html_entity_decode( number_format_i18n( $n ), ENT_QUOTES, 'UTF-8' );
	}
}
