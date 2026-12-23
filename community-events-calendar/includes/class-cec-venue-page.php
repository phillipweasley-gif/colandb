<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Venue pages (/venue/<slug>/) for places in the bar guide (1.63.0).
 *
 * Before this a listed bar's page was titled "<Bar> Archives" with no
 * description, and showed only the name and upcoming events. Now, for a
 * place ticked "Show in the bar guide":
 * - Search title "<Bar> – <Kind> in <City>, <ST>: events & nights | COL&B"
 *   and a description from the guide text, address and next event, unless
 *   someone wrote a Yoast title or description for the venue.
 * - The share image is the bar's outside photo.
 * - A header under the name: photo, kind and city, the guide text, address
 *   and map link, the bar's own links and a link back to the bar guide.
 * - LocalBusiness JSON-LD (CEC_Guide_Schema::business()) with its next
 *   events.
 * Places not in the guide keep the page they had.
 */
class CEC_Venue_Page {

	public static function init() {
		add_filter( 'wpseo_title', array( __CLASS__, 'filter_title' ), 20 );
		add_filter( 'wpseo_opengraph_title', array( __CLASS__, 'filter_title' ), 20 );
		add_filter( 'wpseo_metadesc', array( __CLASS__, 'filter_description' ), 20 );
		add_filter( 'wpseo_opengraph_desc', array( __CLASS__, 'filter_description' ), 20 );
		add_filter( 'document_title_parts', array( __CLASS__, 'filter_title_parts' ), 20 );
		add_action( 'wpseo_add_opengraph_images', array( __CLASS__, 'og_image' ) );
		add_action( 'wp_head', array( __CLASS__, 'schema' ), 30 );
		add_action( 'wp_head', array( __CLASS__, 'meta_description_without_yoast' ), 1 );
		add_action( 'cec_venue_header', array( __CLASS__, 'header_html' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	public static function assets() {
		if ( self::current() ) {
			CEC_Venue_Guide::enqueue();
		}
	}

	/** The listed venue on this request, or null. */
	public static function current() {
		if ( ! is_tax( 'cec_venue' ) ) {
			return null;
		}
		$v = CEC_Venue_Guide::venue( get_queried_object_id() );
		return ( $v && $v['listed'] ) ? $v : null;
	}

	/** Yoast's own title/description written for this term, if any. */
	private static function yoast_term_field( $term_id, $field ) {
		$meta = get_option( 'wpseo_taxonomy_meta', array() );
		return isset( $meta['cec_venue'][ $term_id ][ $field ] ) ? trim( (string) $meta['cec_venue'][ $term_id ][ $field ] ) : '';
	}

	/** Two-letter state, e.g. "OH". */
	private static function state( $v ) {
		$name = CEC_Locations::region( (string) $v['region'] );
		$code = '' !== $name ? array_search( $name, CEC_Locations::US_STATES, true ) : false;
		return is_string( $code ) ? $code : trim( (string) $v['region'] );
	}

	private static function kind_word( $v ) {
		$kinds = CEC_Venue_Guide::kind_labels();
		$words = array(
			'bar'        => __( 'LGBTQ+ bar', 'cec' ),
			'club'       => __( 'LGBTQ+ nightclub', 'cec' ),
			'community'  => __( 'LGBTQ+ community space', 'cec' ),
		);
		return isset( $words[ $v['kind'] ] ) ? $words[ $v['kind'] ] : ( isset( $kinds[ $v['kind'] ] ) ? $kinds[ $v['kind'] ] : __( 'LGBTQ+ venue', 'cec' ) );
	}

	/** "AWOL Bar – LGBTQ+ bar in Columbus, OH: events & nights" */
	public static function title_core( $v ) {
		$place = trim( implode( ', ', array_filter( array( $v['city'], self::state( $v ) ) ) ) );
		/* translators: 1: name, 2: kind, 3: "City, ST" */
		return '' !== $place ? sprintf( __( '%1$s – %2$s in %3$s: events & nights', 'cec' ), $v['name'], self::kind_word( $v ), $place ) : sprintf( __( '%1$s – %2$s: events & nights', 'cec' ), $v['name'], self::kind_word( $v ) );
	}

	public static function description( $v ) {
		$parts = array();
		if ( '' !== trim( $v['summary'] ) ) {
			$parts[] = rtrim( trim( $v['summary'] ), '.' ) . '.';
		} else {
			/* translators: 1: name, 2: kind */
			$parts[] = sprintf( __( '%1$s: %2$s.', 'cec' ), $v['name'], self::kind_word( $v ) );
		}
		$addr = trim( implode( ', ', array_filter( array( $v['address'], $v['city'], self::state( $v ) ) ) ) );
		if ( '' !== $addr ) {
			$parts[] = $addr . '.';
		}
		$next = CEC_Venue_Guide::upcoming( $v['id'], 1 );
		if ( $next ) {
			$ts = (int) $next[0]['start_ts'];
			/* translators: 1: event, 2: date */
			$parts[] = sprintf( __( 'Next: %1$s, %2$s.', 'cec' ), $next[0]['title_plain'], $ts ? date_i18n( 'D, M j', $ts ) : '' );
		}
		return CEC_Seo::trim_to( implode( ' ', $parts ), CEC_Seo::DESCRIPTION_LENGTH );
	}

	public static function filter_title( $title ) {
		$v = self::current();
		if ( ! $v || '' !== self::yoast_term_field( $v['id'], 'wpseo_title' ) ) {
			return $title;
		}
		return self::title_core( $v ) . ' | ' . CEC_Seo::brand();
	}

	public static function filter_title_parts( $parts ) {
		if ( defined( 'WPSEO_VERSION' ) ) {
			return $parts;
		}
		$v = self::current();
		if ( $v ) {
			$parts['title'] = self::title_core( $v );
			$parts['site']  = CEC_Seo::brand();
			unset( $parts['tagline'] );
		}
		return $parts;
	}

	public static function filter_description( $description ) {
		$v = self::current();
		if ( ! $v || '' !== self::yoast_term_field( $v['id'], 'wpseo_desc' ) ) {
			return $description;
		}
		return self::description( $v );
	}

	/** Without Yoast nothing prints a description; do it here. */
	public static function meta_description_without_yoast() {
		if ( defined( 'WPSEO_VERSION' ) ) {
			return;
		}
		$v = self::current();
		if ( $v ) {
			echo '<meta name="description" content="' . esc_attr( self::description( $v ) ) . '">' . "\n";
		}
	}

	/** @param object $container Yoast's image container. */
	public static function og_image( $container ) {
		$v = self::current();
		if ( ! $v || ! is_object( $container ) || ! method_exists( $container, 'add_image_by_id' ) ) {
			return;
		}
		$id = CEC_Venue_Photos::id( $v['id'], 'exterior' );
		$id = $id ? $id : CEC_Venue_Photos::id( $v['id'], 'interior' );
		if ( $id ) {
			$container->add_image_by_id( $id );
		}
	}

	public static function schema() {
		$v = self::current();
		if ( ! $v ) {
			return;
		}
		$data             = CEC_Guide_Schema::business( $v, CEC_Venue_Guide::upcoming( $v['id'], 6 ) );
		$data['@context'] = 'https://schema.org';
		echo CEC_Guide_Schema::tag( $data ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput -- JSON, tags escaped.
	}

	/** Guide details under the venue name (template action cec_venue_header). */
	public static function header_html( $term ) {
		$v = CEC_Venue_Guide::venue( $term->term_id );
		if ( ! $v || ! $v['listed'] ) {
			return;
		}
		CEC_Venue_Guide::enqueue();
		$img   = CEC_Venue_Photos::url( $v['id'], 'exterior', 'large' );
		$alt   = __( 'Outside %s', 'cec' );
		if ( ! $img ) {
			$img = CEC_Venue_Photos::url( $v['id'], 'interior', 'large' );
			$alt = __( 'Inside %s', 'cec' );
		}
		$h = '<div class="cec-venue-head">';
		if ( $img ) {
			$h .= '<img class="cec-venue-head-img" src="' . esc_url( $img ) . '" alt="' . esc_attr( sprintf( $alt, $v['name'] ) ) . '">';
		}
		$h    .= '<div class="cec-venue-head-body">';
		$place = trim( implode( ', ', array_filter( array( $v['city'], self::state( $v ) ) ) ) );
		/* translators: 1: kind, 2: place */
		$h .= '<p class="cec-gb-eyebrow">' . esc_html( '' !== $place ? sprintf( __( '%1$s in %2$s', 'cec' ), self::kind_word( $v ), $place ) : self::kind_word( $v ) ) . '</p>';
		if ( '' !== $v['summary'] ) {
			$h .= '<p class="cec-venue-head-summary">' . esc_html( $v['summary'] ) . '</p>';
		}
		$addr = trim( implode( ', ', array_filter( array( $v['address'], $v['city'] ) ) ) );
		if ( '' !== $addr ) {
			$h .= '<p class="cec-venue-head-address">' . ( $v['map_url'] ? '<a href="' . esc_url( $v['map_url'] ) . '" rel="noopener" target="_blank">' . esc_html( $addr ) . '</a>' : esc_html( $addr ) ) . '</p>';
		}
		$links = array();
		foreach ( array( 'website' => __( 'Website', 'cec' ), 'instagram' => __( 'Instagram', 'cec' ), 'facebook' => __( 'Facebook', 'cec' ) ) as $k => $label ) {
			if ( '' !== $v['links'][ $k ] ) {
				$links[] = '<a href="' . esc_url( $v['links'][ $k ] ) . '" rel="noopener" target="_blank">' . esc_html( $label ) . '</a>';
			}
		}
		if ( $links ) {
			$h .= '<p class="cec-venue-head-links">' . implode( ' · ', $links ) . '</p>';
		}
		$guide = (string) apply_filters( 'cec_guide_page_url', home_url( '/ohio-lgbtq-bars/' ) );
		$h    .= '<p class="cec-venue-head-back"><a href="' . esc_url( $guide . '#bar-' . sanitize_title( $v['name'] ) . '-' . (int) $v['id'] ) . '">' . esc_html__( 'More Ohio LGBTQ+ bars in the guide', 'cec' ) . '</a></p>';
		echo $h . '</div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
	}
}
