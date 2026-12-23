<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Repeating events through the intake API (1.58.0).
 *
 * Lets cec_intake_create_event() / update_event() (and so the
 * /cec/v1/intake/events routes) make a pending event a weekly or monthly
 * series, the same way the five forms do: the rule goes in the series
 * root's meta and CEC_Recurrence::update_series() makes the dates.
 *
 * Keys: cec_recurrence_rule (none|weekly|monthly_date|monthly_weekday),
 * cec_recurrence_until (Y-m-d, required with a rule), and for
 * monthly_weekday optionally cec_recurrence_ordinals (0-4, 0 = last) and
 * cec_recurrence_weekdays (0-6, 0 = Sunday).
 *
 * Publishing a series root emails subscribers once for the whole series
 * (CEC_Subscribers skips occurrences); the dates follow the root's status
 * through CEC_Recurrence::cascade_status().
 */
class CEC_Intake_Recurrence {

	const RULES = array( 'none', 'weekly', 'monthly_date', 'monthly_weekday' );

	/** The keys this class reads, for callers that list accepted fields. */
	const KEYS = array( 'cec_recurrence_rule', 'cec_recurrence_until', 'cec_recurrence_ordinals', 'cec_recurrence_weekdays' );

	/**
	 * @return true|WP_Error
	 */
	public static function validate( $f ) {
		if ( ! isset( $f['cec_recurrence_rule'] ) ) {
			foreach ( array( 'cec_recurrence_until', 'cec_recurrence_ordinals', 'cec_recurrence_weekdays' ) as $key ) {
				if ( isset( $f[ $key ] ) ) {
					/* translators: %s: field name */
					return new WP_Error( 'cec_intake_recurrence', sprintf( __( '%s needs cec_recurrence_rule in the same request.', 'cec' ), $key ) );
				}
			}
			return true;
		}
		$rule = (string) $f['cec_recurrence_rule'];
		if ( ! in_array( $rule, self::RULES, true ) ) {
			/* translators: %s: the value given */
			return new WP_Error( 'cec_intake_recurrence', sprintf( __( 'cec_recurrence_rule cannot be "%s".', 'cec' ), $rule ) );
		}
		if ( 'none' === $rule ) {
			return true;
		}
		$until = isset( $f['cec_recurrence_until'] ) ? (string) $f['cec_recurrence_until'] : '';
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $until ) || ! strtotime( $until ) ) {
			return new WP_Error( 'cec_intake_recurrence', __( 'A repeating event needs cec_recurrence_until (Y-m-d).', 'cec' ) );
		}
		foreach ( array( 'cec_recurrence_ordinals' => array( 0, 4 ), 'cec_recurrence_weekdays' => array( 0, 6 ) ) as $key => $range ) {
			if ( ! isset( $f[ $key ] ) ) {
				continue;
			}
			if ( 'monthly_weekday' !== $rule ) {
				/* translators: %s: field name */
				return new WP_Error( 'cec_intake_recurrence', sprintf( __( '%s only goes with monthly_weekday.', 'cec' ), $key ) );
			}
			foreach ( (array) $f[ $key ] as $v ) {
				if ( ! is_numeric( $v ) || (int) $v < $range[0] || (int) $v > $range[1] ) {
					/* translators: 1: field name, 2: lowest, 3: highest */
					return new WP_Error( 'cec_intake_recurrence', sprintf( __( '%1$s takes whole numbers from %2$d to %3$d.', 'cec' ), $key, $range[0], $range[1] ) );
				}
			}
		}
		return true;
	}

	/**
	 * Saves the rule (when the request carries one) and makes or updates the
	 * dates; without a rule, an existing series' dates are brought up to
	 * date with the root. Call after the event's start, end and venue are
	 * saved. Occurrences never get a series of their own.
	 */
	public static function apply( $post_id, $f ) {
		if ( CEC_Recurrence::is_occurrence( $post_id ) ) {
			return;
		}
		if ( ! isset( $f['cec_recurrence_rule'] ) ) {
			// No new rule: an edit to an existing series root still reaches
			// its dates (title, text, venue, organizations set since, photo).
			$current = (string) get_post_meta( $post_id, '_cec_recurrence_rule', true );
			if ( '' !== $current && 'none' !== $current ) {
				CEC_Recurrence::update_series( $post_id );
			}
			return;
		}
		$rule = (string) $f['cec_recurrence_rule'];
		update_post_meta( $post_id, '_cec_recurrence_rule', $rule );
		if ( 'none' !== $rule ) {
			update_post_meta( $post_id, '_cec_recurrence_until', (string) $f['cec_recurrence_until'] );
		}
		if ( 'monthly_weekday' === $rule ) {
			$ordinals = isset( $f['cec_recurrence_ordinals'] ) ? array_map( 'intval', (array) $f['cec_recurrence_ordinals'] ) : array();
			$weekdays = isset( $f['cec_recurrence_weekdays'] ) ? array_map( 'intval', (array) $f['cec_recurrence_weekdays'] ) : array();
			update_post_meta( $post_id, '_cec_recurrence_ordinals', implode( ',', $ordinals ) );
			update_post_meta( $post_id, '_cec_recurrence_weekdays', implode( ',', $weekdays ) );
		}
		CEC_Recurrence::update_series( $post_id );
	}

	/** The series fields for event_fields(). */
	public static function fields( $post_id ) {
		$rule = (string) get_post_meta( $post_id, '_cec_recurrence_rule', true );
		$out  = array(
			'cec_recurrence_rule'  => '' === $rule ? 'none' : $rule,
			'cec_recurrence_until' => (string) get_post_meta( $post_id, '_cec_recurrence_until', true ),
		);
		if ( 'monthly_weekday' === $rule ) {
			foreach ( array( 'ordinals', 'weekdays' ) as $k ) {
				$v = (string) get_post_meta( $post_id, '_cec_recurrence_' . $k, true );
				$out[ 'cec_recurrence_' . $k ] = '' === $v ? array() : array_map( 'intval', explode( ',', $v ) );
			}
		}
		$out['occurrence_count'] = 0;
		if ( 'none' !== $out['cec_recurrence_rule'] && ! CEC_Recurrence::is_occurrence( $post_id ) ) {
			$out['occurrence_count'] = count(
				get_posts(
					array(
						'post_type'      => 'cec_event',
						'post_status'    => array( 'publish', 'future', 'pending', 'draft', 'cec_in_review' ),
						'posts_per_page' => -1,
						'fields'         => 'ids',
						'no_found_rows'  => true,
						'meta_key'       => '_cec_recurrence_parent_id', // phpcs:ignore WordPress.DB.SlowDBQuery
						'meta_value'     => $post_id, // phpcs:ignore WordPress.DB.SlowDBQuery
					)
				)
			);
		}
		return $out;
	}
}
