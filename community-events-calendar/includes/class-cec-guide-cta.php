<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * COL&B call to action (1.60.0): `[cec_guide_cta]`, a two-column block
 * (picture on one side, eyebrow, heading, text, tick list and two buttons
 * on the other) for the foot of the bar guide and city pages (owner,
 * 2026-12-23: "Then maybe a COL&B CTA?").
 *
 * Every text is an attribute so the wording can change on the page
 * without a release:
 *   eyebrow, title, text, points ("|"-separated), button, button_url,
 *   button2, button2_url, image (https link or media id; blank = a COL&B
 *   colour panel with the wordmark).
 */
class CEC_Guide_Cta {

	public static function init() {
		add_shortcode( 'cec_guide_cta', array( __CLASS__, 'shortcode' ) );
	}

	public static function defaults() {
		return array(
			'eyebrow'     => __( 'be part of it', 'cec' ),
			'title'       => __( 'Find your people with COL&B', 'cec' ),
			'text'        => __( 'Central Ohio Leather & Beyond is a nonprofit bringing Ohio\'s leather, kink and queer communities together, with one calendar for every night out across the state.', 'cec' ),
			'points'      => __( 'Every queer and leather event in Ohio on one calendar|A free member area to meet people and plan nights out|Run a bar or a group? List your events for free', 'cec' ),
			'button'      => __( 'Join COL&B', 'cec' ),
			'button_url'  => home_url( '/member-area/' ),
			'button2'     => __( 'Get your events listed', 'cec' ),
			'button2_url' => home_url( '/submit-an-event-2/' ),
			'image'       => '',
		);
	}

	public static function shortcode( $atts ) {
		$a = shortcode_atts( self::defaults(), $atts );
		CEC_Venue_Guide::enqueue();

		$img = '';
		if ( ctype_digit( (string) $a['image'] ) && wp_attachment_is_image( (int) $a['image'] ) ) {
			$img = wp_get_attachment_image( (int) $a['image'], 'large', false, array( 'loading' => 'lazy', 'alt' => '' ) );
		} elseif ( preg_match( '#^https://#i', (string) $a['image'] ) ) {
			$img = '<img src="' . esc_url( $a['image'] ) . '" alt="" loading="lazy" decoding="async">';
		}

		$h  = '<section class="cec-cta">';
		$h .= '<div class="cec-cta-media">';
		$h .= $img ? $img : '<span class="cec-cta-mark" aria-hidden="true">COL<span>&amp;</span>B</span><span class="cec-cta-tag" aria-hidden="true">' . esc_html__( 'Central Ohio Leather & Beyond', 'cec' ) . '</span>';
		$h .= '</div><div class="cec-cta-body">';
		if ( '' !== trim( $a['eyebrow'] ) ) {
			$h .= '<p class="cec-gb-eyebrow">' . esc_html( $a['eyebrow'] ) . '</p>';
		}
		$h .= '<h2 class="cec-cta-title">' . esc_html( $a['title'] ) . '</h2>';
		if ( '' !== trim( $a['text'] ) ) {
			$h .= '<p class="cec-cta-text">' . esc_html( $a['text'] ) . '</p>';
		}
		$points = array_filter( array_map( 'trim', explode( '|', (string) $a['points'] ) ) );
		if ( $points ) {
			$h .= '<ul class="cec-cta-points">';
			foreach ( $points as $p ) {
				$h .= '<li>' . esc_html( $p ) . '</li>';
			}
			$h .= '</ul>';
		}
		$buttons = '';
		if ( '' !== trim( $a['button'] ) && '' !== trim( $a['button_url'] ) ) {
			$buttons .= '<a class="cec-gb-btn" href="' . esc_url( $a['button_url'] ) . '">' . esc_html( $a['button'] ) . '</a>';
		}
		if ( '' !== trim( $a['button2'] ) && '' !== trim( $a['button2_url'] ) ) {
			$buttons .= '<a class="cec-gb-btn-ghost" href="' . esc_url( $a['button2_url'] ) . '">' . esc_html( $a['button2'] ) . '</a>';
		}
		if ( $buttons ) {
			$h .= '<p class="cec-cta-buttons">' . $buttons . '</p>';
		}
		return $h . '</div></section>';
	}
}
