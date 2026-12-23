<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bar guide banner (1.60.0): the `[cec_venue_guide]` layout for the Ohio
 * bar guide page (owner, 2026-12-23: "build it kind of like" Spotted by
 * Locals: "Scrolling banner for the bars with the city selections above it").
 *
 * - City buttons ("All Ohio" plus each city with listed places). Picking
 *   one shows only that city's cards.
 * - A side-scrolling row of cards: the bar's outside photo (or a COL&B
 *   colour panel when there is none), kind, name, city and its next date.
 *   Arrows scroll the row; on phones it scrolls with a swipe.
 * - Picking a card opens that place's details card under the row: inside
 *   photo (outside photo when there is no inside one), regular nights,
 *   address and map link, website and social links, the next events there
 *   (a weekly night once, marked "Repeats"), and a link
 *   to the venue page. Without JavaScript the card links to the venue page.
 * - A deep link `#bar-<slug>` opens that place's details card.
 *
 * Every detail card is in the page's HTML (hidden until picked), so search
 * engines and screen readers get the same text. Script: assets/js/guide.js.
 */
class CEC_Guide_Banner {

	/**
	 * @param array $venues CEC_Venue_Guide::listed() rows.
	 * @param array $atts   Shortcode attributes (eyebrow, title, calendar_url).
	 *                      1.64.0: optional all_label, the text of the
	 *                      button under the cards (links to calendar_url).
	 */
	public static function render( $venues, $atts ) {
		wp_enqueue_script( 'cec-guide', CEC_URL . 'assets/js/guide.js', array(), CEC_VERSION, true );
		$kinds  = CEC_Venue_Guide::kind_labels();
		$cities = self::cities( $venues );
		// Cards follow the city buttons' order (most places first).
		$rank = array_flip( array_keys( $cities ) );
		usort(
			$venues,
			function ( $a, $b ) use ( $rank ) {
				$c = $rank[ self::city_slug( $a ) ] - $rank[ self::city_slug( $b ) ];
				return $c ? $c : strcasecmp( $a['name'], $b['name'] );
			}
		);

		$out  = '<section class="cec-gb" data-cec-guide>';
		$out .= '<header class="cec-gb-head">';
		if ( '' !== trim( (string) $atts['eyebrow'] ) ) {
			$out .= '<p class="cec-gb-eyebrow">' . esc_html( $atts['eyebrow'] ) . '</p>';
		}
		// 1.63.0: heading="h1" when the page shows no title of its own (search
		// engines read the H1 as the page's main topic), and an intro line.
		$tag  = in_array( $atts['heading_tag'] ?? 'h2', array( 'h1', 'h2' ), true ) ? $atts['heading_tag'] : 'h2';
		$out .= '<' . $tag . ' class="cec-gb-title">' . esc_html( $atts['title'] ) . '</' . $tag . '>';
		if ( '' !== trim( (string) ( $atts['intro'] ?? '' ) ) ) {
			$out .= '<p class="cec-gb-intro">' . esc_html( $atts['intro'] ) . '</p>';
		}
		$out .= '</header>';

		if ( count( $cities ) > 1 ) {
			$out .= '<div class="cec-gb-cities" role="group" aria-label="' . esc_attr__( 'Show places in', 'cec' ) . '">';
			$out .= '<button type="button" class="cec-gb-city" data-city="" aria-pressed="true">' . esc_html__( 'All Ohio', 'cec' ) . '</button>';
			foreach ( $cities as $slug => $c ) {
				$out .= '<button type="button" class="cec-gb-city" data-city="' . esc_attr( $slug ) . '" aria-pressed="false">' . esc_html( $c['name'] ) . ' <span class="cec-gb-count">' . (int) $c['count'] . '</span></button>';
			}
			$out .= '</div>';
		}

		$out .= '<div class="cec-gb-rail">';
		$out .= '<button type="button" class="cec-gb-arrow cec-gb-prev" aria-label="' . esc_attr__( 'Scroll back', 'cec' ) . '" hidden><span aria-hidden="true">&#8249;</span></button>';
		$out .= '<ul class="cec-gb-track" aria-label="' . esc_attr__( 'Bars and places', 'cec' ) . '">';
		$details = '';
		$events  = array();
		foreach ( $venues as $v ) {
			$next     = CEC_Venue_Guide::upcoming( $v['id'], 4 );
			$events[ $v['id'] ] = $next;
			$out     .= self::card( $v, $kinds, $next );
			$details .= self::detail( $v, $kinds, $next );
		}
		$out .= '</ul>';
		$out .= '<button type="button" class="cec-gb-arrow cec-gb-next" aria-label="' . esc_attr__( 'Scroll forward', 'cec' ) . '" hidden><span aria-hidden="true">&#8250;</span></button>';
		$out .= '</div>';

		$out .= '<div class="cec-gb-panel" aria-live="polite">' . $details . '</div>';
		$out .= '<p class="cec-gb-all"><a class="cec-gb-btn" href="' . esc_url( $atts['calendar_url'] ) . '">' . esc_html( ! empty( $atts['all_label'] ) ? $atts['all_label'] : __( 'See every event on the calendar', 'cec' ) ) . '</a></p>';
		// 1.62.0: the whole list as schema.org data for search and answer engines.
		$out .= CEC_Guide_Schema::tag( CEC_Guide_Schema::item_list( $venues, wp_strip_all_tags( (string) $atts['title'] ), $events ) );
		return $out . '</section>';
	}

