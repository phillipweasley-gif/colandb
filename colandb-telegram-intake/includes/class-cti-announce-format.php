<?php
/**
 * The Telegram post for a new event (0.5.0; one post per event with its
 * flyer since 0.6.0), in Telegram's HTML style. Owner, 2026-12-27: "It
 * should post the flyer and all the pertinent details along with a link to
 * the colandb.com post", and "Much like the template we used for CLC we
 * should post the details in a consistent format that's easy to follow.
 * So, Poster/Image or Logo of the host (Flyer should be the default), then
 * the event details, then the link to the event".
 *
 * Picture: the event's flyer, else its host organization's logo. With a
 * picture the details are its caption (Telegram allows 1,024 characters,
 * so "About" is shortened to fit). With neither, a text post with a
 * preview of the event page.
 */
defined( 'ABSPATH' ) || exit;

final class CTI_Announce_Format {

	const CAPTION_LIMIT = 1000; // Telegram: 1,024 characters of caption text.
	const TEXT_LIMIT    = 4000; // Telegram: 4,096 characters of message text.

	/**
	 * @param array $e cec_get_public_event() result.
	 * @return array [ 'text' => HTML, 'photo' => image URL or '', 'preview_url' => URL or '' ].
	 */
	public static function event_post( $e ) {
		$photo = ! empty( $e['image_url'] ) ? (string) $e['image_url'] : ( ! empty( $e['host_logo_url'] ) ? (string) $e['host_logo_url'] : '' );
		$limit = '' !== $photo ? self::CAPTION_LIMIT : self::TEXT_LIMIT;
		$head  = self::details( $e );
		$tail  = '🔗 <a href="' . self::esc( $e['permalink'] ) . '">Full details on ' . self::esc( self::domain() ) . '</a>';
		$about = self::plain( isset( $e['summary'] ) ? $e['summary'] : '' );
		// Shorten "About" (never the details or the link) to fit.
		$room = $limit - self::visible_length( $head . "\n📝 About: \n\n" . $tail ) - 2;
		if ( '' !== $about && $room < mb_strlen( $about ) ) {
			$about = $room > 40 ? rtrim( mb_substr( $about, 0, $room - 1 ) ) . '…' : '';
		}
		$text = $head . ( '' !== $about ? "\n📝 <b>About:</b> " . self::esc( $about ) : '' ) . "\n\n" . $tail;
		return array(
			'text'        => $text,
			'photo'       => $photo,
			'preview_url' => '' === $photo ? (string) $e['permalink'] : '',
		);
	}

	/** The same post without the picture, if Telegram can't fetch it. */
	public static function without_photo( $e ) {
		$plain                = self::event_post( array_merge( $e, array( 'image_url' => '', 'host_logo_url' => '' ) ) );
		$plain['preview_url'] = (string) $e['permalink'];
		return $plain;
	}

	/** A sample post for the "Send a test post" button. */
	public static function test_message( $feed ) {
		return array(
			'text'        => '🧪 <b>Test post from ' . self::esc( self::site() ) . '</b>' . "\n\n" . 'New events in “' . self::esc( $feed['label'] ) . '” (' . self::esc( CTI_Announce_Config::describe( $feed ) ) . ') will be posted here when they are published on the calendar.',
			'photo'       => '',
			'preview_url' => '',
		);
	}

	/**
	 * The details, in the order and with the labels of the Event Board's
	 * pinned "How to post an event" template (Title, Date, Time, Venue,
	 * Address, Host, Price, Tickets or info, About), so posts look alike.
	 */
	private static function details( $e ) {
		$title = '' !== (string) $e['title_plain'] ? $e['title_plain'] : $e['title'];
		$lines = array( '<b>' . self::esc( $title ) . '</b>', '' );
		$add   = static function ( $icon, $label, $value ) use ( &$lines ) {
			$value = self::plain( $value );
			if ( '' !== $value ) {
				$lines[] = $icon . ' <b>' . $label . ':</b> ' . self::esc( $value );
			}
		};
		$add( '📅', 'Date', self::date_line( $e ) );
		$add( '⏰', 'Time', self::time_line( $e ) );
		$online = isset( $e['location_mode'] ) && 'online' === $e['location_mode'];
		if ( $online ) {
			$add( '📍', 'Venue', 'Online' );
		} else {
			$venue   = isset( $e['venue_name'] ) ? self::plain( $e['venue_name'] ) : '';
			$address = isset( $e['address'] ) ? self::plain( $e['address'] ) : '';
			if ( 0 === strcasecmp( $venue, $address ) ) {
				$venue = ''; // No saved venue: the calendar shows the address as its name.
			}
			$add( '📍', 'Venue', ( isset( $e['location_mode'] ) && 'hybrid' === $e['location_mode'] ) ? trim( $venue . ' (and online)' ) : $venue );
			$place   = isset( $e['city_region_country'] ) ? self::plain( $e['city_region_country'] ) : '';
			if ( '' !== $place && '' !== $e['city'] && false === stripos( $address, (string) $e['city'] ) ) {
				$address = '' !== $address ? $address . ', ' . $place : $place;
			}
			$add( '🗺', 'Address', $address );
		}
		$add( '👥', 'Host', isset( $e['host_name'] ) ? $e['host_name'] : ( isset( $e['host_org_name'] ) ? $e['host_org_name'] : '' ) );
		$add( '💵', 'Price', isset( $e['admission_label'] ) ? $e['admission_label'] : '' );
		$link = ! empty( $e['ticket_url'] ) ? $e['ticket_url'] : ( ! empty( $e['official_website_url'] ) ? $e['official_website_url'] : '' );
		if ( '' !== $link ) {
			$lines[] = '🎟 <b>Tickets or info:</b> <a href="' . self::esc( $link ) . '">' . self::esc( self::short_url( $link ) ) . '</a>';
		}
		return implode( "\n", $lines );
	}

