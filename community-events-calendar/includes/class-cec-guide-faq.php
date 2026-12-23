<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bar guide questions and answers (1.62.0): `[cec_guide_faq]`, written
 * from the guide's own data so it stays true as places are added. Answer
 * engines (Google's AI answers, ChatGPT, Perplexity) and search both read
 * plain questions with short, factual answers; the same text goes out as
 * FAQPage JSON-LD. Every answer is visible on the page (Google requires
 * marked-up answers to be shown).
 *
 * Questions:
 * - "What LGBTQ+ bars are in <City>, Ohio?" for each city with places.
 * - "Which Ohio LGBTQ+ bars have regular weekly nights?" (places with a
 *   description of their nights).
 * - "How do I find what's on at Ohio's queer bars this week?"
 * - "How do I get a bar or event added to the guide?"
 *
 * Attributes: region (default OH), calendar_url, submit_url, title.
 */
class CEC_Guide_Faq {

	public static function init() {
		add_shortcode( 'cec_guide_faq', array( __CLASS__, 'shortcode' ) );
	}

	/** @return array[] question, answer (plain text), links (url => label) */
	public static function items( $atts ) {
		$venues = CEC_Venue_Guide::listed( array( 'region' => $atts['region'] ) );
		$state  = CEC_Locations::region( (string) $atts['region'] );
		$state  = '' !== $state ? $state : __( 'Ohio', 'cec' );
		$kinds  = CEC_Venue_Guide::kind_labels();
		$cities = array();
		foreach ( $venues as $v ) {
			if ( '' !== trim( $v['city'] ) ) {
				$cities[ trim( $v['city'] ) ][] = $v;
			}
		}
		uasort(
			$cities,
			function ( $a, $b ) {
				return count( $b ) - count( $a );
			}
		);
		$items = array();
		foreach ( $cities as $city => $list ) {
			$names = array();
			foreach ( $list as $v ) {
				$bits    = array_filter( array( isset( $kinds[ $v['kind'] ] ) ? strtolower( $kinds[ $v['kind'] ] ) : '', $v['address'] ) );
				$names[] = $v['name'] . ( $bits ? ' (' . implode( ', ', $bits ) . ')' : '' );
			}
			$items[] = array(
				/* translators: 1: city, 2: state */
				'question' => sprintf( __( 'What LGBTQ+ bars are in %1$s, %2$s?', 'cec' ), $city, $state ),
				'answer'   => sprintf(
					/* translators: 1: city, 2: count, 3: list */
					_n( 'COL&B\'s guide lists %2$d LGBTQ+ bar or space in %1$s: %3$s.', 'COL&B\'s guide lists %2$d LGBTQ+ bars and spaces in %1$s: %3$s.', count( $list ), 'cec' ),
					$city,
					count( $list ),
					self::join( $names )
				),
				'links'    => array(),
			);
		}
		$nights = array();
		foreach ( $venues as $v ) {
			if ( '' !== trim( $v['summary'] ) ) {
				$nights[] = $v['name'] . ( '' !== $v['city'] ? ' in ' . $v['city'] : '' ) . ': ' . rtrim( trim( $v['summary'] ), '.' );
			}
		}
		if ( $nights ) {
			$items[] = array(
				/* translators: %s: state */
				'question' => sprintf( __( 'Which %s LGBTQ+ bars have regular weekly nights?', 'cec' ), $state ),
				'answer'   => implode( '. ', $nights ) . '.',
				'links'    => array(),
			);
		}
		$items[] = array(
			/* translators: %s: state */
			'question' => sprintf( __( 'How do I find what\'s on at %s\'s queer bars this week?', 'cec' ), $state ),
			'answer'   => __( 'The COL&B community calendar lists drag shows, leather and bear nights, karaoke, parties and community events at these bars and across the state, updated every week. Pick a city on the calendar to see only its events, or subscribe to get new events by email.', 'cec' ),
			'links'    => array( $atts['calendar_url'] => __( 'Open the community calendar', 'cec' ) ),
		);
		$items[] = array(
			'question' => __( 'How do I get a bar or event added to the guide?', 'cec' ),
			'answer'   => __( 'Send the event in with the free form on the calendar page. Bars and groups can send their regular nights too, and COL&B adds the place to the guide. Listing is free.', 'cec' ),
			'links'    => array( $atts['submit_url'] => __( 'Send an event', 'cec' ) ),
		);
		return $items;
	}

	/** "A, B and C". */
	private static function join( $list ) {
		if ( count( $list ) < 2 ) {
			return implode( '', $list );
		}
		$last = array_pop( $list );
		return implode( ', ', $list ) . ' ' . __( 'and', 'cec' ) . ' ' . $last;
	}

	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'region'       => 'OH',
				'calendar_url' => home_url( '/community-events/' ),
				'submit_url'   => home_url( '/submit-an-event-2/' ),
				'title'        => __( 'Questions about Ohio\'s LGBTQ+ bars', 'cec' ),
			),
			$atts
		);
		CEC_Venue_Guide::enqueue();
		$items = self::items( $atts );
		$out   = '<section class="cec-faq"><h2 class="cec-faq-title">' . esc_html( $atts['title'] ) . '</h2>';
		$ld    = array();
		foreach ( $items as $i ) {
			// A tap-to-open row: the question stays a heading inside the summary,
			// and the answer is still in the page for search and answer engines.
			$out .= '<details class="cec-faq-item"><summary><h3 class="cec-faq-q">' . esc_html( $i['question'] ) . '</h3></summary><p class="cec-faq-a">' . esc_html( $i['answer'] );
			$more = '';
			foreach ( $i['links'] as $url => $label ) {
				$more .= ' <a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
			}
			$out .= $more . '</p></details>';
			$ld[] = array(
				'@type'          => 'Question',
				'name'           => $i['question'],
				'acceptedAnswer' => array(
					'@type' => 'Answer',
					'text'  => $i['answer'] . ( $i['links'] ? ' ' . implode( ' ', array_keys( $i['links'] ) ) : '' ),
				),
			);
		}
		$out .= CEC_Guide_Schema::tag(
			array(
				'@context'   => 'https://schema.org',
				'@type'      => 'FAQPage',
				'mainEntity' => $ld,
			)
		);
		return $out . '</section>';
	}
}
