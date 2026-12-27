<?php
/**
 * The weekly roundup post (0.7.0): every event in a feed's area for the
 * coming week, by day, each with its time, linked title and place, then a
 * link to the calendar. Owner, 2026-12-27, asked how events already on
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

		// Units that are never split: each day's first event carries the
		// day's heading with it.
		$units = array();
		$day   = '';
		foreach ( $events as $e ) {
			$this_day = substr( (string) $e['start_raw'], 0, 10 );
			$line     = self::line( $e );
			if ( $this_day !== $day ) {
				$day  = $this_day;
				$line = "\n" . '<b>' . CTI_Announce_Format::esc( date_i18n( 'l, F j', strtotime( $e['start_raw'] ) ) ) . '</b>' . "\n" . $line;
			}
			$units[] = $line;
		}

		$messages = array();
		$body     = '';
		foreach ( $units as $unit ) {
			$candidate = '' === $body ? $unit : $body . "\n" . $unit;
			$first     = ! $messages;
			$size      = CTI_Announce_Format::visible_length( ( $first ? $head : self::continued( $head ) ) . "\n" . $candidate . "\n\n" . $foot );
			if ( '' !== $body && $size > CTI_Announce_Format::TEXT_LIMIT ) {
				$messages[] = ( $first ? $head : self::continued( $head ) ) . "\n" . $body;
				$body       = self::day_again( $unit, $body );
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

	/** "• 7:00 pm  Title — Venue, City" (title linked to its page). */
	public static function line( $e ) {
		$title = '' !== (string) $e['title_plain'] ? $e['title_plain'] : $e['title'];
		$out   = '• <b>' . CTI_Announce_Format::esc( self::time( $e ) ) . '</b> <a href="' . CTI_Announce_Format::esc( $e['permalink'] ) . '">' . CTI_Announce_Format::esc( $title ) . '</a>';
		$where = self::where( $e );
		return $out . ( '' !== $where ? ' — ' . CTI_Announce_Format::esc( $where ) : '' );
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

	/** "Venue, City", "City" or "Online". */
	private static function where( $e ) {
		if ( isset( $e['location_mode'] ) && 'online' === $e['location_mode'] ) {
			return 'Online';
		}
		$venue   = isset( $e['venue_name'] ) ? html_entity_decode( (string) $e['venue_name'], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : '';
		$address = isset( $e['address'] ) ? (string) $e['address'] : '';
		if ( '' !== $address && 0 === strcasecmp( trim( $venue ), trim( $address ) ) ) {
			$venue = ''; // No saved venue: the calendar shows the address as its name.
		}
		$city = isset( $e['city'] ) ? (string) $e['city'] : '';
		return implode( ', ', array_filter( array( trim( $venue ), $city ) ) );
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
	 * A unit that starts a new post in the middle of a day gets that day's
	 * heading again, so every post reads on its own.
	 */
	private static function day_again( $unit, $body ) {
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