	/** City slug => name and count, most places first, then by name. */
	private static function cities( $venues ) {
		$c = array();
		foreach ( $venues as $v ) {
			$name = '' !== trim( $v['city'] ) ? trim( $v['city'] ) : __( 'Other places', 'cec' );
			$slug = sanitize_title( $name );
			if ( ! isset( $c[ $slug ] ) ) {
				$c[ $slug ] = array( 'name' => $name, 'count' => 0 );
			}
			++$c[ $slug ]['count'];
		}
		uasort(
			$c,
			function ( $a, $b ) {
				return $b['count'] - $a['count'] ? $b['count'] - $a['count'] : strcasecmp( $a['name'], $b['name'] );
			}
		);
		return $c;
	}

	private static function anchor( $v ) {
		return 'bar-' . sanitize_title( $v['name'] ) . '-' . (int) $v['id'];
	}

	private static function city_slug( $v ) {
		return sanitize_title( '' !== trim( $v['city'] ) ? trim( $v['city'] ) : __( 'Other places', 'cec' ) );
	}

	/** Two letters for a place with no photo, e.g. "Club Diversity" → "CD". */
	private static function initials( $name ) {
		$words = preg_split( '/\s+/', preg_replace( '/[^\p{L}\p{N}\s]/u', '', (string) $name ) );
		$words = array_values( array_filter( $words, function ( $w ) {
			return '' !== $w && ! in_array( strtolower( $w ), array( 'the', 'a', 'an', 'of', 'and' ), true );
		} ) );
		$out = '';
		foreach ( array_slice( $words, 0, 2 ) as $w ) {
			$out .= mb_strtoupper( mb_substr( $w, 0, 1 ) );
		}
		return '' !== $out ? $out : '&';
	}

	private static function short_when( $e ) {
		$ts = (int) $e['start_ts'];
		return $ts ? date_i18n( 'D, M j', $ts ) : (string) $e['when_display'];
	}

	private static function card( $v, $kinds, $next ) {
		$anchor = self::anchor( $v );
		$img    = CEC_Venue_Photos::url( $v['id'], 'exterior', 'medium_large' );
		$h      = '<li class="cec-gb-card" data-city="' . esc_attr( self::city_slug( $v ) ) . '">';
		$h     .= '<a class="cec-gb-card-link" href="' . esc_url( $v['link'] ? $v['link'] : '#' . $anchor ) . '" data-detail="' . esc_attr( $anchor ) . '" aria-controls="' . esc_attr( $anchor ) . '" aria-expanded="false">';
		if ( $img ) {
			/* translators: %s: place name */
			$h .= '<img class="cec-gb-card-img" src="' . esc_url( $img ) . '" alt="' . esc_attr( sprintf( __( 'Outside %s', 'cec' ), $v['name'] ) ) . '" loading="lazy" decoding="async">';
		} else {
			$h .= '<span class="cec-gb-card-fallback" aria-hidden="true">' . esc_html( self::initials( $v['name'] ) ) . '</span>';
		}
		$h .= '<span class="cec-gb-card-body">';
		if ( isset( $kinds[ $v['kind'] ] ) ) {
			$h .= '<span class="cec-gb-card-kind">' . esc_html( $kinds[ $v['kind'] ] ) . '</span>';
		}
		$h .= '<span class="cec-gb-card-name">' . esc_html( $v['name'] ) . '</span>';
		if ( '' !== $v['city'] ) {
			$h .= '<span class="cec-gb-card-city">' . esc_html( $v['city'] ) . '</span>';
		}
		if ( $next ) {
			/* translators: %s: date like "Thu, Dec 24" */
			$h .= '<span class="cec-gb-card-next">' . esc_html( sprintf( __( 'Next: %s', 'cec' ), self::short_when( $next[0] ) ) ) . '</span>';
		}
		$h .= '</span></a></li>';
		return $h;
	}

