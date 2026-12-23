<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Search titles and descriptions for organization and titleholder pages,
 * /partner/<slug>/ (1.60.0).
 *
 * Before: Yoast's default "Kink 101 Archives - Central Ohio Leather &
 * Beyond" and no description. Owner, 2026-12-23: "the dates and specifics
 * are what's drawing people in", so, like event pages since 1.56.0, the
 * title carries the place and the next date:
 *
 *   "Kink 101 – Columbus, OH · Next event Fri, Jan 16 | COL&B"
 *   "Kink 101 in Columbus, OH. Next: Kink 101 Demo Night, Fri, Jan 16,
 *    6:00 pm at AWOL Bar. Come watch and/or participate in kink demos…"
 *
 * A title or description typed into Yoast's own box for the term wins.
 */
class CEC_Org_Seo {

	public static function init() {
		add_filter( 'wpseo_title', array( __CLASS__, 'filter_title' ), 20 );
		add_filter( 'wpseo_opengraph_title', array( __CLASS__, 'filter_title' ), 20 );
		add_filter( 'wpseo_metadesc', array( __CLASS__, 'filter_description' ), 20 );
		add_filter( 'wpseo_opengraph_desc', array( __CLASS__, 'filter_description' ), 20 );
		add_filter( 'document_title_parts', array( __CLASS__, 'filter_title_parts' ), 20 );
		add_action( 'wp_head', array( __CLASS__, 'description_without_yoast' ), 1 );
	}

	/** The group on this request, or null. */
	private static function current_term() {
		if ( ! is_tax( 'cec_partner_org' ) ) {
			return null;
		}
		$term = get_queried_object();
		return $term instanceof WP_Term ? $term : null;
	}

	/** What was typed into Yoast's own box for this term ('title' or 'desc'). */
	private static function yoast_own( $term, $field ) {
		if ( ! class_exists( 'WPSEO_Taxonomy_Meta' ) ) {
			return '';
		}
		return trim( (string) WPSEO_Taxonomy_Meta::get_term_meta( $term, $term->taxonomy, $field ) );
	}

	public static function filter_title( $title ) {
		$term = self::current_term();
		if ( ! $term || '' !== self::yoast_own( $term, 'title' ) ) {
			return $title;
		}
		return self::title( $term ) . ' | ' . CEC_Seo::brand();
	}

	public static function filter_title_parts( $parts ) {
		if ( defined( 'WPSEO_VERSION' ) ) {
			return $parts;
		}
		$term = self::current_term();
		if ( ! $term ) {
			return $parts;
		}
		$parts['title'] = self::title( $term );
		$parts['site']  = CEC_Seo::brand();
		unset( $parts['tagline'] );
		return $parts;
	}

	public static function filter_description( $description ) {
		$term = self::current_term();
		if ( ! $term || '' !== self::yoast_own( $term, 'desc' ) ) {
			return $description;
		}
		$built = self::description( $term );
		return '' !== $built ? $built : $description;
	}

	/** Without Yoast nothing prints a description, so print ours. */
	public static function description_without_yoast() {
		if ( defined( 'WPSEO_VERSION' ) ) {
			return;
		}
		$term = self::current_term();
		$desc = $term ? self::description( $term ) : '';
		if ( '' !== $desc ) {
			echo '<meta name="description" content="' . esc_attr( $desc ) . '" />' . "\n";
		}
	}

	/** "Kink 101 – Columbus, OH · Next event Fri, Jan 16" (no brand). */
	public static function title( $term ) {
		$p = CEC_Orgs::profile( $term );
		if ( ! $p ) {
			return '';
		}
		$name  = CEC_Event_Helper::plain_text( $p['name'] );
		$bits  = array();
		$where = self::where( $p );
		if ( '' !== $where && false === stripos( $name, $p['city'] ? $p['city'] : $where ) ) {
			$bits[] = $where;
		}
		if ( 'titleholder' === $p['kind'] && '' !== $p['title'] ) {
			$bits = array( trim( $p['title'] . ' ' . $p['year'] ) );
		}
		$next = CEC_Org_Events::next( $p['id'] );
		if ( $next ) {
			/* translators: %s: date, e.g. "Fri, Jan 16" */
			$bits[] = sprintf( __( 'Next event %s', 'cec' ), CEC_Org_Events::short_date( $next ) );
		}
		return $bits ? $name . ' – ' . implode( ' · ', $bits ) : $name;
	}

	/** About 155 characters: where, the next event, then the group's own words. */
	public static function description( $term ) {
		$p = CEC_Orgs::profile( $term );
		if ( ! $p ) {
			return '';
		}
		$name  = CEC_Event_Helper::plain_text( $p['name'] );
		$where = self::where( $p );
		$out   = array();
		if ( 'titleholder' === $p['kind'] && $p['title'] ) {
			/* translators: 1: name, 2: title and year */
			$out[] = sprintf( __( '%1$s, %2$s.', 'cec' ), $name, trim( $p['title'] . ' ' . $p['year'] ) );
		} elseif ( '' !== $where ) {
			/* translators: 1: group name, 2: city, state */
			$out[] = sprintf( __( '%1$s in %2$s.', 'cec' ), $name, $where );
		}
		$next = CEC_Org_Events::next( $p['id'] );
		if ( $next ) {
			$place = CEC_Org_Events::place( $next );
			/* translators: 1: event name, 2: when */
			$line = sprintf( __( 'Next: %1$s, %2$s', 'cec' ), $next['title_plain'], CEC_Seo::when_short( $next ) );
			/* translators: %s: venue */
			$line .= $place ? ( 'online' === $next['location_mode'] ? ', ' . $place : ' ' . sprintf( __( 'at %s', 'cec' ), $place ) ) : '';
			$out[] = $line . '.';
		}
		$desc = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $p['description'] ) ) );
		if ( '' !== $desc ) {
			$out[] = $desc;
		} elseif ( ! $next ) {
			$out[] = __( 'Upcoming events, how to get in touch and answers to common questions.', 'cec' );
		}
		return CEC_Seo::trim_to( implode( ' ', $out ), CEC_Seo::DESCRIPTION_LENGTH );
	}

	private static function where( $p ) {
		if ( $p['city'] && $p['state'] ) {
			return CEC_Orgs::format_location( $p['city'], $p['state'] );
		}
		return trim( (string) $p['region'] );
	}
}
