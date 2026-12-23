<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * City page look (1.64.0): the HTML for `[cec_city_page]` in the bar
 * guide's style (owner, 2026-12-23, about /columbus-lgbtq-events/: "redesign
 * this page to have a better aesthetic and be more in line with the rest of
 * the website. The new Bar page is more the aesthetic we should have").
 *
 * CEC_City_Pages works out what to show; this class only draws it:
 *
 * - A header: eyebrow, the page's heading (an H1 by default, because the
 *   theme shows no page title), an intro line with an "Add your event" link,
 *   a count of what's coming up, and two buttons.
 * - Quick filters (All, This weekend, Next 7 days, Regular nights). They are
 *   worked out in the visitor's browser from each day's date, so a cached
 *   page never filters by a stale "today" (assets/js/city.js). Without
 *   JavaScript the buttons stay hidden and every event shows.
 * - Events grouped by day: a date tile, then a card per event with its
 *   picture (else the bar's outside photo from the guide, else a COL&B
 *   colour panel), time, name, place, price and a
 *   "Repeats" tag for weekly and monthly nights.
 * - A "Need support?" box with crisis lines (CEC_Support_Box, 1.66.0).
 * - The city's bars as the bar guide's scrolling photo cards
 *   (CEC_Guide_Banner, one city so no city buttons) and the COL&B call to
 *   action (CEC_Guide_Cta).
 *
 * Styles: assets/css/city.css (on top of guide.css).
 */
class CEC_City_Page_View {

	public static function enqueue() {
		CEC_Venue_Guide::enqueue();
		wp_enqueue_style( 'cec-city', CEC_URL . 'assets/css/city.css', array( 'cec-guide' ), CEC_VERSION );
		wp_enqueue_script( 'cec-city', CEC_URL . 'assets/js/city.js', array(), CEC_VERSION, true );
	}

	/**
	 * @param string $city   City name.
	 * @param string $region Region name ("Ohio").
	 * @param array  $events CEC_City_Pages::events() rows.
	 * @param array  $places CEC_Venue_Guide::listed() rows for the city.
	 * @param array  $atts   Shortcode attributes.
	 */
	public static function render( $city, $region, $events, $places, $atts ) {
		self::enqueue();
		$submit   = (string) $atts['submit_url'];
		$calendar = add_query_arg(
			array(
				'cec_country' => 'United States',
				'cec_region'  => $region,
				'cec_city'    => $city,
			),
			$atts['calendar_url']
		);

		$out  = '<div class="cec-city-page" data-cec-city>';
		$out .= self::header( $city, $region, $events, $places, $atts, $submit, $calendar );

		$out .= '<section class="cec-city-section cec-city-upcoming" aria-labelledby="cec-city-upcoming-h">';
		$out .= '<div class="cec-city-section-head">';
		$out .= '<p class="cec-gb-eyebrow">' . esc_html__( 'what\'s on', 'cec' ) . '</p>';
		/* translators: %s: city name */
		$out .= '<h2 class="cec-city-heading" id="cec-city-upcoming-h">' . esc_html( sprintf( __( 'Coming up in %s', 'cec' ), $city ) ) . '</h2>';
		$out .= '</div>';
		if ( $events ) {
			$out .= self::filters();
			$out .= self::days( $events );
			$out .= '<p class="cec-city-filter-none" hidden>' . esc_html__( 'Nothing in that range yet. Try another one, or see the full calendar.', 'cec' ) . '</p>';
		} else {
			$out .= '<div class="cec-city-none">';
			/* translators: %s: city name */
			$out .= '<p>' . esc_html( sprintf( __( 'Nothing on the calendar in %s yet. Know of something? Send it in on the calendar page.', 'cec' ), $city ) ) . '</p>';
			if ( '' !== $submit ) {
				$out .= '<p><a class="cec-gb-btn" href="' . esc_url( $submit ) . '">' . esc_html__( 'Add your event', 'cec' ) . '</a></p>';
			}
			$out .= '</div>';
		}
		/* translators: %s: city name */
		$out .= '<p class="cec-city-more"><a class="cec-gb-btn" href="' . esc_url( $calendar ) . '">' . esc_html( sprintf( __( 'See %s on the full calendar', 'cec' ), $city ) ) . '</a></p>';
		$out .= '</section>';

		if ( isset( $atts['support'] ) && 'no' !== $atts['support'] ) {
			$out .= CEC_Support_Box::render( $city, isset( $atts['support_url'] ) ? $atts['support_url'] : home_url( CEC_Support_Box::DEFAULT_PATH ) );
		}

		if ( $places ) {
			$out .= CEC_Guide_Banner::render(
				$places,
				array(
					'eyebrow'      => __( 'where to go out', 'cec' ),
					/* translators: %s: city name */
					'title'        => sprintf( __( 'Bars and places in %s', 'cec' ), $city ),
					'calendar_url' => home_url( '/ohio-lgbtq-bars/' ),
					'all_label'    => __( 'See every Ohio bar in the guide', 'cec' ),
					'heading_tag'  => 'h2',
					'intro'        => '',
				)
			);
		}
		if ( 'yes' === $atts['cta'] ) {
			$out .= CEC_Guide_Cta::shortcode( array() );
		}
		return $out . '</div>';
	}

