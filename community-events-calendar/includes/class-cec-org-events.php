<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * An organization's coming events, one row per series (1.60.0).
 *
 * Shared by the FAQ on a group's page (CEC_Org_Faq), its search title and
 * description (CEC_Org_Seo) and the Organizations page FAQ
 * (CEC_Orgs_Faq_Shortcode), so all three state the same dates.
 *
 * Only published, not cancelled events that haven't ended. A repeating
 * series is listed once (its next date) with a plain-words schedule, e.g.
 * "every Wednesday" or "the 3rd Friday of each month".
 */
class CEC_Org_Events {

	/** @var array Rows already worked out in this request, by "term:limit". */
	private static $cache = array();

	/**
	 * @return array[] CEC_Event_Helper::data() rows plus 'repeats' (bool)
	 *                 and 'schedule' (string, '' for one-off events).
	 */
	public static function upcoming( $term_id, $limit = 5 ) {
		$term_id = (int) $term_id;
		$key     = $term_id . ':' . (int) $limit;
		if ( isset( self::$cache[ $key ] ) ) {
			return self::$cache[ $key ];
		}
		$now   = current_time( 'Y-m-d\TH:i' );
		$from  = gmdate( 'Y-m-d\TH:i', current_time( 'timestamp' ) - DAY_IN_SECONDS );
		$posts = get_posts(
			array(
				'post_type'      => 'cec_event',
				'post_status'    => 'publish',
				'posts_per_page' => 200,
				'no_found_rows'  => true,
				'tax_query'      => array( array( 'taxonomy' => 'cec_partner_org', 'terms' => $term_id ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_key'       => '_cec_start', // phpcs:ignore WordPress.DB.SlowDBQuery
				'orderby'        => 'meta_value',
				'order'          => 'ASC',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					array(
						'key'     => '_cec_start',
						'value'   => $from,
						'compare' => '>=',
					),
				),
			)
		);
		$seen = array();
		$out  = array();
		foreach ( $posts as $p ) {
			// Started up to a day ago: still listed only while it's running.
			$start = (string) get_post_meta( $p->ID, '_cec_start', true );
			$end   = (string) get_post_meta( $p->ID, '_cec_end', true );
			if ( ( '' !== $end && $end >= $start ? $end : $start ) < $now ) {
				continue;
			}
			if ( 'cancelled' === get_post_meta( $p->ID, '_cec_event_status', true ) ) {
				continue;
			}
			$series = CEC_Recurrence::is_occurrence( $p->ID ) ? CEC_Recurrence::get_parent_id( $p->ID ) : $p->ID;
			if ( isset( $seen[ $series ] ) ) {
				continue;
			}
			$data             = CEC_Event_Helper::data( $p->ID );
			$data['schedule'] = self::schedule( $series );
			$data['repeats']  = '' !== $data['schedule'];
			$seen[ $series ]  = true;
			$out[]            = $data;
			if ( count( $out ) >= $limit ) {
				break;
			}
		}
		self::$cache[ $key ] = $out;
		return $out;
	}

	/** The next one, or null. */
	public static function next( $term_id ) {
		$rows = self::upcoming( $term_id, 1 );
		return $rows ? $rows[0] : null;
	}

	/** Forget rows worked out earlier in this request (tests, long runs). */
	public static function flush() {
		self::$cache = array();
	}

	/**
	 * A series' schedule in plain words, or '' when the event doesn't repeat.
	 * "every Wednesday", "monthly on the 12th", "the 3rd Friday of each month".
	 */
	public static function schedule( $series_id ) {
		$rule = (string) get_post_meta( $series_id, '_cec_recurrence_rule', true );
		if ( '' === $rule || 'none' === $rule ) {
			return '';
		}
		$start_ts = strtotime( (string) get_post_meta( $series_id, '_cec_start', true ) );
		if ( ! $start_ts ) {
			return '';
		}
		$days = array( __( 'Sunday', 'cec' ), __( 'Monday', 'cec' ), __( 'Tuesday', 'cec' ), __( 'Wednesday', 'cec' ), __( 'Thursday', 'cec' ), __( 'Friday', 'cec' ), __( 'Saturday', 'cec' ) );
		if ( 'weekly' === $rule ) {
			/* translators: %s: weekday, e.g. Wednesday */
			return sprintf( __( 'every %s', 'cec' ), $days[ (int) gmdate( 'w', $start_ts ) ] );
		}
		if ( 'monthly_date' === $rule ) {
			/* translators: %s: day of the month, e.g. 12th */
			return sprintf( __( 'monthly on the %s', 'cec' ), gmdate( 'jS', $start_ts ) );
		}
		if ( 'monthly_weekday' === $rule ) {
			$names    = array( 0 => __( 'last', 'cec' ), 1 => __( '1st', 'cec' ), 2 => __( '2nd', 'cec' ), 3 => __( '3rd', 'cec' ), 4 => __( '4th', 'cec' ) );
			$ordinals = array();
			foreach ( CEC_Recurrence::get_ordinals( $series_id, $start_ts ) as $o ) {
				if ( isset( $names[ $o ] ) ) {
					$ordinals[] = $names[ $o ];
				}
			}
			$weekdays = array();
			foreach ( CEC_Recurrence::get_weekdays( $series_id, $start_ts ) as $w ) {
				if ( isset( $days[ $w ] ) ) {
					$weekdays[] = $days[ $w ];
				}
			}
			if ( ! $ordinals || ! $weekdays ) {
				return '';
			}
			/* translators: 1: week(s) of the month, e.g. "1st and 3rd"; 2: weekday(s), e.g. Friday */
			return sprintf( __( 'the %1$s %2$s of each month', 'cec' ), self::join( $ordinals ), self::join( $weekdays ) );
		}
		return '';
	}

	/** "a", "a and b", "a, b and c". */
	public static function join( $items ) {
		$items = array_values( $items );
		if ( count( $items ) < 2 ) {
			return (string) ( $items ? $items[0] : '' );
		}
		$last = array_pop( $items );
		/* translators: 1: list of items, 2: the last item */
		return sprintf( __( '%1$s and %2$s', 'cec' ), implode( ', ', $items ), $last );
	}

	/** "Mon, Jan 5" (and the year when it isn't this year). */
	public static function short_date( $data ) {
		if ( empty( $data['start_ts'] ) ) {
			return '';
		}
		$same_year = gmdate( 'Y', $data['start_ts'] ) === current_time( 'Y' );
		return date_i18n( $same_year ? 'D, M j' : 'D, M j, Y', $data['start_ts'] );
	}

	/** "Slammers Bar, Columbus, OH", "online" or ''. */
	public static function place( $data ) {
		if ( 'online' === $data['location_mode'] ) {
			return __( 'online', 'cec' );
		}
		$venue = trim( html_entity_decode( (string) $data['venue_name'], ENT_QUOTES, 'UTF-8' ) );
		$city  = trim( (string) $data['city'] );
		$state = trim( (string) $data['region'] );
		$town  = implode( ', ', array_filter( array( $city, $state ) ) );
		if ( '' !== $venue && '' !== $town && false === stripos( $venue, $city ? $city : $town ) ) {
			return $venue . ', ' . $town;
		}
		return '' !== $venue ? $venue : $town;
	}
}
