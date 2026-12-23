<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Mental health support page (1.66.0): `[cec_mental_health]` draws the
 * whole page from CEC_Support_Lines, in the bar guide's look (owner,
 * 2026-12-23: "Should we have a mental health resources page for each
 * community?"; one page for all six cities was agreed, with a section per
 * city that each city page's "Need support?" box links to).
 *
 * - Header: H1 (the theme shows no page title), a short line, "call 911"
 *   when someone is in danger.
 * - "Talk to someone now": the national lines as cards. Numbers, hours and
 *   who each line is for are always in view, never behind a tap.
 * - City buttons that jump to each city's section (#columbus ...).
 * - A section per city: its local crisis lines, LGBTQ+-affirming care,
 *   a note where nothing was confirmed, and therapist directories.
 * - Kink-aware and specialist directories.
 * - When the list was checked, a link to report a wrong number, and that
 *   COL&B is not a crisis service.
 *
 * Attributes: `title`, `heading_tag` (h1 default, or h2), `report_url`
 * (default /need-help/, blank hides the link).
 */
class CEC_Support_Page {

	public static function init() {
		add_shortcode( 'cec_mental_health', array( __CLASS__, 'shortcode' ) );
	}

	public static function enqueue() {
		CEC_Venue_Guide::enqueue();
		wp_enqueue_style( 'cec-support', CEC_URL . 'assets/css/support.css', array( 'cec-guide' ), CEC_VERSION );
	}

	public static function shortcode( $atts ) {
		$a = shortcode_atts(
			array(
				'title'       => __( 'Mental health support', 'cec' ),
				'heading_tag' => 'h1',
				'report_url'  => home_url( '/need-help/' ),
			),
			$atts
		);
		self::enqueue();
		$tag    = in_array( $a['heading_tag'], array( 'h1', 'h2' ), true ) ? $a['heading_tag'] : 'h1';
		$cities = CEC_Support_Lines::cities();

		$h  = '<div class="cec-support-page">';
		$h .= '<header class="cec-support-hero">';
		$h .= '<p class="cec-gb-eyebrow">' . esc_html__( 'you\'re not alone', 'cec' ) . '</p>';
		$h .= '<' . $tag . ' class="cec-support-title">' . esc_html( $a['title'] ) . '</' . $tag . '>';
		$h .= '<p class="cec-support-intro">' . esc_html__( 'Free, confidential lines that answer day and night, then local crisis lines and LGBTQ+- and kink-aware care in each Ohio city we cover.', 'cec' ) . '</p>';
		$h .= '<p class="cec-support-danger">' . sprintf(
			/* translators: %s: 911 as a phone link */
			esc_html__( 'If someone is in danger right now, call %s.', 'cec' ),
			'<a href="tel:911">911</a>'
		) . '</p>';
		$h .= '</header>';

		$h .= '<section class="cec-support-section" aria-labelledby="cec-support-now">';
		$h .= '<h2 class="cec-support-heading" id="cec-support-now">' . esc_html__( 'Talk to someone now', 'cec' ) . '</h2>';
		$h .= '<ul class="cec-support-lines">';
		foreach ( CEC_Support_Lines::crisis() as $line ) {
			$h .= self::line_card( $line );
		}
		$h .= '</ul></section>';

		$h .= '<nav class="cec-support-cities" aria-label="' . esc_attr__( 'Help by city', 'cec' ) . '">';
		$h .= '<p class="cec-gb-eyebrow">' . esc_html__( 'find help near you', 'cec' ) . '</p><p class="cec-support-city-buttons">';
		foreach ( $cities as $name => $c ) {
			$h .= '<a class="cec-gb-city" href="#' . esc_attr( $c['slug'] ) . '">' . esc_html( $name ) . '</a>';
		}
		$h .= '<a class="cec-gb-city" href="#kink-aware">' . esc_html__( 'Kink-aware', 'cec' ) . '</a>';
		$h .= '</p></nav>';

		foreach ( $cities as $name => $c ) {
			$h .= self::city_section( $name, $c );
		}

		$h .= '<section class="cec-support-section cec-support-city" id="kink-aware" aria-labelledby="cec-support-kink">';
		$h .= '<h2 class="cec-support-heading" id="cec-support-kink">' . esc_html__( 'Kink-aware and specialist directories', 'cec' ) . '</h2>';
		$h .= '<p class="cec-support-lead">' . esc_html__( 'For a therapist you don\'t have to explain leather, kink or your relationships to.', 'cec' ) . '</p>';
		$h .= '<ul class="cec-support-care">';
		foreach ( CEC_Support_Lines::kink_aware() as $k ) {
			$h .= self::care_item( $k );
		}
		$h .= '</ul></section>';

		$h .= '<footer class="cec-support-foot"><p>';
		/* translators: %s: date */
		$h .= esc_html( sprintf( __( 'Every number and hour here was checked on the organization\'s own website on %s.', 'cec' ), CEC_Support_Lines::checked_label() ) );
		if ( '' !== trim( (string) $a['report_url'] ) ) {
			$h .= ' <a href="' . esc_url( $a['report_url'] ) . '">' . esc_html__( 'Tell us if one has changed.', 'cec' ) . '</a>';
		}
		$h .= '</p><p>' . esc_html__( 'COL&B is a community group, not a crisis or counseling service. A listing here is not a recommendation of any one provider.', 'cec' ) . '</p></footer>';

		return $h . '</div>';
	}

