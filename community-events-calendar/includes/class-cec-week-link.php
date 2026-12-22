<?php
/**
 * One-week links for the events list (1.55.0).
 *
 * `[cec_events]` already keeps its date-range filter in the page address
 * (`?cec_date_range=this_week`), but "this week" moves with the day the link
 * is opened. A weekly social post needs a link that always opens the same
 * seven days, so the date-range filter also accepts `week-YYYY-MM-DD`: the
 * seven days starting on that date, in the site's time zone. Example:
 * `/community-events/?cec_date_range=week-2026-12-28` = Dec 28 to Jan 3.
 *
 * The week starts on the date given (no snapping to the First Day of Week
 * setting), so whoever makes the link decides exactly which days it covers.
 * Events that have already ended are still left out, as in every other
 * date range, so a link opened mid-week shows what is still to come.
 *
 * This class only reads and labels the value. `CEC_Shortcodes` uses it to
 * accept the value, show it in the filter, and bound the query.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEC_Week_Link {

	const PREFIX = 'week-';

	/**
	 * The week a date-range value names.
	 *
	 * @param string $range A `cec_date_range` value.
	 * @return array|null `start` and `end` as DateTimeImmutable in the site's
	 *                    time zone (00:00 on the first day, 23:59:59 on the
	 *                    seventh), or null when $range is not a valid week.
	 */
	public static function parse( $range ) {
		if ( ! is_string( $range ) || ! preg_match( '/^week-(\d{4})-(\d{2})-(\d{2})$/', $range, $m ) ) {
			return null;
		}
		if ( ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return null;
		}
		$start = new DateTimeImmutable( $m[1] . '-' . $m[2] . '-' . $m[3] . ' 00:00:00', wp_timezone() );
		return array(
			'start' => $start,
			'end'   => $start->modify( '+6 days' )->setTime( 23, 59, 59 ),
		);
	}

	/**
	 * Whether a date-range value is a valid week link.
	 *
	 * @param string $range A `cec_date_range` value.
	 * @return bool
	 */
	public static function is_week( $range ) {
		return null !== self::parse( $range );
	}

	/**
	 * The filter label for a week, e.g. "Week of Dec 28 – Jan 3".
	 *
	 * @param string $range A valid week value.
	 * @return string Empty when $range is not a valid week.
	 */
	public static function label( $range ) {
		$week = self::parse( $range );
		if ( ! $week ) {
			return '';
		}
		$same_month = $week['start']->format( 'Y-m' ) === $week['end']->format( 'Y-m' );
		return sprintf(
			/* translators: 1: first day, e.g. "Dec 28"; 2: last day, e.g. "Jan 3" or "3". */
			__( 'Week of %1$s – %2$s', 'cec' ),
			wp_date( 'M j', $week['start']->getTimestamp(), wp_timezone() ),
			wp_date( $same_month ? 'j' : 'M j', $week['end']->getTimestamp(), wp_timezone() )
		);
	}

	/**
	 * Meta-query clauses that keep only events overlapping the week.
	 *
	 * `_cec_start` / `_cec_end` are stored as local "Y-m-d\TH:i" strings, so
	 * the bounds are compared as strings in the same form.
	 *
	 * @param string $range A valid week value.
	 * @return array Clauses to append to a WP_Query meta_query (AND).
	 */
	public static function meta_clauses( $range ) {
		$week = self::parse( $range );
		if ( ! $week ) {
			return array();
		}
		$start = $week['start']->format( 'Y-m-d\TH:i' );
		$end   = $week['end']->format( 'Y-m-d\TH:i' );
		return array(
			// Starts before the week is over...
			array(
				'key'     => '_cec_start',
				'value'   => $end,
				'compare' => '<=',
			),
			// ...and is still running when the week begins.
			array(
				'relation' => 'OR',
				array(
					'key'     => '_cec_end',
					'value'   => $start,
					'compare' => '>=',
				),
				array(
					'relation' => 'AND',
					array(
						'key'     => '_cec_end',
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => '_cec_start',
						'value'   => $start,
						'compare' => '>=',
					),
				),
			),
		);
	}
}
