<?php
/**
 * The weekly roundup post (0.7.0): every event in a feed's area for the
 * coming week, then a link to the calendar. Since 0.9.0 grouped by city
 * (A–Z, online last), each city's events in date order with the day, time,
 * linked title and venue (owner, 2026-12-27: "I feel like it should be
 * sorted by city and then date"). Since 0.10.0 a feed can list in date
 * order only instead, with the town after the venue (owner, 2026-12-27:
 * "The columbus one can be sorted by date. since it's all in the same city
 * but the regional one should be by city then date"); since 0.12.0 that list
 * has a heading for each day. Owner, 2026-12-27, asked how events already on
 * the calendar get to Telegram ("Do we have a once a week post for events
 * for the coming week?") and chose a weekly roundup post.
 *
 * Text only (a list of a week's flyers would be dozens of pictures), with
 * link previews off. A long week is split into several posts, each under
 * Telegram's 4,096 characters, never in the middle of an event's line.
 */
defined( 'ABSPATH' ) || exit;

final class CTI_Announce_Roundup_Format {

	/**
	 * @param array $feed   A feed from CTI_Announce_Config.
	 * @param array $events cec_get_public_event() results, in start order.
	 * @param int   $from   Start of the week (Unix time).
	 * @param int   $to     End of the week (Unix time, not included).
	 * @return string[] The posts, in order (HTML).
	 */
	public static function messages( $feed, $events, $from, $to ) {
		$head = '🗓 <b>' . CTI_Announce_Format::esc( $feed['label'] . ' events this week' ) . '</b>' . "\n" . CTI_Announce_Format::esc( self::range( $from, $to ) );
		$foot = '🔗 <a href="' . CTI_Announce_Format::esc( CTI_Announce_Config::link( $feed ) ) . '">Full calendar on ' . CTI_Announce_Format::esc( self::domain() ) . '</a>' . "\n" . 'New events are posted here as they are added.' . self::support_line();

		// Units that are never split: each city's first event carries the
		// city's heading with it.
		$units = array();
		if ( isset( $feed['order'] ) && 'date' === $feed['order'] ) {
			// 0.12.0: a heading for each day, then that day's events by time
			// (owner, 2026-12-27: "**Thu, Dec 31** / 8:00 pm Event Name/Location").
			$day = '';
			foreach ( self::by_date( $events ) as $e ) {
				$this_day = date_i18n( 'D, M j', strtotime( $e['start_raw'] ) );
				$line     = self::day_line( $e, $feed['label'] );
				$units[]  = $this_day !== $day ? "\n" . '<b>' . CTI_Announce_Format::esc( $this_day ) . '</b>' . "\n" . $line : $line;
				$day      = $this_day;
			}
		} else {
			foreach ( self::by_city( $events ) as $city => $list ) {
				foreach ( $list as $i => $e ) {
					$line    = self::line( $e );
					$units[] = 0 === $i ? "\n" . '<b>📍 ' . CTI_Announce_Format::esc( $city ) . '</b>' . "\n" . $line : $line;
				}
			}
		}

		$messages = array();
		$body     = '';
		foreach ( $units as $unit ) {
			$candidate = '' === $body ? $unit : $body . "\n" . $unit;
			$first     = ! $messages;
			$size      = CTI_Announce_Format::visible_length( ( $first ? $head : self::continued( $head ) ) . "\n" . $candidate . "\n\n" . $foot );
			if ( '' !== $body && $size > CTI_Announce_Format::TEXT_LIMIT ) {
				$messages[] = ( $first ? $head : self::continued( $head ) ) . "\n" . $body;
				$body       = self::heading_again( $unit, $body );
				continue;
			}
			$body = $candidate;
		}
		$messages[] = ( $messages ? self::continued( $head ) : $head ) . "\n" . $body . "\n\n" . $foot;
		return $messages;
	}

	/**
	 * The support line at the very end (0.8.0): the text from Settings and
	 * a link to the mental health support page. Owner, 2026-12-27: "add a
	 * line of if you need assistance or help with mental or family issues
	 * and direct to the mental health page".
	 */
	public static function support_line() {
		$all  = CTI_Announce_Config::all();
		$text = trim( (string) $all['support_text'] );
		$url  = CTI_Announce_Config::support_url();
		if ( '' === $text || '' === $url ) {
			return '';
		}
		return "\n\n" . '💜 ' . CTI_Announce_Format::esc( $text ) . ' <a href="' . CTI_Announce_Format::esc( $url ) . '">Find support and crisis lines</a>';
	}

	/**
	 * Events grouped by city: cities A–Z, then "Online", then events with
	 * no city; each city's events in date and time order.
	 *
	 * @return array[] City name => events.
	 */
	public static function by_city( $events ) {
		$groups = array();
		foreach ( $events as $e ) {
			$online = isset( $e['location_mode'] ) && 'online' === $e['location_mode'];
			$city   = $online ? 'Online' : trim( isset( $e['city'] ) ? (string) $e['city'] : '' );
			$city   = '' !== $city ? $city : 'Other places';
			// The same city spelled in different cases is one group.
			foreach ( array_keys( $groups ) as $k ) {
				if ( 0 === strcasecmp( $k, $city ) ) {
					$city = $k;
					break;
				}
			}
			$groups[ $city ][] = $e;
		}
		uksort(
			$groups,
			static function ( $a, $b ) {
				$rank = static function ( $c ) {
					return 'Other places' === $c ? 2 : ( 'Online' === $c ? 1 : 0 );
				};
				return $rank( $a ) - $rank( $b ) ?: strcasecmp( $a, $b );
			}
		);
		foreach ( $groups as &$list ) {
			usort(
				$list,
				static function ( $a, $b ) {
					return strcmp( (string) $a['start_raw'], (string) $b['start_raw'] );
				}
			);
		}
		unset( $list );
		return $groups;
	}

