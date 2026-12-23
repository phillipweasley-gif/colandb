<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Google reviews in the bar guide (1.60.0). Owner, 2026-12-23: Google
 * reviews loaded live, "kept in the free limit".
 *
 * How it stays inside Google's rules and free allowance:
 * - Google's Places policies don't allow saving review text, so nothing
 *   is stored: reviews are fetched only when someone opens a bar's
 *   details card (GET cec/v1/guide/reviews/<venue id>), shown, and
 *   forgotten. Only the Google place id is kept (allowed indefinitely),
 *   as venue term meta `cec_guide_place_id`.
 * - Each fetch is one Place Details request with the fields rating,
 *   userRatingCount, googleMapsUri and reviews (Google bills it on the
 *   "Place Details Enterprise + Atmosphere" SKU, 1,000 free a month as of
 *   2026-12). A monthly cap (default 900, Events → Bar Guide) is counted
 *   here before every request; once reached, the card shows only a free
 *   "See reviews on Google Maps" link until the next month.
 * - One visitor (hashed IP) can fetch at most 20 times in 10 minutes, so
 *   nobody can run the allowance down by clicking.
 * - Responses are sent no-store so the CDN can't cache review text.
 * - The display follows Google's attribution rules (in guide.js): Google
 *   Maps attribution, each author's photo, name and profile link, the
 *   relative date, a link to the review on Google Maps and the report
 *   link, set apart from COL&B's own text.
 *
 * Settings (Events → Bar Guide): Google API key (never sent to browsers),
 * monthly cap, this month's count, and a button that looks up missing
 * place ids with Text Search (IDs only). Every failure goes to
 * CEC_Guide_Log.
 */
class CEC_Venue_Reviews {