	private static function detail( $v, $kinds, $next ) {
		$anchor = self::anchor( $v );
		$img    = CEC_Venue_Photos::url( $v['id'], 'interior', 'large' );
		$alt    = __( 'Inside %s', 'cec' );
		if ( ! $img ) {
			$img = CEC_Venue_Photos::url( $v['id'], 'exterior', 'large' );
			$alt = __( 'Outside %s', 'cec' );
		}
		$h  = '<article class="cec-gb-detail" id="' . esc_attr( $anchor ) . '" data-venue="' . (int) $v['id'] . '" hidden tabindex="-1">';
		$h .= '<button type="button" class="cec-gb-close" aria-label="' . esc_attr__( 'Close', 'cec' ) . '"><span aria-hidden="true">&times;</span></button>';
		$h .= '<div class="cec-gb-detail-media">';
		if ( $img ) {
			$h .= '<img src="' . esc_url( $img ) . '" alt="' . esc_attr( sprintf( $alt, $v['name'] ) ) . '" loading="lazy" decoding="async">';
		} else {
			$h .= '<span class="cec-gb-card-fallback" aria-hidden="true">' . esc_html( self::initials( $v['name'] ) ) . '</span>';
		}
		$h .= '</div><div class="cec-gb-detail-body">';
		if ( isset( $kinds[ $v['kind'] ] ) ) {
			$h .= '<p class="cec-gb-eyebrow">' . esc_html( $kinds[ $v['kind'] ] . ( '' !== $v['city'] ? ' · ' . $v['city'] : '' ) ) . '</p>';
		}
		$h .= '<h3 class="cec-gb-detail-name">' . esc_html( $v['name'] ) . '</h3>';
		if ( '' !== $v['summary'] ) {
			$h .= '<p class="cec-gb-detail-summary">' . esc_html( $v['summary'] ) . '</p>';
		}
		$place = trim( implode( ', ', array_filter( array( $v['address'], $v['city'] ) ) ) );
		if ( '' !== $place ) {
			$h .= '<p class="cec-gb-detail-address">';
			$h .= $v['map_url'] ? '<a href="' . esc_url( $v['map_url'] ) . '" rel="noopener" target="_blank">' . esc_html( $place ) . '</a>' : esc_html( $place );
			$h .= '</p>';
		}
		$links = array();
		foreach ( array( 'website' => __( 'Website', 'cec' ), 'instagram' => __( 'Instagram', 'cec' ), 'facebook' => __( 'Facebook', 'cec' ) ) as $k => $label ) {
			if ( '' !== $v['links'][ $k ] ) {
				$links[] = '<a href="' . esc_url( $v['links'][ $k ] ) . '" rel="noopener" target="_blank">' . esc_html( $label ) . '</a>';
			}
		}
		if ( $links ) {
			$h .= '<p class="cec-gb-detail-links">' . implode( ' · ', $links ) . '</p>';
		}
		if ( $next ) {
			$h .= '<h4 class="cec-gb-detail-sub">' . esc_html__( 'Coming up', 'cec' ) . '</h4><ul class="cec-gb-events">';
			foreach ( $next as $e ) {
				$h .= '<li><span class="cec-gb-event-when">' . esc_html( self::short_when( $e ) ) . '</span> <a href="' . esc_url( $e['permalink'] ) . '">' . esc_html( $e['title_plain'] ) . '</a>';
				if ( ! empty( $e['repeats'] ) ) {
					$h .= ' <span class="cec-gb-event-repeats">' . esc_html__( 'Repeats', 'cec' ) . '</span>';
				}
				$h .= '</li>';
			}
			$h .= '</ul>';
		} else {
			$h .= '<p class="cec-gb-detail-none">' . esc_html__( 'Nothing on our calendar here yet.', 'cec' ) . '</p>';
		}
		/**
		 * Extra content for a place's details card (e.g. reviews).
		 *
		 * @param string $html  Empty string.
		 * @param array  $venue CEC_Venue_Guide::venue() row.
		 */
		$h .= (string) apply_filters( 'cec_guide_detail_extra', '', $v );
		if ( $v['link'] ) {
			/* translators: %s: place name */
			$h .= '<p class="cec-gb-detail-more"><a class="cec-gb-btn" href="' . esc_url( $v['link'] ) . '">' . esc_html( sprintf( __( 'All events at %s', 'cec' ), $v['name'] ) ) . '</a></p>';
		}
		return $h . '</div></article>';
	}
}