	/** Every event in date and time order (0.10.0). */
	public static function by_date( $events ) {
		$events = array_values( $events );
		usort(
			$events,
			static function ( $a, $b ) {
				return strcmp( (string) $a['start_raw'], (string) $b['start_raw'] );
			}
		);
		return $events;
	}

	/** "• Tue, Dec 29 · 7:00 pm  Title — Venue" (title linked to its page), under a city heading. */
	public static function line( $e ) {
		$title = '' !== (string) $e['title_plain'] ? $e['title_plain'] : $e['title'];
		$when  = date_i18n( 'D, M j', strtotime( $e['start_raw'] ) ) . ' · ' . self::time( $e );
		$out   = '• <b>' . CTI_Announce_Format::esc( $when ) . '</b> <a href="' . CTI_Announce_Format::esc( $e['permalink'] ) . '">' . CTI_Announce_Format::esc( $title ) . '</a>';
		$venue = self::venue( $e );
		return $out . ( '' !== $venue ? ' — ' . CTI_Announce_Format::esc( $venue ) : '' );
	}

	/** "7:00 pm", "All day" or "Times vary". */
	private static function time( $e ) {
		$mode = isset( $e['display_time_mode'] ) ? $e['display_time_mode'] : 'exact';
		if ( 'all_day' === $mode ) {
			return 'All day';
		}
		if ( 'varies' === $mode ) {
			return 'Times vary';
		}
		return date_i18n( 'g:i a', strtotime( $e['start_raw'] ) );
	}

	/** The venue's name, '' when there's no saved venue or it's online (the city heading says where). */
	private static function venue( $e ) {
		if ( isset( $e['location_mode'] ) && 'online' === $e['location_mode'] ) {
			return '';
		}
		$venue   = isset( $e['venue_name'] ) ? html_entity_decode( (string) $e['venue_name'], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : '';
		$address = isset( $e['address'] ) ? (string) $e['address'] : '';
		if ( '' !== $address && 0 === strcasecmp( trim( $venue ), trim( $address ) ) ) {
			$venue = ''; // No saved venue: the calendar shows the address as its name.
		}
		return trim( $venue );
	}

	/**
	 * A line under a day heading (0.12.0): "8:00 pm  Title — Venue, Town";
	 * the day is in the heading. The town is left out for the feed's own
	 * city ($area), and online events say "Online".
	 */
	public static function day_line( $e, $area ) {
		$title = '' !== (string) $e['title_plain'] ? $e['title_plain'] : $e['title'];
		$where = implode( ', ', array_filter( array( self::venue( $e ), self::town( $e, $area ) ), 'strlen' ) );
		return CTI_Announce_Format::esc( self::time( $e ) ) . '  <a href="' . CTI_Announce_Format::esc( $e['permalink'] ) . '">' . CTI_Announce_Format::esc( $title ) . '</a>' . ( '' !== $where ? ' — ' . CTI_Announce_Format::esc( $where ) : '' );
	}

	/** The town for a line under a day heading: '' for the feed's own city or no city, "Online" online. */
	private static function town( $e, $area ) {
		if ( isset( $e['location_mode'] ) && 'online' === $e['location_mode'] ) {
			return 'Online';
		}
		$city = trim( isset( $e['city'] ) ? (string) $e['city'] : '' );
		return 0 === strcasecmp( $city, trim( (string) $area ) ) ? '' : $city;
	}

	/** "Tue, Dec 29 – Mon, Jan 4". */
	private static function range( $from, $to ) {
		$tz    = wp_timezone();
		$start = ( new DateTime( '@' . (int) $from ) )->setTimezone( $tz );
		$end   = ( new DateTime( '@' . ( (int) $to - 1 ) ) )->setTimezone( $tz );
		return $start->format( 'D, M j' ) . ' – ' . $end->format( 'D, M j' );
	}

	private static function continued( $head ) {
		return $head . ' (continued)';
	}

	/**
	 * A unit that starts a new post in the middle of a city gets that
	 * city's heading again, so every post reads on its own.
	 */
	private static function heading_again( $unit, $body ) {
		if ( 0 === strpos( $unit, "\n<b>" ) ) {
			return $unit;
		}
		if ( preg_match_all( '#\n<b>([^<]+)</b>\n#', $body, $m ) && $m[1] ) {
			return "\n" . '<b>' . end( $m[1] ) . '</b>' . "\n" . $unit;
		}
		return $unit;
	}

	private static function domain() {
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		return $host ? preg_replace( '/^www\./', '', $host ) : wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	}
}