	private static function header( $city, $region, $events, $places, $atts, $submit, $calendar ) {
		$tag  = in_array( $atts['heading_tag'], array( 'h1', 'h2' ), true ) ? $atts['heading_tag'] : 'h1';
		/* translators: %s: city name */
		$title = '' !== trim( (string) $atts['title'] ) ? $atts['title'] : sprintf( __( '%s LGBTQ+ events', 'cec' ), $city );
		/* translators: %s: city name */
		$eyebrow = '' !== trim( (string) $atts['eyebrow'] ) ? $atts['eyebrow'] : sprintf( __( 'queer, leather & kink nights in %s', 'cec' ), $city );

		$h  = '<header class="cec-city-hero">';
		$h .= '<p class="cec-gb-eyebrow">' . esc_html( $eyebrow ) . '</p>';
		$h .= '<' . $tag . ' class="cec-city-title">' . esc_html( $title ) . '</' . $tag . '>';
		if ( 'no' !== $atts['intro'] ) {
			$h .= '<p class="cec-city-intro">';
			if ( '' !== trim( (string) $atts['intro'] ) ) {
				$h .= esc_html( $atts['intro'] );
			} else {
				/* translators: 1: city name, 2: region name */
				$h .= esc_html( sprintf( __( 'Upcoming LGBTQ+, leather and kink community events in %1$s, %2$s: bar nights, drag shows, socials and more.', 'cec' ), $city, $region ) );
			}
			if ( '' !== $submit ) {
				/* translators: %s: city name */
				$h .= ' ' . esc_html( sprintf( __( 'Hosting something in %s?', 'cec' ), $city ) ) . ' <a href="' . esc_url( $submit ) . '">' . esc_html__( 'Add your event', 'cec' ) . '</a>.';
			}
			$h .= '</p>';
		}
		$stats = array();
		if ( $events ) {
			/* translators: 1: number of events, 2: number of days */
			$stats[] = sprintf( _n( '%1$s event in the next %2$s days', '%1$s events in the next %2$s days', count( $events ), 'cec' ), '<strong>' . count( $events ) . '</strong>', (int) $atts['days'] );
		}
		if ( $places ) {
			/* translators: %s: number of places */
			$stats[] = sprintf( _n( '%s bar or place in the guide', '%s bars and places in the guide', count( $places ), 'cec' ), '<strong>' . count( $places ) . '</strong>' );
		}
		if ( $stats ) {
			$h .= '<p class="cec-city-stats">' . implode( '<span aria-hidden="true"> · </span>', $stats ) . '</p>';
		}
		$h .= '<p class="cec-city-actions">';
		$h .= '<a class="cec-gb-btn" href="' . esc_url( $calendar ) . '">' . esc_html__( 'Open the calendar', 'cec' ) . '</a>';
		if ( '' !== $submit ) {
			$h .= '<a class="cec-gb-btn-ghost" href="' . esc_url( $submit ) . '">' . esc_html__( 'Add your event', 'cec' ) . '</a>';
		}
		$h .= '</p>';
		return $h . '</header>';
	}

	private static function filters() {
		$f  = '<div class="cec-city-filters" role="group" aria-label="' . esc_attr__( 'Show events', 'cec' ) . '" hidden>';
		$opts = array(
			''        => __( 'All', 'cec' ),
			'weekend' => __( 'This weekend', 'cec' ),
			'week'    => __( 'Next 7 days', 'cec' ),
			'repeats' => __( 'Regular nights', 'cec' ),
		);
		foreach ( $opts as $key => $label ) {
			$f .= '<button type="button" class="cec-gb-city cec-city-filter" data-filter="' . esc_attr( $key ) . '" aria-pressed="' . ( '' === $key ? 'true' : 'false' ) . '">' . esc_html( $label ) . '</button>';
		}
		return $f . '</div>';
	}

