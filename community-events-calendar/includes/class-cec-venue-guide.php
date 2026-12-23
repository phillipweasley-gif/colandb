<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bar and venue guide (1.59.0): `[cec_venue_guide]`, a public list of the
 * saved venues marked "Show in the bar guide", grouped by city, with
 * address, a short description, links and the next event there.
 *
 * Guide fields are venue term meta, edited on the venue's wp-admin screen
 * (Events → Venues) or through the intake route `cec/v1/intake/venues/<id>`:
 * - cec_guide          '1' = listed in the guide
 * - cec_guide_kind     bar | club | restaurant | store | community | other
 * - cec_guide_summary  one or two sentences
 * - cec_guide_website, cec_guide_instagram, cec_guide_facebook  https links
 * The address, city, state and country are the venue's existing fields
 * (cec_address, cec_city, cec_region, cec_country).
 *
 * Shortcode attributes: region (state, default "OH"; blank = everywhere),
 * city (only that city, used by the city pages), heading ("yes"/"no":
 * show a heading per city), layout ("banner" or "list"; 1.60.0).
 *
 * 1.60.0: with no city the guide shows as a banner (CEC_Guide_Banner):
 * city buttons over a side-scrolling row of photo cards, and a details
 * card per place. The city pages keep the plain list (layout="list").
 * Photos come from CEC_Venue_Photos.
 */
class CEC_Venue_Guide {

	const KINDS = array( 'bar', 'club', 'restaurant', 'store', 'community', 'other' );

	const LINKS = array( 'website', 'instagram', 'facebook' );

	public static function init() {
		add_shortcode( 'cec_venue_guide', array( __CLASS__, 'shortcode' ) );
		add_action( 'cec_venue_edit_form_fields', array( __CLASS__, 'edit_fields' ), 20 );
		add_action( 'edited_cec_venue', array( __CLASS__, 'save_fields' ) );
	}

	public static function kind_labels() {
		return array(
			'bar'        => __( 'Bar', 'cec' ),
			'club'       => __( 'Nightclub', 'cec' ),
			'restaurant' => __( 'Restaurant or café', 'cec' ),
			'store'      => __( 'Store', 'cec' ),
			'community'  => __( 'Community space', 'cec' ),
			'other'      => __( 'Other', 'cec' ),
		);
	}

	/* ------------------------------------------------------------------
	 * Data
	 * ---------------------------------------------------------------- */

