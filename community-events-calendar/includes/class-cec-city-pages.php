<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * City pages (1.59.0): `[cec_city_page city="Akron" region="Ohio"]` puts
 * one city's coming events and its listed bars and venues on an ordinary
 * WordPress page, so "queer events in Akron" style searches land on a page
 * about that city. The page's own title and Yoast fields carry the search
 * title and description; this shortcode is only the content.
 *
 * - Events: published, in person, in that city (CEC_Locations::matches(),
 *   the same rule as the calendar's City filter), from now until `days`
 *   ahead (default 45), at most `count` (default 25). A repeating series
 *   shows once, at its next date, marked as repeating.
 * - Then a link to the full calendar filtered to the city
 *   (`calendar_url`, default /community-events/), and the city's places
 *   from the bar guide (CEC_Venue_Guide).
 * - 1.64.0: drawn by CEC_City_Page_View in the bar guide's style. New
 *   attributes: `title` (default "<City> LGBTQ+ events"), `eyebrow`,
 *   `intro` (blank = the standard line, "no" = none), `heading_tag`
 *   (h1 default, the theme shows no page title; or h2), `submit_url`
 *   (default /submit-an-event-2/, blank hides the links) and `cta`
 *   (yes/no, the COL&B call to action at the foot).
 * - 1.66.0: `support` (yes/no) adds the "Need support?" box after the
 *   events, linking to `support_url` (default /mental-health-support/).
 */
class CEC_City_Pages {

	public static function init() {
		add_shortcode( 'cec_city_page', array( __CLASS__, 'shortcode' ) );
	}

	/**
	 * Coming events in one place, one row per series.
	 *
	 * @return array[] CEC_Event_Helper::data() rows, plus 'repeats' (bool).
	 */
	public static function events( $city, $region, $days = 45, $count = 25 ) {
		$from  = current_time( 'Y-m-d\TH:i' );
		$to    = gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' +' . max( 1, (int) $days ) . ' days' ) ) . 'T23:59';
		$posts = get_posts(
			array(
				'post_type'      => 'cec_event',
				'post_status'    => 'publish',
				'posts_per_page' => 400,
				'no_found_rows'  => true,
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
		);
		$filter = array( 'country' => '', 'region' => (string) $region, 'city' => (string) $city );
		$seen   = array();
		$out    = array();
		foreach ( $posts as $p ) {
			$series = CEC_Recurrence::is_occurrence( $p->ID ) ? CEC_Recurrence::get_parent_id( $p->ID ) : $p->ID;
			if ( isset( $seen[ $series ] ) ) {
				$out[ $seen[ $series ] ]['repeats'] = true;
				continue;
			}
			$data = CEC_Event_Helper::data( $p->ID );
			if ( 'online' === $data['location_mode'] || 'cancelled' === $data['event_status'] || ! CEC_Locations::matches( $data, $filter ) ) {
				continue;
			}
			$data['repeats'] = CEC_Recurrence::is_occurrence( $p->ID ) || ! empty( $data['is_recurring_root'] );
			$seen[ $series ] = count( $out );
			$out[]           = $data;
			if ( count( $out ) >= $count ) {
				break;
			}
		}
		return $out;
	}

	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'city'         => '',
				'region'       => 'Ohio',
				'days'         => 45,
				'count'        => 25,
				'calendar_url' => home_url( '/community-events/' ),
				'guide'        => 'yes',
				// 1.64.0: header and call to action (CEC_City_Page_View).
				'title'        => '',
				'eyebrow'      => '',
				'intro'        => '',
				'heading_tag'  => 'h1',
				'submit_url'   => home_url( '/submit-an-event-2/' ),
				'cta'          => 'yes',
				// 1.66.0: "Need support?" box (CEC_Support_Box).
				'support'      => 'yes',
				'support_url'  => home_url( CEC_Support_Box::DEFAULT_PATH ),
			),
			$atts
		);
		$city = trim( (string) $atts['city'] );
		if ( '' === $city ) {
			return '';
		}
		$region = CEC_Locations::region( (string) $atts['region'] );
		$region = '' !== $region ? $region : trim( (string) $atts['region'] );
		$events = self::events( $city, $region, $atts['days'], $atts['count'] );
		$places = 'yes' === $atts['guide'] ? CEC_Venue_Guide::listed( array( 'region' => $region, 'city' => $city ) ) : array();
		return CEC_City_Page_View::render( $city, $region, $events, $places, $atts );
	}
}