	/** Events grouped by the day they start on, in order. */
	private static function days( $events ) {
		$groups = array();
		foreach ( $events as $e ) {
			$key              = $e['start_ts'] ? date_i18n( 'Y-m-d', $e['start_ts'] ) : '';
			$groups[ $key ][] = $e;
		}
		$out = '<ol class="cec-city-days">';
		foreach ( $groups as $day => $list ) {
			$ts   = $list[0]['start_ts'];
			$out .= '<li class="cec-city-day" data-date="' . esc_attr( $day ) . '">';
			if ( $ts ) {
				$out .= '<div class="cec-city-date" aria-hidden="true"><span class="cec-city-date-dow">' . esc_html( date_i18n( 'D', $ts ) ) . '</span><span class="cec-city-date-num">' . esc_html( date_i18n( 'j', $ts ) ) . '</span><span class="cec-city-date-mon">' . esc_html( date_i18n( 'M', $ts ) ) . '</span></div>';
				$out .= '<h3 class="screen-reader-text">' . esc_html( date_i18n( 'l, F j', $ts ) ) . '</h3>';
			}
			$out .= '<div class="cec-city-day-body"><ul class="cec-city-events">';
			foreach ( $list as $e ) {
				$out .= self::event( $e );
			}
			$out .= '</ul></div></li>';
		}
		return $out . '</ol>';
	}

	/** The outside photo of the event's venue, or '' when it has none. */
	private static function venue_photo( $event_id ) {
		$terms = wp_get_object_terms( (int) $event_id, 'cec_venue', array( 'fields' => 'ids' ) );
		if ( is_wp_error( $terms ) || ! $terms ) {
			return '';
		}
		return (string) CEC_Venue_Photos::url( (int) $terms[0], 'exterior', 'medium_large' );
	}

	private static function event( $e ) {
		$time = '';
		if ( $e['start_ts'] && in_array( $e['display_time_mode'], array( 'exact', 'start_only' ), true ) ) {
			$time = date_i18n( 'g:i a', $e['start_ts'] );
			if ( '' !== (string) $e['end_display'] ) {
				$time .= ' – ' . $e['end_display'];
			}
		}
		$venue = '' !== (string) $e['venue_name'] ? html_entity_decode( $e['venue_name'], ENT_QUOTES, 'UTF-8' ) : '';
		$badge = CEC_Event_Helper::admission_badge( $e );
		$img   = (string) $e['thumb_card'];
		if ( '' === $img ) {
			// No picture of its own: the bar's outside photo from the guide.
			$img = self::venue_photo( $e['id'] );
		}

		$h  = '<li class="cec-city-event" data-repeats="' . ( $e['repeats'] ? '1' : '0' ) . '">';
		$h .= '<a class="cec-city-event-link" href="' . esc_url( $e['permalink'] ) . '">';
		$h .= '<span class="cec-city-event-media">';
		if ( '' !== $img ) {
			$h .= '<img src="' . esc_url( $img ) . '" alt="" loading="lazy" decoding="async">';
		} else {
			$h .= '<span class="cec-city-event-fallback" aria-hidden="true">COL<span>&amp;</span>B</span>';
		}
		$h .= '</span><span class="cec-city-event-body">';
		// The full date and time stay in the text for screen readers and search.
		$h .= '<span class="cec-city-event-when">' . esc_html( '' !== $time ? $time : $e['when_display'] ) . '</span>';
		$h .= '<span class="cec-city-event-title">' . esc_html( $e['title_plain'] ) . '</span>';
		$h .= '<span class="cec-city-event-meta">';
		if ( '' !== $venue ) {
			$h .= '<span class="cec-city-event-where">' . esc_html( $venue ) . '</span>';
		}
		if ( 'not_posted' !== $e['admission_status'] || 'scheduled' !== $e['event_status'] ) {
			$h .= '<span class="cec-city-event-price">' . esc_html( $badge['label'] ) . '</span>';
		}
		if ( $e['repeats'] ) {
			$h .= '<span class="cec-city-event-repeats cec-gb-event-repeats">' . esc_html__( 'Repeats', 'cec' ) . '</span>';
		}
		$h .= '</span></span></a></li>';
		return $h;
	}
}
