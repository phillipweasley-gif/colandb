<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * `[cec_orgs_faq]`: questions and answers for the Organizations page
 * (1.60.0).
 *
 * Owner, 2026-12-23: "let's add a FAQ to the Org's pages to increase
 * traffic", with "bdsm groups near me" rising in Search Console, and "the
 * dates and specifics are what's drawing people in". Every answer is built
 * from the listed groups and their published events, so it stays current:
 *
 * - How do I find a group near me in <state>? (cities, how to meet one,
 *   city pages)
 * - For each city with listed groups: which groups are there, each with its
 *   next event date
 * - What's the next group event? (the next few, with dates and places)
 * - Which groups have regular weekly or monthly nights?
 * - How do I get my group listed?
 *
 * Only listed organizations (not titleholders, never hidden ones) in
 * `state` (postal code, default OH; "" for every state). Prints the same
 * questions as schema.org FAQPage JSON-LD.
 *
 * Attributes: state="OH", topic="leather, kink and BDSM groups",
 * submit_url="/submit-organization/", calendar_url="/community-events/",
 * upcoming="5", heading="Questions about finding a group".
 */
class CEC_Orgs_Faq_Shortcode {

	public static function init() {
		add_shortcode( 'cec_orgs_faq', array( __CLASS__, 'shortcode' ) );
	}