	/** One venue's guide fields and place. */
	public static function venue( $term_id ) {
		$term = get_term( (int) $term_id, 'cec_venue' );
		if ( ! $term || is_wp_error( $term ) ) {
			return null;
		}
		$m    = function ( $k ) use ( $term ) {
			return (string) get_term_meta( $term->term_id, $k, true );
		};
		$out  = array(
			'id'       => (int) $term->term_id,
			'name'     => html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ),
			'link'     => get_term_link( $term ),
			'listed'   => '1' === $m( 'cec_guide' ),
			'kind'     => $m( 'cec_guide_kind' ),
			'summary'  => $m( 'cec_guide_summary' ),
			'address'  => $m( 'cec_address' ),
			'city'     => $m( 'cec_city' ),
			'region'   => $m( 'cec_region' ),
			'country'  => $m( 'cec_country' ),
			'map_url'  => $m( 'cec_url' ),
			'links'    => array(),
			'photos'   => CEC_Venue_Photos::data( $term->term_id ),
		);
		foreach ( self::LINKS as $k ) {
			$out['links'][ $k ] = $m( 'cec_guide_' . $k );
		}
		if ( is_wp_error( $out['link'] ) ) {
			$out['link'] = '';
		}
		return $out;
	}

	/**
	 * Listed venues, sorted by city then name.
	 *
	 * @param array $filter region (state name or code), city.
	 */
	public static function listed( $filter = array() ) {
		$filter = wp_parse_args( $filter, array( 'region' => '', 'city' => '' ) );
		$ids    = get_terms(
			array(
				'taxonomy'   => 'cec_venue',
				'hide_empty' => false,
				'fields'     => 'ids',
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					array(
						'key'   => 'cec_guide',
						'value' => '1',
					),
				),
			)
		);
		$want_region = '' === trim( $filter['region'] ) ? '' : self::norm_region( $filter['region'] );
		$want_city   = strtolower( trim( $filter['city'] ) );
		$out         = array();
		foreach ( is_wp_error( $ids ) ? array() : $ids as $id ) {
			$v = self::venue( $id );
			if ( ! $v ) {
				continue;
			}
			if ( '' !== $want_region && self::norm_region( $v['region'] ) !== $want_region ) {
				continue;
			}
			if ( '' !== $want_city && strtolower( trim( $v['city'] ) ) !== $want_city ) {
				continue;
			}
			$out[] = $v;
		}
		usort(
			$out,
			function ( $a, $b ) {
				$c = strcasecmp( $a['city'], $b['city'] );
				return $c ? $c : strcasecmp( $a['name'], $b['name'] );
			}
		);
		return $out;
	}

	/** "OH", "Ohio", "ohio" → "ohio". Other text is compared as typed. */
	private static function norm_region( $text ) {
		$name = CEC_Locations::region( (string) $text );
		return strtolower( '' !== $name ? $name : trim( (string) $text ) );
	}

	/** The next published event at a venue (any date from now), or null. */
	public static function next_event( $term_id ) {
		$q = get_posts(
			array(
				'post_type'      => 'cec_event',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'meta_key'       => '_cec_start', // phpcs:ignore WordPress.DB.SlowDBQuery
				'orderby'        => 'meta_value',
				'order'          => 'ASC',
				'no_found_rows'  => true,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					array(
						'key'     => '_cec_start',
						'value'   => current_time( 'Y-m-d\TH:i' ),
						'compare' => '>=',
					),
				),
				'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					array(
						'taxonomy' => 'cec_venue',
						'terms'    => (int) $term_id,
					),
				),
			)
		);
		return $q ? $q[0] : null;
	}

	/**
	 * 1.60.0: the next published events at a venue, one per series (a
	 * repeating night shows once, at its next date, with 'repeats' true).
	 *
	 * @return array[] CEC_Event_Helper::data() rows plus 'repeats'.
	 */
	public static function upcoming( $term_id, $count = 4 ) {
		$posts = get_posts(
			array(
				'post_type'      => 'cec_event',
				'post_status'    => 'publish',
				'posts_per_page' => 60,
				'meta_key'       => '_cec_start', // phpcs:ignore WordPress.DB.SlowDBQuery
				'orderby'        => 'meta_value',
				'order'          => 'ASC',
				'no_found_rows'  => true,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					array(
						'key'     => '_cec_start',
						'value'   => current_time( 'Y-m-d\TH:i' ),
						'compare' => '>=',
					),
				),
				'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					array(
						'taxonomy' => 'cec_venue',
						'terms'    => (int) $term_id,
					),
				),
			)
		);
		$seen = array();
		$out  = array();
		foreach ( $posts as $p ) {
			$occ    = CEC_Recurrence::is_occurrence( $p->ID );
			$series = $occ ? CEC_Recurrence::get_parent_id( $p->ID ) : $p->ID;
			if ( isset( $seen[ $series ] ) ) {
				$out[ $seen[ $series ] ]['repeats'] = true;
				continue;
			}
			$data = CEC_Event_Helper::data( $p->ID );
			if ( 'cancelled' === $data['event_status'] ) {
				continue;
			}
			$data['repeats'] = $occ || ! empty( $data['is_recurring_root'] );
			$seen[ $series ] = count( $out );
			$out[]           = $data;
			if ( count( $out ) >= $count ) {
				break;
			}
		}
		return $out;
	}

	/* ------------------------------------------------------------------
	 * Saving (shared by the wp-admin screen and the intake route)
	 * ---------------------------------------------------------------- */

	/**
	 * Sets the guide fields given; leaves the others alone.
	 *
	 * @param array $f listed (bool), kind, summary, website, instagram, facebook.
	 * @return true|WP_Error
	 */
	public static function update( $term_id, $f ) {
		if ( isset( $f['kind'] ) && '' !== $f['kind'] && ! in_array( $f['kind'], self::KINDS, true ) ) {
			/* translators: %s: comma-separated list */
			return new WP_Error( 'cec_guide_kind', sprintf( __( 'kind must be one of: %s.', 'cec' ), implode( ', ', self::KINDS ) ) );
		}
		foreach ( self::LINKS as $k ) {
			if ( ! empty( $f[ $k ] ) && ! preg_match( '#^https://#i', (string) $f[ $k ] ) ) {
				/* translators: %s: field name */
				return new WP_Error( 'cec_guide_link', sprintf( __( '%s must be an https:// link.', 'cec' ), $k ) );
			}
		}
		if ( isset( $f['listed'] ) ) {
			update_term_meta( $term_id, 'cec_guide', $f['listed'] ? '1' : '0' );
		}
		if ( isset( $f['kind'] ) ) {
			update_term_meta( $term_id, 'cec_guide_kind', (string) $f['kind'] );
		}
		if ( isset( $f['summary'] ) ) {
			update_term_meta( $term_id, 'cec_guide_summary', sanitize_textarea_field( (string) $f['summary'] ) );
		}
		foreach ( self::LINKS as $k ) {
			if ( isset( $f[ $k ] ) ) {
				update_term_meta( $term_id, 'cec_guide_' . $k, esc_url_raw( (string) $f[ $k ], array( 'https' ) ) );
			}
		}
		return true;
	}

	public static function edit_fields( $term ) {
		$v = self::venue( $term->term_id );
		wp_nonce_field( 'cec_venue_guide', 'cec_venue_guide_nonce' );
		?>
		<tr class="form-field">
			<th scope="row"><?php esc_html_e( 'Bar guide', 'cec' ); ?></th>
			<td><label><input type="checkbox" name="cec_guide" value="1" <?php checked( $v['listed'] ); ?>> <?php esc_html_e( 'Show this place in the bar and venue guide', 'cec' ); ?></label></td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="cec_guide_kind"><?php esc_html_e( 'Kind of place', 'cec' ); ?></label></th>
			<td><select name="cec_guide_kind" id="cec_guide_kind"><option value=""><?php esc_html_e( '(not set)', 'cec' ); ?></option>
			<?php foreach ( self::kind_labels() as $k => $label ) : ?>
				<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $v['kind'], $k ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
			</select></td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="cec_guide_summary"><?php esc_html_e( 'Guide description', 'cec' ); ?></label></th>
			<td><textarea name="cec_guide_summary" id="cec_guide_summary" rows="3"><?php echo esc_textarea( $v['summary'] ); ?></textarea>
			<p class="description"><?php esc_html_e( 'One or two sentences shown in the guide.', 'cec' ); ?></p></td>
		</tr>
		<?php foreach ( array( 'website' => __( 'Website', 'cec' ), 'instagram' => __( 'Instagram', 'cec' ), 'facebook' => __( 'Facebook', 'cec' ) ) as $k => $label ) : ?>
		<tr class="form-field">
			<th scope="row"><label for="cec_guide_<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td><input type="url" name="cec_guide_<?php echo esc_attr( $k ); ?>" id="cec_guide_<?php echo esc_attr( $k ); ?>" value="<?php echo esc_attr( $v['links'][ $k ] ); ?>" placeholder="https://"></td>
		</tr>
		<?php endforeach;
	}

	public static function save_fields( $term_id ) {
		if ( ! isset( $_POST['cec_venue_guide_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['cec_venue_guide_nonce'] ), 'cec_venue_guide' ) || ! current_user_can( 'manage_categories' ) ) {
			return;
		}
		$f = array(
			'listed'  => ! empty( $_POST['cec_guide'] ),
			'kind'    => isset( $_POST['cec_guide_kind'] ) ? sanitize_key( $_POST['cec_guide_kind'] ) : '',
			'summary' => isset( $_POST['cec_guide_summary'] ) ? wp_unslash( $_POST['cec_guide_summary'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sanitized in update().
		);
		foreach ( self::LINKS as $k ) {
			$f[ $k ] = isset( $_POST[ 'cec_guide_' . $k ] ) ? esc_url_raw( wp_unslash( $_POST[ 'cec_guide_' . $k ] ), array( 'https' ) ) : '';
		}
		if ( '' !== $f['kind'] && ! in_array( $f['kind'], self::KINDS, true ) ) {
			$f['kind'] = '';
		}
		self::update( $term_id, $f );
	}

	/* ------------------------------------------------------------------
	 * Output
	 * ---------------------------------------------------------------- */

	/** The guide and city pages share assets/css/guide.css. */
	public static function enqueue() {
		CEC_Faq_Accordion::register();
		wp_enqueue_style( 'cec-guide', CEC_URL . 'assets/css/guide.css', array( CEC_Faq_Accordion::STYLE ), CEC_VERSION ); // 1.65.0: the question rows' styles moved to faq.css.
	}

	public static function shortcode( $atts ) {
		$atts   = shortcode_atts(
			array(
				'region'       => 'OH',
				'city'         => '',
				'heading'      => 'yes',
				'layout'       => '',
				'eyebrow'      => __( 'where are you heading tonight?', 'cec' ),
				'title'        => __( 'Ohio\'s queer bars and spaces', 'cec' ),
				'calendar_url' => home_url( '/community-events/' ),
				'heading_tag'  => 'h2',
				'intro'        => '',
			),
			$atts
		);
		self::enqueue();
		$venues = self::listed( array( 'region' => $atts['region'], 'city' => $atts['city'] ) );
		if ( ! $venues ) {
			return '<p class="cec-guide-empty">' . esc_html__( 'No places listed yet.', 'cec' ) . '</p>';
		}
		$layout = '' !== $atts['layout'] ? $atts['layout'] : ( '' === trim( $atts['city'] ) ? 'banner' : 'list' );
		if ( 'banner' === $layout ) {
			return CEC_Guide_Banner::render( $venues, $atts );
		}
		$kinds = self::kind_labels();
		$out   = '<div class="cec-venue-guide">';
		$city  = null;
		foreach ( $venues as $v ) {
			if ( 'yes' === $atts['heading'] && $v['city'] !== $city ) {
				if ( null !== $city ) {
					$out .= '</ul>';
				}
				$city = $v['city'];
				$out .= '<h2 class="cec-guide-city" id="' . esc_attr( 'city-' . sanitize_title( $city ) ) . '">' . esc_html( '' !== $city ? $city : __( 'Other places', 'cec' ) ) . '</h2><ul class="cec-guide-list">';
			} elseif ( null === $city ) {
				$city = $v['city'];
				$out .= '<ul class="cec-guide-list">';
			}
			$out .= self::card_html( $v, $kinds );
		}
		$out .= '</ul>';
		// 1.62.0: schema.org ItemList for search and answer engines.
		$name = '' !== trim( $atts['city'] ) ? sprintf( /* translators: %s: city */ __( 'LGBTQ+ bars and places in %s', 'cec' ), trim( $atts['city'] ) ) : __( 'LGBTQ+ bars and places', 'cec' );
		$out .= CEC_Guide_Schema::tag( CEC_Guide_Schema::item_list( $venues, $name ) );
		return $out . '</div>';
	}

	private static function card_html( $v, $kinds ) {
		$h = '<li class="cec-guide-item"><h3 class="cec-guide-name">';
		$h .= $v['link'] ? '<a href="' . esc_url( $v['link'] ) . '">' . esc_html( $v['name'] ) . '</a>' : esc_html( $v['name'] );
		$h .= '</h3>';
		if ( isset( $kinds[ $v['kind'] ] ) ) {
			$h .= '<span class="cec-guide-kind">' . esc_html( $kinds[ $v['kind'] ] ) . '</span>';
		}
		$place = trim( implode( ', ', array_filter( array( $v['address'], $v['city'] ) ) ) );
		if ( '' !== $place ) {
			$h .= '<p class="cec-guide-address">';
			$h .= $v['map_url'] ? '<a href="' . esc_url( $v['map_url'] ) . '" rel="noopener" target="_blank">' . esc_html( $place ) . '</a>' : esc_html( $place );
			$h .= '</p>';
		}
		if ( '' !== $v['summary'] ) {
			$h .= '<p class="cec-guide-summary">' . esc_html( $v['summary'] ) . '</p>';
		}
		$links = array();
		foreach ( array( 'website' => __( 'Website', 'cec' ), 'instagram' => __( 'Instagram', 'cec' ), 'facebook' => __( 'Facebook', 'cec' ) ) as $k => $label ) {
			if ( '' !== $v['links'][ $k ] ) {
				$links[] = '<a href="' . esc_url( $v['links'][ $k ] ) . '" rel="noopener" target="_blank">' . esc_html( $label ) . '</a>';
			}
		}
		if ( $links ) {
			$h .= '<p class="cec-guide-links">' . implode( ' · ', $links ) . '</p>';
		}
		$next = self::next_event( $v['id'] );
		if ( $next ) {
			$start = (string) get_post_meta( $next->ID, '_cec_start', true );
			$when  = $start ? date_i18n( 'D, M j', strtotime( $start ) ) : '';
			/* translators: 1: date, 2: event title */
			$h .= '<p class="cec-guide-next">' . sprintf( esc_html__( 'Next: %1$s, %2$s', 'cec' ), esc_html( $when ), '<a href="' . esc_url( get_permalink( $next ) ) . '">' . esc_html( CEC_Event_Helper::plain_text( $next->post_title ) ) . '</a>' ) . '</p>';
		}
		return $h . '</li>';
	}
}
