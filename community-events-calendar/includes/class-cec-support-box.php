<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * "Need support?" box (1.66.0) for the city pages: the national crisis
 * lines and the city's own crisis line, always in view, and a link to that
 * city's section of the mental health page (CEC_Support_Page).
 *
 * `[cec_city_page]` adds it after the events (CEC_City_Page_View, turn
 * off with `support="no"`). It is also a shortcode of its own:
 * `[cec_support_box city="Columbus" url="/mental-health-support/"]`.
 */
class CEC_Support_Box {

	const DEFAULT_PATH = '/mental-health-support/';

	public static function init() {
		add_shortcode( 'cec_support_box', array( __CLASS__, 'shortcode' ) );
	}

	public static function shortcode( $atts ) {
		$a = shortcode_atts(
			array(
				'city' => '',
				'url'  => home_url( self::DEFAULT_PATH ),
			),
			$atts
		);
		return self::render( $a['city'], $a['url'] );
	}

	/**
	 * @param string $city City name; blank or unknown shows the national lines only.
	 * @param string $url  The mental health page; blank hides the link.
	 */
	public static function render( $city, $url ) {
		CEC_Support_Page::enqueue();
		$c     = CEC_Support_Lines::city( $city );
		$lines = CEC_Support_Lines::crisis();
		if ( $c ) {
			// The city's own lines first, unless it is 988 again.
			$local = array_values(
				array_filter(
					$c['crisis'],
					function ( $l ) {
						return '988' !== preg_replace( '/\D/', '', (string) $l['tel'] );
					}
				)
			);
			$lines = array_merge( $local, $lines );
		}

		$h  = '<aside class="cec-support-box" aria-labelledby="cec-support-box-h">';
		$h .= '<div class="cec-support-box-head">';
		$h .= '<p class="cec-gb-eyebrow">' . esc_html__( 'you\'re not alone', 'cec' ) . '</p>';
		$h .= '<h2 class="cec-support-heading" id="cec-support-box-h">' . esc_html__( 'Need support?', 'cec' ) . '</h2>';
		$h .= '<p class="cec-support-box-text">' . esc_html__( 'Free and confidential. If someone is in danger right now, call 911.', 'cec' ) . '</p>';
		$h .= '</div><ul class="cec-support-box-lines">';
		foreach ( $lines as $l ) {
			$l     = wp_parse_args( $l, array( 'name' => '', 'call' => '', 'tel' => '', 'text' => '', 'sms' => '', 'hours' => '' ) );
			$ways  = array();
			if ( '' !== $l['call'] ) {
				$ways[] = '<a href="tel:' . esc_attr( preg_replace( '/\D/', '', $l['tel'] ) ) . '">' . esc_html( $l['call'] ) . '</a>';
			}
			if ( '' !== $l['text'] ) {
				$ways[] = '<a href="sms:' . esc_attr( preg_replace( '/\D/', '', $l['sms'] ) ) . '">' . esc_html( $l['text'] ) . '</a>';
			}
			$h .= '<li><span class="cec-support-box-name">' . esc_html( $l['name'] ) . '</span> ';
			$h .= '<span class="cec-support-box-ways">' . implode( ' · ', $ways ) . '</span>';
			if ( '' !== $l['hours'] ) {
				$h .= ' <span class="cec-support-box-hours">' . esc_html( $l['hours'] ) . '</span>';
			}
			$h .= '</li>';
		}
		$h .= '</ul>';
		if ( '' !== trim( (string) $url ) ) {
			$href  = $c ? $url . '#' . $c['slug'] : $url;
			$label = $c
				/* translators: %s: city name */
				? sprintf( __( 'More help in %s: LGBTQ+-affirming and kink-aware care', 'cec' ), $c['name'] )
				: __( 'More mental health support', 'cec' );
			$h .= '<p class="cec-support-box-more"><a class="cec-gb-btn" href="' . esc_url( $href ) . '">' . esc_html( $label ) . '</a></p>';
		}
		return $h . '</aside>';
	}
}