	/** "Saturday, January 3, 2027", or "Fri, Jul 31 – Sun, Aug 2, 2027" for several days. */
	public static function date_line( $e ) {
		if ( empty( $e['start_raw'] ) ) {
			return '';
		}
		$start = strtotime( $e['start_raw'] );
		$end   = ! empty( $e['end_raw'] ) ? strtotime( $e['end_raw'] ) : 0;
		$mode  = isset( $e['display_time_mode'] ) ? $e['display_time_mode'] : 'exact';
		if ( $end && 'all_day' === $mode && '00:00' === date( 'H:i', $end ) && $end > $start ) { // phpcs:ignore WordPress.DateTime.RestrictedFunctions.date_date
			$end -= DAY_IN_SECONDS; // A run of whole days ends the day before midnight.
		}
		// An end before 6 am the next day is a late night, not a second day.
		$multi = $end && date( 'Y-m-d', $start ) !== date( 'Y-m-d', $end ) && ( $end - $start > DAY_IN_SECONDS || (int) date( 'G', $end ) >= 6 ); // phpcs:ignore WordPress.DateTime.RestrictedFunctions.date_date
		if ( ! $multi ) {
			return date_i18n( 'l, F j, Y', $start );
		}
		return date_i18n( date( 'Y', $start ) === date( 'Y', $end ) ? 'D, M j' : 'D, M j, Y', $start ) . ' – ' . date_i18n( 'D, M j, Y', $end ); // phpcs:ignore WordPress.DateTime.RestrictedFunctions.date_date
	}

	/** "8:00 pm – 11:00 pm EST", "8:00 pm EST", "All day", "Schedule varies". */
	public static function time_line( $e ) {
		if ( empty( $e['start_raw'] ) ) {
			return '';
		}
		$mode = isset( $e['display_time_mode'] ) ? $e['display_time_mode'] : 'exact';
		if ( 'all_day' === $mode ) {
			return 'All day';
		}
		if ( 'varies' === $mode ) {
			return 'Schedule varies';
		}
		$tz   = ! empty( $e['timezone_abbr'] ) ? ' ' . $e['timezone_abbr'] : '';
		$line = date_i18n( 'g:i a', strtotime( $e['start_raw'] ) );
		if ( 'exact' === $mode && ! empty( $e['end_raw'] ) ) {
			$line .= ' – ' . date_i18n( 'g:i a', strtotime( $e['end_raw'] ) );
		}
		return $line . $tz;
	}

	/** "tickets.example.com/leather-social" for a link's text. */
	private static function short_url( $url ) {
		$short = preg_replace( '#^https?://(www\.)?#i', '', (string) $url );
		$short = preg_replace( '/[?#].*$/', '', $short );
		$short = rtrim( $short, '/' );
		return mb_strlen( $short ) > 45 ? mb_substr( $short, 0, 44 ) . '…' : $short;
	}

	/** Length as Telegram counts it: the text without the HTML tags and entities. */
	public static function visible_length( $html ) {
		return mb_strlen( html_entity_decode( preg_replace( '/<[^>]+>/', '', $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	private static function site() {
		return wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	}

	private static function domain() {
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		return $host ? preg_replace( '/^www\./', '', $host ) : self::site();
	}

	/**
	 * Site text (which can hold entities like &#8211;) as plain text. Tags
	 * are not stripped: these fields are plain text, and stripping would cut
	 * a title like "R&B <3 Night" at the "<".
	 */
	private static function plain( $text ) {
		return trim( preg_replace( '/\s+/u', ' ', html_entity_decode( (string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
	}

	/** Escapes for Telegram's HTML style. */
	public static function esc( $text ) {
		return str_replace( array( '&', '<', '>', '"' ), array( '&amp;', '&lt;', '&gt;', '&quot;' ), self::plain( $text ) );
	}
}
