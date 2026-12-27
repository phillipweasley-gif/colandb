<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The read-only integration API other plugins use to read public events
 * (added 1.26.0 for the member-planning plugin). Per the project brief,
 * the member plugin stores an event's ID only and reads current event data
 * through here every time, never copying title/date/location.
 *
 * Contract:
 * - Only a published cec_event is ever returned; anything else (draft,
 *   pending, in review, trashed, wrong post type, missing) returns null.
 *   A cancelled event is still published, so it is returned with
 *   event_status 'cancelled'; a past one with is_past true.
 * - Only fields already shown on the public event page are included —
 *   editorial fields (source URL, price-review flag) and RSVP data are not.
 * - Nothing here writes, and nothing in this plugin reads member data.
 *
 * 1.68.0 adds 'city', 'region' and 'country' (the place as the calendar's
 * Country / State / City filter reads it, CEC_Locations::for_event(), all ''
 * for online events) and 'image_url' (the event picture shown on its page,
 * '' when none), and 'location_detail' (the venue line shown under
 * "In Person & Online" for a hybrid event, else '').
 * 1.69.0 adds 'summary' (plain text, about 45 words: the excerpt, else the
 * start of the description) and 'ticket_url' (the page's "Register" link
 * when the event uses an outside ticket page, else ''), 'address' (the
 * street address shown under the venue), 'host_name' (the host typed in,
 * else the first linked organization that isn't hidden) and
 * 'host_logo_url' (that organization's logo, else '').
 *
 * Bump CEC_PUBLIC_API_VERSION if a returned key is removed or changes
 * meaning; adding a key is backward compatible.
 */
define( 'CEC_PUBLIC_API_VERSION', 1 );

class CEC_Public_API {

	const FIELDS = array(
		'id',
		'title',
		'title_plain',
		'permalink',
		'start_raw',
		'start_ts',
		'end_ts',
		'time_mode',
		'timezone',
		'timezone_abbr',
		'start_display',
		'end_display',
		'date_range_display',
		'when_display',
		'display_time_mode',
		'host_org_name',
		'official_website_url',
		'location_mode',
		'venue_name',
		'city_region_country',
		'online_url',
		'admission_status',
		'event_status',
		'is_past',
	);

	public static function get( $event_id ) {
		$event_id = absint( $event_id );
		$post     = $event_id ? get_post( $event_id ) : null;
		if ( ! $post || 'cec_event' !== $post->post_type || 'publish' !== $post->post_status ) {
			return null;
		}

		$data  = CEC_Event_Helper::data( $event_id );
		$event = array_intersect_key( $data, array_flip( self::FIELDS ) );

		$end_raw          = get_post_meta( $event_id, '_cec_end', true );
		$event['end_raw'] = $end_raw ? $end_raw : '';

		$badge                     = CEC_Event_Helper::admission_badge( $data );
		$event['admission_label']  = $badge['label'];
		$where                     = CEC_Event_Helper::location_display( $data );
		$event['location_label']   = $where['label'];
		$event['location_detail']  = $where['detail'];
		$event['grid_item']        = CEC_Month_Grid::item_from_event_data( $data );

		$place            = CEC_Locations::for_event( $data );
		$event['city']    = $place['city'];
		$event['region']  = $place['region'];
		$event['country'] = $place['country'];
		// 1.69.0: a short plain-text summary (the excerpt, else the start of
		// the description, as the page's search description uses) and the
		// "Register" button's link when the event uses an outside ticket page.
		$event['summary']    = wp_trim_words( CEC_Event_Helper::plain_text( $data['excerpt'] ? $data['excerpt'] : $data['content'] ), 45, '…' );
		$event['ticket_url'] = ( 'external' === $data['rsvp_mode'] && $data['rsvp_url'] ) ? esc_url_raw( $data['rsvp_url'] ) : '';
		// The street address shown under the venue, and the host as the page
		// shows it: the host typed in, else the first linked organization
		// (never a hidden one), with that organization's logo.
		$event['address']       = (string) $data['address'];
		$event['host_name']     = CEC_Event_Helper::plain_text( (string) $data['host_org_name'] );
		$event['host_logo_url'] = '';
		$orgs                   = get_the_terms( $event_id, 'cec_partner_org' );
		foreach ( ( $orgs && ! is_wp_error( $orgs ) ) ? $orgs : array() as $org ) {
			if ( CEC_Org_Visibility::is_hidden( $org->term_id ) ) {
				continue;
			}
			if ( '' === $event['host_name'] ) {
				$event['host_name'] = CEC_Event_Helper::plain_text( $org->name );
			}
			$logo_id                = (int) get_term_meta( $org->term_id, 'cec_logo_id', true );
			$logo                   = $logo_id ? wp_get_attachment_image_url( $logo_id, 'large' ) : '';
			$event['host_logo_url'] = $logo ? $logo : esc_url_raw( (string) get_term_meta( $org->term_id, 'cec_logo', true ) );
			break;
		}
		$image            = get_the_post_thumbnail_url( $event_id, 'large' );
		$event['image_url'] = $image ? $image : '';

		return $event;
	}

	/**
	 * IDs of published events that start between two times (1.70.0), in
	 * start order. Each date of a series is its own event, so a weekly
	 * night appears once per week. Times are Unix timestamps; the stored
	 * start is the event's local "Y-m-d\TH:i", compared in the site's time
	 * zone as the calendar does.
	 *
	 * @return int[]
	 */
	public static function ids_between( $from_ts, $to_ts, $limit = 500 ) {
		$tz   = wp_timezone();
		$from = ( new DateTime( '@' . (int) $from_ts ) )->setTimezone( $tz )->format( 'Y-m-d\TH:i' );
		$to   = ( new DateTime( '@' . (int) $to_ts ) )->setTimezone( $tz )->format( 'Y-m-d\TH:i' );
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'      => 'cec_event',
					'post_status'    => 'publish',
					'posts_per_page' => max( 1, (int) $limit ),
					'no_found_rows'  => true,
					'fields'         => 'ids',
					'meta_key'       => '_cec_start', // phpcs:ignore WordPress.DB.SlowDBQuery
					'orderby'        => 'meta_value',
					'order'          => 'ASC',
					'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
						array(
							'key'     => '_cec_start',
							'value'   => array( $from, $to ),
							'compare' => 'BETWEEN',
						),
					),
				)
			)
		);
	}

	/**
	 * Same as get() for several IDs at once; unpublished/missing IDs are
	 * simply absent from the result, which is keyed by event ID.
	 */
	public static function get_many( $event_ids ) {
		$event_ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $event_ids ) ) ) );
		if ( ! $event_ids ) {
			return array();
		}
		_prime_post_caches( $event_ids, true, true );

		$events = array();
		foreach ( $event_ids as $id ) {
			$event = self::get( $id );
			if ( $event ) {
				$events[ $id ] = $event;
			}
		}
		return $events;
	}
}

/**
 * Public, published event data for one event ID, or null. See CEC_Public_API.
 */
function cec_get_public_event( $event_id ) {
	return CEC_Public_API::get( $event_id );
}

/**
 * Public, published event data for several IDs, keyed by ID. See CEC_Public_API.
 */
function cec_get_public_events( $event_ids ) {
	return CEC_Public_API::get_many( $event_ids );
}

/**
 * IDs of published events starting between two Unix times, in start order
 * (1.70.0). Pass them to cec_get_public_events(). See CEC_Public_API.
 */
function cec_get_public_event_ids_between( $from_ts, $to_ts, $limit = 500 ) {
	return CEC_Public_API::ids_between( $from_ts, $to_ts, $limit );
}