	const KEY_OPTION   = 'cec_guide_google_key';
	const CAP_OPTION   = 'cec_guide_reviews_cap';
	const USAGE_OPTION = 'cec_guide_reviews_usage';
	const DEFAULT_CAP  = 900;
	const VISITOR_MAX  = 20;
	const VISITOR_WIN  = 600;

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_filter( 'cec_guide_detail_extra', array( __CLASS__, 'detail_html' ), 10, 2 );
		add_action( 'cec_venue_edit_form_fields', array( __CLASS__, 'edit_field' ), 40 );
		add_action( 'edited_cec_venue', array( __CLASS__, 'save_field' ) );
		add_action( 'cec_guide_admin_sections', array( __CLASS__, 'admin_section' ) );
		add_action( 'cec_guide_admin_handle', array( __CLASS__, 'admin_handle' ) );
	}

	/* ------------------------------------------------------------------
	 * Settings and the monthly count
	 * ---------------------------------------------------------------- */

	public static function key() {
		return trim( (string) get_option( self::KEY_OPTION, '' ) );
	}

	public static function cap() {
		$cap = get_option( self::CAP_OPTION, '' );
		return '' === $cap ? self::DEFAULT_CAP : max( 0, (int) $cap );
	}

	/** This month's counts: details, search. */
	public static function usage() {
		$u     = get_option( self::USAGE_OPTION, array() );
		$month = current_time( 'Y-m' );
		if ( ! is_array( $u ) || ( $u['month'] ?? '' ) !== $month ) {
			$u = array( 'month' => $month, 'details' => 0, 'search' => 0 );
		}
		return $u;
	}

	private static function count( $what ) {
		$u          = self::usage();
		$u[ $what ] = (int) ( $u[ $what ] ?? 0 ) + 1;
		update_option( self::USAGE_OPTION, $u, false );
		return $u[ $what ];
	}

	public static function place_id( $term_id ) {
		return (string) get_term_meta( (int) $term_id, 'cec_guide_place_id', true );
	}

	/** Google place ids are letters, digits, "-" and "_". */
	public static function set_place_id( $term_id, $place_id ) {
		$place_id = trim( (string) $place_id );
		if ( '' !== $place_id && ! preg_match( '/^[A-Za-z0-9_-]{10,300}$/', $place_id ) ) {
			return new WP_Error( 'cec_place_id', __( 'That doesn\'t look like a Google place ID.', 'cec' ) );
		}
		update_term_meta( (int) $term_id, 'cec_guide_place_id', $place_id );
		return true;
	}

	/** Free link to a place's reviews on Google Maps (no API call). */
	public static function maps_link( $place_id ) {
		return 'https://www.google.com/maps/place/?q=place_id:' . rawurlencode( $place_id );
	}

	/* ------------------------------------------------------------------
	 * Google calls
	 * ---------------------------------------------------------------- */

	/**
	 * One Place Details request. Counted against the cap first.
	 *
	 * @return array|WP_Error rating, count, maps_url, reviews[].
	 */
	public static function fetch( $term_id ) {
		$v    = CEC_Venue_Guide::venue( $term_id );
		$name = $v ? $v['name'] : '#' . (int) $term_id;
		$pid  = self::place_id( $term_id );
		if ( '' === self::key() || '' === $pid ) {
			return new WP_Error( 'cec_reviews_off', 'Reviews are not set up for this place.', array( 'status' => 404 ) );
		}
		$u = self::usage();
		if ( (int) $u['details'] >= self::cap() ) {
			if ( (int) $u['details'] === self::cap() ) {
				self::count( 'details' ); // Log the cap once a month.
				CEC_Guide_Log::add( 'warning', $name, sprintf( 'Monthly review limit (%d) reached; reviews show again next month.', self::cap() ) );
			}
			return new WP_Error( 'cec_reviews_cap', 'Monthly limit reached.', array( 'status' => 429 ) );
		}
		self::count( 'details' );
		$res = wp_remote_get(
			'https://places.googleapis.com/v1/places/' . rawurlencode( $pid ) . '?languageCode=en',
			array(
				'timeout' => 8,
				'headers' => array(
					'X-Goog-Api-Key'   => self::key(),
					'X-Goog-FieldMask' => 'rating,userRatingCount,googleMapsUri,reviews',
				),
			)
		);
		if ( is_wp_error( $res ) ) {
			CEC_Guide_Log::add( 'error', $name, 'Google reviews request failed: ' . $res->get_error_message() );
			return new WP_Error( 'cec_reviews_http', 'Google did not answer.', array( 'status' => 502 ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( 200 !== $code || ! is_array( $body ) ) {
			$msg = is_array( $body ) && isset( $body['error']['message'] ) ? $body['error']['message'] : 'HTTP ' . $code;
			CEC_Guide_Log::add( 'error', $name, 'Google reviews request refused: ' . $msg );
			return new WP_Error( 'cec_reviews_google', 'Google refused the request.', array( 'status' => 502 ) );
		}
		return self::clean( $body, $pid );
	}

	/** Keeps only what the card shows, with https links only. */
	public static function clean( $body, $place_id ) {
		$https = function ( $u ) {
			$u = (string) $u;
			return preg_match( '#^https://#i', $u ) ? esc_url_raw( $u, array( 'https' ) ) : '';
		};
		$out = array(
			'rating'   => isset( $body['rating'] ) ? round( (float) $body['rating'], 1 ) : null,
			'count'    => isset( $body['userRatingCount'] ) ? (int) $body['userRatingCount'] : 0,
			'maps_url' => $https( $body['googleMapsUri'] ?? '' ),
			'reviews'  => array(),
		);
		if ( '' === $out['maps_url'] ) {
			$out['maps_url'] = self::maps_link( $place_id );
		}
		foreach ( array_slice( (array) ( $body['reviews'] ?? array() ), 0, 5 ) as $r ) {
			$text = (string) ( $r['text']['text'] ?? ( $r['originalText']['text'] ?? '' ) );
			$out['reviews'][] = array(
				'rating'     => isset( $r['rating'] ) ? (int) $r['rating'] : 0,
				'text'       => wp_strip_all_tags( $text ),
				'translated' => isset( $r['text'], $r['originalText'] ) && ( $r['text']['languageCode'] ?? '' ) !== ( $r['originalText']['languageCode'] ?? '' ),
				'when'       => sanitize_text_field( (string) ( $r['relativePublishTimeDescription'] ?? '' ) ),
				'author'     => sanitize_text_field( (string) ( $r['authorAttribution']['displayName'] ?? '' ) ),
				'author_url' => $https( $r['authorAttribution']['uri'] ?? '' ),
				'photo'      => $https( $r['authorAttribution']['photoUri'] ?? '' ),
				'url'        => $https( $r['googleMapsUri'] ?? '' ),
				'flag_url'   => $https( $r['flagContentUri'] ?? '' ),
			);
		}
		return $out;
	}

	/**
	 * Text Search (IDs only) for a listed venue with no place id.
	 *
	 * @return string|WP_Error The place id.
	 */
	public static function find_place_id( $term_id ) {
		$v = CEC_Venue_Guide::venue( $term_id );
		if ( ! $v || '' === self::key() ) {
			return new WP_Error( 'cec_reviews_off', 'No key or no such place.' );
		}
		$query = trim( implode( ', ', array_filter( array( $v['name'], $v['address'], $v['city'], $v['region'] ) ) ) );
		self::count( 'search' );
		$res = wp_remote_post(
			'https://places.googleapis.com/v1/places:searchText',
			array(
				'timeout' => 8,
				'headers' => array(
					'Content-Type'     => 'application/json',
					'X-Goog-Api-Key'   => self::key(),
					'X-Goog-FieldMask' => 'places.id',
				),
				'body'    => wp_json_encode( array( 'textQuery' => $query, 'pageSize' => 1 ) ),
			)
		);
		if ( is_wp_error( $res ) ) {
			CEC_Guide_Log::add( 'error', $v['name'], 'Google place search failed: ' . $res->get_error_message() );
			return $res;
		}
		$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		$code = (int) wp_remote_retrieve_response_code( $res );
		if ( 200 !== $code || empty( $body['places'][0]['id'] ) ) {
			$msg = isset( $body['error']['message'] ) ? $body['error']['message'] : ( 200 === $code ? 'no match for "' . $query . '"' : 'HTTP ' . $code );
			CEC_Guide_Log::add( 'warning', $v['name'], 'Google place search: ' . $msg );
			return new WP_Error( 'cec_place_none', $msg );
		}
		$ok = self::set_place_id( $term_id, $body['places'][0]['id'] );
		if ( is_wp_error( $ok ) ) {
			CEC_Guide_Log::add( 'error', $v['name'], $ok->get_error_message() );
			return $ok;
		}
		CEC_Guide_Log::add( 'info', $v['name'], 'Found its Google place ID by searching "' . $query . '". Check the reviews are for the right place.' );
		return $body['places'][0]['id'];
	}

	/* ------------------------------------------------------------------
	 * Public route
	 * ---------------------------------------------------------------- */

	public static function routes() {
		register_rest_route(
			'cec/v1',
			'/guide/reviews/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	private static function visitor_ok() {
		$ip   = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$key  = 'cec_rv_' . substr( wp_hash( $ip ), 0, 20 );
		$hits = (int) get_transient( $key );
		if ( $hits >= self::VISITOR_MAX ) {
			return false;
		}
		set_transient( $key, $hits + 1, self::VISITOR_WIN );
		return true;
	}

	public static function rest( WP_REST_Request $r ) {
		$id = (int) $r['id'];
		$v  = CEC_Venue_Guide::venue( $id );
		if ( ! $v || ! $v['listed'] ) {
			$out = new WP_Error( 'cec_reviews_none', 'No such place.', array( 'status' => 404 ) );
		} elseif ( ! self::visitor_ok() ) {
			$out = new WP_Error( 'cec_reviews_slow', 'Too many requests. Try again in a few minutes.', array( 'status' => 429 ) );
		} else {
			$out = self::fetch( $id );
		}
		if ( is_wp_error( $out ) ) {
			$pid = self::place_id( $id );
			$out = new WP_REST_Response(
				array(
					'error'    => $out->get_error_code(),
					'maps_url' => '' !== $pid ? self::maps_link( $pid ) : '',
				),
				(int) ( $out->get_error_data()['status'] ?? 500 )
			);
		} else {
			$out = new WP_REST_Response( $out, 200 );
		}
		$out->header( 'Cache-Control', 'no-store, max-age=0' );
		return $out;
	}

	/* ------------------------------------------------------------------
	 * Output
	 * ---------------------------------------------------------------- */

	/** Placeholder in a place's details card; guide.js fills it on open. */
	public static function detail_html( $html, $v ) {
		$pid = self::place_id( $v['id'] );
		if ( '' === $pid || '' === self::key() ) {
			return $html;
		}
		$h  = '<section class="cec-gb-reviews" data-reviews-url="' . esc_url( rest_url( 'cec/v1/guide/reviews/' . (int) $v['id'] ) ) . '" data-maps-url="' . esc_url( self::maps_link( $pid ) ) . '">';
		$h .= '<h4 class="cec-gb-detail-sub">' . esc_html__( 'Reviews from Google', 'cec' ) . '</h4>';
		$h .= '<div class="cec-gb-reviews-body"><p class="cec-gb-reviews-wait">' . esc_html__( 'Loading reviews…', 'cec' ) . '</p></div>';
		$h .= '<noscript><p><a href="' . esc_url( self::maps_link( $pid ) ) . '" rel="noopener" target="_blank">' . esc_html__( 'See reviews on Google Maps', 'cec' ) . '</a></p></noscript>';
		return $html . $h . '</section>';
	}

	/* ------------------------------------------------------------------
	 * wp-admin: venue field and Bar Guide settings
	 * ---------------------------------------------------------------- */

	public static function edit_field( $term ) {
		wp_nonce_field( 'cec_venue_reviews', 'cec_venue_reviews_nonce' );
		?>
		<tr class="form-field">
			<th scope="row"><label for="cec_guide_place_id"><?php esc_html_e( 'Google place ID', 'cec' ); ?></label></th>
			<td><input type="text" name="cec_guide_place_id" id="cec_guide_place_id" value="<?php echo esc_attr( self::place_id( $term->term_id ) ); ?>">
			<p class="description"><?php esc_html_e( 'Used to show this place\'s Google reviews in the bar guide. Events → Bar Guide can look it up for you.', 'cec' ); ?></p></td>
		</tr>
		<?php
	}

	public static function save_field( $term_id ) {
		if ( ! isset( $_POST['cec_venue_reviews_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['cec_venue_reviews_nonce'] ), 'cec_venue_reviews' ) || ! current_user_can( 'manage_categories' ) ) {
			return;
		}
		$ok = self::set_place_id( $term_id, isset( $_POST['cec_guide_place_id'] ) ? sanitize_text_field( wp_unslash( $_POST['cec_guide_place_id'] ) ) : '' );
		if ( is_wp_error( $ok ) ) {
			CEC_Guide_Log::add( 'error', (string) get_term_field( 'name', $term_id, 'cec_venue' ), $ok->get_error_message() );
		}
	}

	public static function admin_handle( $do ) {
		if ( 'reviews_save' === $do ) {
			if ( isset( $_POST['cec_google_key'] ) && '' !== trim( (string) wp_unslash( $_POST['cec_google_key'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- checked in CEC_Guide_Admin::handle().
				update_option( self::KEY_OPTION, sanitize_text_field( wp_unslash( $_POST['cec_google_key'] ) ), false ); // phpcs:ignore WordPress.Security.NonceVerification
			}
			if ( ! empty( $_POST['cec_google_key_remove'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
				delete_option( self::KEY_OPTION );
			}
			if ( isset( $_POST['cec_reviews_cap'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
				update_option( self::CAP_OPTION, (string) min( 100000, absint( $_POST['cec_reviews_cap'] ) ), false ); // phpcs:ignore WordPress.Security.NonceVerification
			}
			CEC_Guide_Log::add( 'info', '', 'Review settings saved.' );
		} elseif ( 'reviews_find' === $do ) {
			$found = 0;
			foreach ( CEC_Venue_Guide::listed() as $v ) {
				if ( '' === self::place_id( $v['id'] ) && ! is_wp_error( self::find_place_id( $v['id'] ) ) ) {
					++$found;
				}
			}
			CEC_Guide_Log::add( 'info', '', sprintf( 'Looked up missing Google place IDs: %d found.', $found ) );
		}
	}

	public static function admin_section() {
		$u = self::usage();
		echo '<h2>' . esc_html__( 'Google reviews', 'cec' ) . '</h2>';
		echo '<p>' . esc_html__( 'Reviews load from Google only when someone opens a bar, and are never saved. The monthly limit keeps this inside Google\'s free allowance (1,000 a month); when it is reached, cards show a "See reviews on Google Maps" link until next month.', 'cec' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'cec_guide_admin' );
		echo '<input type="hidden" name="action" value="cec_guide_admin"><input type="hidden" name="cec_do" value="reviews_save">';
		echo '<table class="form-table"><tr><th><label for="cec_google_key">' . esc_html__( 'Google API key', 'cec' ) . '</label></th><td>';
		echo '<input type="password" id="cec_google_key" name="cec_google_key" value="" autocomplete="off" class="regular-text" placeholder="' . esc_attr( '' !== self::key() ? __( 'Saved (type a new key to replace it)', 'cec' ) : __( 'Not set', 'cec' ) ) . '">';
		if ( '' !== self::key() ) {
			echo ' <label><input type="checkbox" name="cec_google_key_remove" value="1"> ' . esc_html__( 'Remove the key (turns reviews off)', 'cec' ) . '</label>';
		}
		echo '<p class="description">' . esc_html__( 'Kept on the server; never sent to visitors. Restrict it to "Places API (New)" in Google Cloud.', 'cec' ) . '</p></td></tr>';
		echo '<tr><th><label for="cec_reviews_cap">' . esc_html__( 'Monthly limit', 'cec' ) . '</label></th><td><input type="number" min="0" max="100000" id="cec_reviews_cap" name="cec_reviews_cap" value="' . (int) self::cap() . '"> ';
		/* translators: 1: count, 2: month */
		echo '<p class="description">' . esc_html( sprintf( __( 'Review loads this month (%2$s): %1$d. Place look-ups: %3$d.', 'cec' ), (int) $u['details'], $u['month'], (int) $u['search'] ) ) . '</p></td></tr></table>';
		submit_button( __( 'Save review settings', 'cec' ) );
		echo '</form>';
		if ( '' !== self::key() ) {
			echo '<p>' . CEC_Guide_Admin::button( 'reviews_find', __( 'Look up missing Google place IDs', 'cec' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
	}
}
