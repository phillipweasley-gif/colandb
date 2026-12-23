<?php
/**
 * Search titles and descriptions for single event pages.
 *
 * Yoast SEO (on colandb.com) gives every event the title "<Event> - <Site
 * name>" and uses the excerpt as the description, falling back to the
 * first words of the full description. Someone searching for "leather bar
 * night Columbus December" sees neither the date nor the city. This class
 * puts both in the title, and writes a description that starts with when
 * and where when the event has no short description of its own.
 *
 * An event whose SEO title or description was typed into Yoast's box by
 * hand keeps it: this only replaces the automatic ones. Without Yoast, the
 * same title goes through WordPress's own document_title_parts.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEC_Seo {

	/** Google shows about 155 characters of a description. */
	const DESCRIPTION_LENGTH = 155;

	public static function init() {
		add_filter( 'wpseo_title', array( __CLASS__, 'filter_title' ), 20 );
		add_filter( 'wpseo_opengraph_title', array( __CLASS__, 'filter_title' ), 20 );
		add_filter( 'wpseo_metadesc', array( __CLASS__, 'filter_description' ), 20 );
		add_filter( 'wpseo_opengraph_desc', array( __CLASS__, 'filter_description' ), 20 );
		add_filter( 'document_title_parts', array( __CLASS__, 'filter_title_parts' ), 20 );
	}

	/**
	 * The current request's event id, or 0 when this isn't a single event.
	 */
	private static function current_event_id() {
		if ( ! is_singular( 'cec_event' ) ) {
			return 0;
		}
		return (int) get_queried_object_id();
	}

	public static function filter_title( $title ) {
		$post_id = self::current_event_id();
		if ( ! $post_id || '' !== trim( (string) get_post_meta( $post_id, '_yoast_wpseo_title', true ) ) ) {
			return $title;
		}
		return self::event_title( $post_id );
	}

	/**
	 * Without Yoast, WordPress builds the <title> from these parts.
	 * Yoast replaces the whole title, so this only matters when it's off.
	 */
	public static function filter_title_parts( $parts ) {
		if ( defined( 'WPSEO_VERSION' ) ) {
			return $parts;
		}
		$post_id = self::current_event_id();
		if ( ! $post_id ) {
			return $parts;
		}
		$data = CEC_Event_Helper::data( $post_id );
		$parts['title'] = self::title_core( $data );
		$parts['site']  = self::brand();
		unset( $parts['tagline'] );
		return $parts;
	}

	public static function filter_description( $description ) {
		$post_id = self::current_event_id();
		if ( ! $post_id || '' !== trim( (string) get_post_meta( $post_id, '_yoast_wpseo_metadesc', true ) ) ) {
			return $description;
		}
		// A short description someone wrote for the event is the best
		// summary there is: keep it.
		if ( '' !== trim( (string) get_post_field( 'post_excerpt', $post_id, 'raw' ) ) ) {
			return $description;
		}
		$built = self::event_description( $post_id );
		return '' !== $built ? $built : $description;
	}

	/**
	 * "Christmas Eve Karaoke – Thu, Dec 24, 2026 · Columbus, OH | COL&B"
	 */
	public static function event_title( $post_id ) {
		$data = CEC_Event_Helper::data( $post_id );
		return self::title_core( $data ) . ' | ' . self::brand();
	}

	private static function title_core( $data ) {
		$title = $data['title_plain'];
		$bits  = array();
		$date  = self::date_text( $data );
		if ( $date ) {
			$bits[] = $date;
		}
		$place = self::place_text( $data );
		if ( $place && false === stripos( $title, self::first_part( $place ) ) ) {
			$bits[] = $place;
		}
		return $bits ? $title . ' – ' . implode( ' · ', $bits ) : $title;
	}

	/**
	 * "Thu, Dec 24, 2026, 7 PM at Slammers Bar, Columbus, OH. <first words of the description>"
	 */
	public static function event_description( $post_id ) {
		$data = CEC_Event_Helper::data( $post_id );
		$when = self::when_short( $data );

		$where = '';
		if ( 'online' === $data['location_mode'] ) {
			$where = __( 'online', 'cec' );
		} else {
			$where = implode( ', ', array_filter( array( $data['venue_name'], self::place_text( $data ) ) ) );
		}

		$lead = trim( $when . ( $where ? ' ' . ( 'online' === $data['location_mode'] ? '' : __( 'at', 'cec' ) . ' ' ) . $where : '' ) );
		$lead = preg_replace( '/\s+/', ' ', $lead );
		$body = preg_replace( '/\s+/', ' ', CEC_Event_Helper::plain_text( $data['content'] ) );

		$text = $lead ? $lead . '.' : '';
		if ( $body ) {
			$text = trim( $text . ' ' . $body );
		}
		return self::trim_to( $text, self::DESCRIPTION_LENGTH );
	}

	/**
	 * "Thu, Dec 24, 2026, 7 PM": the date (or range) and start time used in
	 * descriptions. 1.60.0: public, for organization pages (CEC_Org_Seo).
	 */
	public static function when_short( $data ) {
		$when = self::date_text( $data );
		$time = self::time_text( $data );
		return $when && $time ? $when . ', ' . $time : $when;
	}

	/**
	 * When, in the event's own timezone:
	 * one day "Thu, Dec 24, 2026"; a weekend "Jan 22–24, 2027";
	 * across months "Jan 30 – Feb 1, 2027"; across years
	 * "Dec 31, 2026 – Jan 2, 2027". A night out that ends in the small
	 * hours of the next morning still counts as one day.
	 */
	private static function date_text( $data ) {
		$start = CEC_Event_Helper::local_datetime( $data['start_raw'], $data['timezone'] );
		if ( ! $start ) {
			return '';
		}
		$end      = CEC_Event_Helper::local_datetime( get_post_meta( $data['id'], '_cec_end', true ), $data['timezone'] );
		$last_day = $start;
		if ( $end && $end > $start ) {
			$last_day = $end;
			// Ends by 6 AM: the evening belongs to the day before.
			if ( (int) $end->format( 'G' ) < 6 || '00:00' === $end->format( 'H:i' ) ) {
				$last_day = $end->modify( '-1 day' );
			}
			if ( $last_day->format( 'Y-m-d' ) < $start->format( 'Y-m-d' ) ) {
				$last_day = $start;
			}
		}
		if ( $last_day->format( 'Y-m-d' ) === $start->format( 'Y-m-d' ) ) {
			return $start->format( 'D, M j, Y' );
		}
		if ( $last_day->format( 'Y-m' ) === $start->format( 'Y-m' ) ) {
			return $start->format( 'M j' ) . '–' . $last_day->format( 'j, Y' );
		}
		if ( $last_day->format( 'Y' ) === $start->format( 'Y' ) ) {
			return $start->format( 'M j' ) . ' – ' . $last_day->format( 'M j, Y' );
		}
		return $start->format( 'M j, Y' ) . ' – ' . $last_day->format( 'M j, Y' );
	}

	/** "7 PM" / "7:30 PM", only when the event shows a start time. */
	private static function time_text( $data ) {
		if ( ! in_array( $data['display_time_mode'], array( 'exact', 'start_only' ), true ) ) {
			return '';
		}
		$start = CEC_Event_Helper::local_datetime( $data['start_raw'], $data['timezone'] );
		if ( ! $start ) {
			return '';
		}
		return $start->format( '00' === $start->format( 'i' ) ? 'g A' : 'g:i A' );
	}

	/** "Columbus, OH", or "Online" for an online event. */
	private static function place_text( $data ) {
		if ( 'online' === $data['location_mode'] ) {
			return __( 'Online', 'cec' );
		}
		return implode( ', ', array_filter( array( trim( (string) $data['city'] ), trim( (string) $data['region'] ) ) ) );
	}

	private static function first_part( $place ) {
		$parts = explode( ',', $place );
		return trim( $parts[0] );
	}

	/**
	 * The short name to end titles with: Yoast's organization "alternate
	 * name" (COL&B on colandb.com), else the site name.
	 */
	public static function brand() {
		if ( class_exists( 'WPSEO_Options' ) ) {
			foreach ( array( 'company_alternate_name', 'alternate_website_name' ) as $key ) {
				$name = trim( (string) WPSEO_Options::get( $key, '' ) );
				if ( '' !== $name ) {
					return CEC_Event_Helper::plain_text( $name );
				}
			}
		}
		return CEC_Event_Helper::site_name();
	}

	/** Cut at a word boundary and add "…" when the text is too long. */
	public static function trim_to( $text, $max ) {
		$text = trim( (string) $text );
		if ( mb_strlen( $text ) <= $max ) {
			return $text;
		}
		$cut   = mb_substr( $text, 0, $max - 1 );
		$space = mb_strrpos( $cut, ' ' );
		if ( false !== $space && $space > $max / 2 ) {
			$cut = mb_substr( $cut, 0, $space );
		}
		return rtrim( $cut, " ,.;:–-" ) . '…';
	}
}
