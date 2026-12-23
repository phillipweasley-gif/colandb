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
		CEC_Venue_Guide::enqueue();

		$out  = '<div class="cec-city-page">';
		/* translators: %s: city name */
		$out .= '<h2 class="cec-city-heading">' . esc_html( sprintf( __( 'Coming up in %s', 'cec' ), $city ) ) . '</h2>';
		if ( $events ) {
			$out .= '<ul class="cec-city-events">';
			foreach ( $events as $e ) {
				$out .= '<li class="cec-city-event"><a class="cec-city-event-title" href="' . esc_url( $e['permalink'] ) . '">' . esc_html( $e['title_plain'] ) . '</a>';
				$out .= '<span class="cec-city-event-when">' . esc_html( $e['when_display'] ) . '</span>';
				if ( '' !== (string) $e['venue_name'] ) {
					$out .= '<span class="cec-city-event-where">' . esc_html( html_entity_decode( $e['venue_name'], ENT_QUOTES, 'UTF-8' ) ) . '</span>';
				}
				if ( $e['repeats'] ) {
					$out .= '<span class="cec-city-event-repeats">' . esc_html__( 'Repeats', 'cec' ) . '</span>';
				}
				$out .= '</li>';
			}
			$out .= '</ul>';
		} else {
			/* translators: %s: city name */
			$out .= '<p class="cec-city-none">' . esc_html( sprintf( __( 'Nothing on the calendar in %s yet. Know of something? Send it in on the calendar page.', 'cec' ), $city ) ) . '</p>';
		}
		$link = add_query_arg(
			array(
				'cec_country' => 'United States',
				'cec_region'  => $region,
				'cec_city'    => $city,
			),
			$atts['calendar_url']
		);
		/* translators: %s: city name */
		$out .= '<p class="cec-city-more"><a class="cec-btn" href="' . esc_url( $link ) . '">' . esc_html( sprintf( __( 'See %s on the full calendar', 'cec' ), $city ) ) . '</a></p>';
		if ( 'yes' === $atts['guide'] ) {
			$places = CEC_Venue_Guide::listed( array( 'region' => $region, 'city' => $city ) );
			if ( $places ) {
				/* translators: %s: city name */
				$out .= '<h2 class="cec-city-heading">' . esc_html( sprintf( __( 'Bars and places in %s', 'cec' ), $city ) ) . '</h2>';
				$out .= CEC_Venue_Guide::shortcode( array( 'region' => $region, 'city' => $city, 'heading' => 'no', 'layout' => 'list' ) );
			}
		}
		return $out . '</div>';
	}
}