	private static function city_section( $name, $c ) {
		$id = 'cec-support-' . $c['slug'];
		$h  = '<section class="cec-support-section cec-support-city" id="' . esc_attr( $c['slug'] ) . '" aria-labelledby="' . esc_attr( $id ) . '">';
		$h .= '<p class="cec-gb-eyebrow">' . esc_html( $c['county'] ) . '</p>';
		$h .= '<h2 class="cec-support-heading" id="' . esc_attr( $id ) . '">' . esc_html( $name ) . '</h2>';

		$h .= '<div class="cec-support-city-grid"><div class="cec-support-col">';
		$h .= '<h3 class="cec-support-sub">' . esc_html__( 'Local crisis help', 'cec' ) . '</h3><ul class="cec-support-lines">';
		foreach ( $c['crisis'] as $line ) {
			$h .= self::line_card( $line );
		}
		$h .= '</ul></div><div class="cec-support-col">';

		$h .= '<h3 class="cec-support-sub">' . esc_html__( 'LGBTQ+-affirming care', 'cec' ) . '</h3>';
		if ( $c['care'] ) {
			$h .= '<ul class="cec-support-care">';
			foreach ( $c['care'] as $care ) {
				$h .= self::care_item( $care );
			}
			$h .= '</ul>';
		}
		if ( '' !== $c['none'] ) {
			$h .= '<p class="cec-support-none">' . esc_html( $c['none'] ) . '</p>';
		}

		$h .= '</div><div class="cec-support-col">';
		$h .= '<h3 class="cec-support-sub">' . esc_html__( 'Find a therapist', 'cec' ) . '</h3><ul class="cec-support-find">';
		foreach ( $c['find'] as $f ) {
			$h .= '<li><a href="' . esc_url( $f['url'] ) . '" rel="noopener" target="_blank">' . esc_html( $f['label'] ) . '</a></li>';
		}
		$h .= '</ul><p class="cec-support-small">' . esc_html__( 'Psychology Today listings are written by the therapists themselves.', 'cec' ) . '</p>';
		return $h . '</div></div></section>';
	}

	/** A line as a card: name, who it is for, call / text links, hours. */
	public static function line_card( $line ) {
		$line = wp_parse_args( $line, array( 'name' => '', 'for' => '', 'call' => '', 'tel' => '', 'text' => '', 'sms' => '', 'hours' => '', 'url' => '' ) );
		$h    = '<li class="cec-support-line">';
		$h   .= '<p class="cec-support-line-name">';
		$h   .= '' !== $line['url'] ? '<a href="' . esc_url( $line['url'] ) . '" rel="noopener" target="_blank">' . esc_html( $line['name'] ) . '</a>' : esc_html( $line['name'] );
		$h   .= '</p>';
		if ( '' !== $line['for'] ) {
			$h .= '<p class="cec-support-line-for">' . esc_html( $line['for'] ) . '</p>';
		}
		$h .= '<p class="cec-support-line-ways">';
		if ( '' !== $line['call'] ) {
			$h .= '<a class="cec-support-call" href="tel:' . esc_attr( preg_replace( '/\D/', '', $line['tel'] ) ) . '"><span>' . esc_html__( 'Call', 'cec' ) . '</span> ' . esc_html( $line['call'] ) . '</a>';
		}
		if ( '' !== $line['text'] ) {
			$h .= '<a class="cec-support-text" href="sms:' . esc_attr( preg_replace( '/\D/', '', $line['sms'] ) ) . '">' . esc_html( $line['text'] ) . '</a>';
		}
		$h .= '</p>';
		if ( '' !== $line['hours'] ) {
			$h .= '<p class="cec-support-line-hours">' . esc_html( $line['hours'] ) . '</p>';
		}
		return $h . '</li>';
	}

	private static function care_item( $c ) {
		$c  = wp_parse_args( $c, array( 'name' => '', 'note' => '', 'phone' => '', 'tel' => '', 'url' => '' ) );
		$h  = '<li class="cec-support-care-item"><p class="cec-support-line-name">';
		$h .= '' !== $c['url'] ? '<a href="' . esc_url( $c['url'] ) . '" rel="noopener" target="_blank">' . esc_html( $c['name'] ) . '</a>' : esc_html( $c['name'] );
		$h .= '</p>';
		if ( '' !== $c['note'] ) {
			$h .= '<p class="cec-support-line-for">' . esc_html( $c['note'] ) . '</p>';
		}
		if ( '' !== $c['phone'] ) {
			$h .= '<p class="cec-support-line-ways"><a class="cec-support-call" href="tel:' . esc_attr( preg_replace( '/\D/', '', $c['tel'] ) ) . '">' . esc_html( $c['phone'] ) . '</a></p>';
		}
		return $h . '</li>';
	}
}