	public static function shortcode( $atts ) {
		$atts  = shortcode_atts(
			array(
				'state'        => 'OH',
				'topic'        => __( 'leather, kink and BDSM groups', 'cec' ),
				'submit_url'   => '/submit-organization/',
				'calendar_url' => '/community-events/',
				'upcoming'     => 5,
				'heading'      => __( 'Questions about finding a group', 'cec' ),
			),
			$atts,
			'cec_orgs_faq'
		);
		$items = self::items( $atts );
		if ( ! $items ) {
			return '';
		}
		wp_enqueue_style( 'cec-orgs' );
		CEC_Faq_Accordion::enqueue();
		$html = '<section class="cec-org-card cec-org-faq cec-orgs-faq">';
		if ( '' !== trim( (string) $atts['heading'] ) ) {
			$html .= '<h2>' . esc_html( $atts['heading'] ) . '</h2>';
		}
		foreach ( $items as $it ) {
			// 1.65.0: tap-to-open rows, like the bar guide's questions.
			$html .= CEC_Faq_Accordion::item( $it['q'], $it['html'] );
		}
		$html .= '</section>';
		$html .= '<script type="application/ld+json">' . wp_json_encode( CEC_Org_Faq::schema( $items ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ) . '</script>';
		return $html;
	}

	/** @return array[] CEC_Org_Faq::item() rows. */
	public static function items( $atts ) {
		$state  = strtoupper( trim( (string) $atts['state'] ) );
		$states = CEC_Orgs::states();
		$area   = '' === $state ? __( 'your area', 'cec' ) : ( $states[ $state ] ?? $state );
		$topic  = trim( (string) $atts['topic'] );
		$groups = array();
		foreach ( CEC_Orgs::listed( 'organization' ) as $p ) {
			if ( CEC_Org_Visibility::is_hidden( $p['id'] ) || '' === $p['url'] ) {
				continue;
			}
			if ( '' !== $state && $state !== $p['state'] ) {
				continue;
			}
			$groups[] = $p;
		}
		if ( ! $groups ) {
			return array();
		}

		// Groups by city, biggest first, then A–Z.
		$cities = array();
		foreach ( $groups as $p ) {
			// 1.62.1: a group with no city covers the whole state: key ''.
			$key  = '' === $state ? CEC_Orgs::format_location( $p['city'], $p['state'] ) : $p['city'];
			$cities[ $key ][] = $p;
		}
		uksort(
			$cities,
			function ( $a, $b ) use ( $cities ) {
				if ( '' === (string) $a || '' === (string) $b ) {
					return '' === (string) $a ? 1 : -1; // Statewide groups last.
				}
				return ( count( $cities[ $b ] ) <=> count( $cities[ $a ] ) ) ?: strcasecmp( $a, $b );
			}
		);
		$calendar = self::url( $atts['calendar_url'] );
		$items    = array();

		// 1. Finding a group near you.
		$names = array();
		foreach ( array_keys( $cities ) as $c ) {
			if ( '' === (string) $c ) {
				continue;
			}
			$page    = self::city_page( $c );
			$names[] = $page ? '<a href="' . esc_url( $page ) . '">' . esc_html( $c ) . '</a>' : esc_html( $c );
		}
		/* translators: 1: topic, e.g. "leather, kink and BDSM groups", 2: list of cities */
		if ( $names ) {
			$html = '<p>' . sprintf( esc_html__( 'COL&B lists %1$s in %2$s.', 'cec' ), esc_html( $topic ), CEC_Org_Events::join( $names ) );
			/* translators: %s: state name */
			$html .= isset( $cities[''] ) ? ' ' . esc_html( sprintf( __( 'Some groups cover all of %s.', 'cec' ), $area ) ) : '';
			$html .= '</p>';
		} else {
			/* translators: 1: topic, 2: state name */
			$html = '<p>' . esc_html( sprintf( __( 'COL&B lists %1$s across %2$s.', 'cec' ), $topic, $area ) ) . '</p>';
		}
		$html .= '<p>' . esc_html__( 'Pick the group nearest you below and look at its next event: its page lists its coming dates, where it meets and how to get in touch. Public socials, demos and classes are the usual way to meet a group for the first time.', 'cec' ) . '</p>';
		$html .= '<p><a href="' . esc_url( $calendar ) . '">' . esc_html__( 'The community calendar', 'cec' ) . '</a> ' . esc_html__( 'shows every event by city.', 'cec' ) . '</p>';
		/* translators: 1: topic, 2: state name */
		$items[] = CEC_Org_Faq::item( sprintf( __( 'How do I find %1$s near me in %2$s?', 'cec' ), $topic, $area ), $html );

		// 2. One question per city.
		foreach ( $cities as $c => $list ) {
			$html = '<ul>';
			foreach ( $list as $p ) {
				$next  = CEC_Org_Events::next( $p['id'] );
				$html .= '<li><a href="' . esc_url( $p['url'] ) . '">' . esc_html( html_entity_decode( $p['name'], ENT_QUOTES, 'UTF-8' ) ) . '</a>';
				if ( $next ) {
					/* translators: 1: date, 2: event name */
					$html .= ' (' . esc_html( sprintf( __( 'next event %1$s: %2$s', 'cec' ), CEC_Org_Events::short_date( $next ), $next['title_plain'] ) ) . ')';
				}
				$html .= '</li>';
			}
			$html   .= '</ul>';
			if ( '' === (string) $c ) {
				/* translators: 1: topic, 2: state name */
				$items[] = CEC_Org_Faq::item( sprintf( __( 'Which %1$s cover all of %2$s?', 'cec' ), $topic, $area ), $html );
				continue;
			}
			$where = '' === $state ? $c : $c . ', ' . $area;
			/* translators: 1: topic, 2: city */
			$items[] = CEC_Org_Faq::item( sprintf( __( 'What %1$s are in %2$s?', 'cec' ), $topic, $where ), $html );
		}

		// 3. The next few events from these groups, and 4. the regular nights.
		$rows = self::upcoming( $groups, max( 1, (int) $atts['upcoming'] ) );
		if ( $rows ) {
			$html = '<ul>';
			foreach ( $rows as $e ) {
				$place = CEC_Org_Events::place( $e );
				$html .= '<li>' . esc_html( CEC_Org_Events::short_date( $e ) ) . ': <a href="' . esc_url( $e['permalink'] ) . '">' . esc_html( $e['title_plain'] ) . '</a>';
				$html .= ' (' . esc_html( implode( ', ', array_filter( array( $e['org_name'], $place ) ) ) ) . ')</li>';
			}
			$html .= '</ul><p><a href="' . esc_url( $calendar ) . '">' . esc_html__( 'See everything on the community calendar.', 'cec' ) . '</a></p>';
			/* translators: %s: state name */
			$items[] = CEC_Org_Faq::item( sprintf( __( 'When is the next group event in %s?', 'cec' ), $area ), $html );
		}
		$regular = array();
		foreach ( $groups as $p ) {
			foreach ( CEC_Org_Events::upcoming( $p['id'], 5 ) as $e ) {
				if ( $e['repeats'] ) {
					$regular[ $e['id'] ] = '<li><a href="' . esc_url( $e['permalink'] ) . '">' . esc_html( $e['title_plain'] ) . '</a>: ' . esc_html( $e['schedule'] )
						. ( CEC_Org_Events::place( $e ) ? ', ' . esc_html( CEC_Org_Events::place( $e ) ) : '' )
						. ' (' . esc_html( html_entity_decode( $p['name'], ENT_QUOTES, 'UTF-8' ) ) . ')</li>';
				}
			}
		}
		if ( $regular ) {
			$items[] = CEC_Org_Faq::item( __( 'Which groups have regular weekly or monthly nights?', 'cec' ), '<ul>' . implode( '', $regular ) . '</ul>' );
		}

		// 5. Getting listed.
		$html    = '<p>' . esc_html__( 'Send it in on the', 'cec' ) . ' <a href="' . esc_url( self::url( $atts['submit_url'] ) ) . '">' . esc_html__( 'Submit an Organization or Titleholder', 'cec' ) . '</a> ' . esc_html__( 'form. Once it\'s approved, it gets its own page here and its events show on the community calendar.', 'cec' ) . '</p>';
		$items[] = CEC_Org_Faq::item( __( 'How do I get my group listed on COL&B?', 'cec' ), $html );

		/**
		 * The questions on the Organizations page.
		 *
		 * @param array[] $items
		 * @param array   $atts
		 */
		return apply_filters( 'cec_orgs_faq_items', $items, $atts );
	}

	/** The next events from these groups, one per series, soonest first. */
	private static function upcoming( $groups, $limit ) {
		$all = array();
		foreach ( $groups as $p ) {
			foreach ( CEC_Org_Events::upcoming( $p['id'], $limit ) as $e ) {
				if ( isset( $all[ $e['id'] ] ) ) {
					continue; // Hosted by two listed groups.
				}
				$e['org_name']    = html_entity_decode( $p['name'], ENT_QUOTES, 'UTF-8' );
				$all[ $e['id'] ] = $e;
			}
		}
		uasort(
			$all,
			function ( $a, $b ) {
				return $a['start_ts'] <=> $b['start_ts'];
			}
		);
		return array_slice( array_values( $all ), 0, $limit );
	}

	/** A published page that shows [cec_city_page city="<city>"], or ''. */
	private static function city_page( $city ) {
		global $wpdb;
		$like = '%' . $wpdb->esc_like( '[cec_city_page city="' . $city . '"' ) . '%';
		$id   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status = 'publish' AND post_content LIKE %s ORDER BY ID LIMIT 1", $like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $id ? get_permalink( $id ) : '';
	}

	private static function url( $url ) {
		$url = trim( (string) $url );
		return 0 === strpos( $url, '/' ) ? home_url( $url ) : $url;
	}
}
