<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hidden organizations (1.54.0).
 *
 * Owner, 2026-12-14: "Remove all mention of the Columbus Leather Collective
 * from the website ... without deleting the content". Events and pages can
 * be set to Draft, but an organization or titleholder is a term, which has
 * no draft state. "Hidden" is that state for a term:
 *
 * - its page (/partner/<slug>/) and its feed answer "not found";
 * - it is left out of every list on the public site: the homepage grids,
 *   menus, the Submit an Event and guest-edit dropdowns, the email-updates
 *   choices, the organization chips on event pages, "next event" links;
 * - it is left out of the Yoast sitemap;
 * - nothing is deleted. Its profile, logo and event links stay, wp-admin
 *   still shows it (Events → Partner Organizations), and unticking Hidden
 *   brings it all back.
 *
 * Stored as term meta cec_hidden = '1'.
 */
class CEC_Org_Visibility {

	const TAX  = 'cec_partner_org';
	const META = 'cec_hidden';

	/** @var int[]|null Hidden term IDs, read once per request. */
	private static $hidden = null;

	public static function init() {
		add_filter( 'terms_clauses', array( __CLASS__, 'terms_clauses' ), 10, 3 );
		add_filter( 'get_the_terms', array( __CLASS__, 'drop_hidden' ), 10, 3 );
		add_filter( 'get_object_terms', array( __CLASS__, 'drop_hidden_object_terms' ), 10, 4 );
		add_action( 'template_redirect', array( __CLASS__, 'not_found' ), 0 );
		add_filter( 'wpseo_exclude_from_sitemap_by_term_ids', array( __CLASS__, 'sitemap_exclude' ) );
		add_action( self::TAX . '_edit_form_fields', array( __CLASS__, 'edit_field' ), 30 );
		add_action( 'edited_' . self::TAX, array( __CLASS__, 'save_field' ), 30 );
		add_filter( 'manage_edit-' . self::TAX . '_columns', array( __CLASS__, 'admin_columns' ), 20 );
		add_filter( 'manage_' . self::TAX . '_custom_column', array( __CLASS__, 'admin_column' ), 20, 3 );
	}

	/** IDs of hidden organizations (read straight from the database, so no term query is filtered while working it out). */
	public static function hidden_ids() {
		if ( null === self::$hidden ) {
			global $wpdb;
			self::$hidden = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT term_id FROM {$wpdb->termmeta} WHERE meta_key = %s AND meta_value = '1'", self::META ) ) );
		}
		return self::$hidden;
	}

	public static function is_hidden( $term_id ) {
		return in_array( (int) $term_id, self::hidden_ids(), true );
	}

	/** Turns Hidden on or off for one organization. */
	public static function set_hidden( $term_id, $hidden ) {
		if ( $hidden ) {
			update_term_meta( (int) $term_id, self::META, '1' );
		} else {
			delete_term_meta( (int) $term_id, self::META );
		}
		self::$hidden = null;
		clean_term_cache( (int) $term_id, self::TAX );
		if ( class_exists( 'CEC_Orgs' ) ) {
			CEC_Orgs::refresh_pages();
		}
		do_action( 'elementor/hosting/page_cache/purge_everything' );
	}

	/**
	 * Hidden organizations are left out on the public site: the front end,
	 * its AJAX calls and the public REST API. wp-admin screens, and REST
	 * calls from someone who manages organizations (the editor), still see
	 * them so they can be edited and un-hidden.
	 */
	public static function applies() {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return false;
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST && current_user_can( 'manage_categories' ) ) {
			return false;
		}
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return false;
		}
		return true;
	}

	/** Every term query for organizations on the public site skips hidden ones. */
	public static function terms_clauses( $clauses, $taxonomies, $args ) {
		if ( ! in_array( self::TAX, (array) $taxonomies, true ) || ! self::applies() ) {
			return $clauses;
		}
		$ids = self::hidden_ids();
		if ( $ids ) {
			$clauses['where'] .= ' AND t.term_id NOT IN (' . implode( ',', $ids ) . ')';
		}
		return $clauses;
	}

	/** The organization chips on an event (cached relationships skip the query above). */
	public static function drop_hidden( $terms, $post_id, $taxonomy ) {
		if ( self::TAX !== $taxonomy || ! is_array( $terms ) || ! self::applies() || ! self::hidden_ids() ) {
			return $terms;
		}
		return array_values(
			array_filter(
				$terms,
				static function ( $t ) {
					return ! ( $t instanceof WP_Term && self::is_hidden( $t->term_id ) );
				}
			)
		);
	}

	public static function drop_hidden_object_terms( $terms, $object_ids, $taxonomies, $args ) {
		if ( ! in_array( self::TAX, (array) $taxonomies, true ) || ! is_array( $terms ) || ! self::applies() || ! self::hidden_ids() ) {
			return $terms;
		}
		return array_values(
			array_filter(
				$terms,
				static function ( $t ) {
					$id = $t instanceof WP_Term ? $t->term_id : ( is_numeric( $t ) ? (int) $t : 0 );
					return ! ( $id && self::is_hidden( $id ) );
				}
			)
		);
	}

	/** A hidden organization's page and feed answer "not found", for everyone. */
	public static function not_found() {
		$slug = get_query_var( self::TAX );
		if ( '' === $slug || ! self::hidden_ids() ) {
			return;
		}
		global $wpdb, $wp_query;
		$term_id = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT t.term_id FROM {$wpdb->terms} t JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id WHERE tt.taxonomy = %s AND t.slug = %s",
				self::TAX,
				sanitize_title( is_array( $slug ) ? reset( $slug ) : $slug )
			)
		);
		if ( ! $term_id || ! self::is_hidden( $term_id ) ) {
			return;
		}
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
		header( 'X-Robots-Tag: noindex' );
	}

	public static function sitemap_exclude( $ids ) {
		return array_values( array_unique( array_merge( array_map( 'intval', (array) $ids ), self::hidden_ids() ) ) );
	}

	public static function edit_field( $term ) {
		$on = self::is_hidden( $term->term_id );
		wp_nonce_field( 'cec_org_hidden_' . $term->term_id, 'cec_org_hidden_nonce' );
		?>
		<tr class="form-field">
			<th scope="row"><?php esc_html_e( 'Hidden', 'cec' ); ?></th>
			<td>
				<label><input type="checkbox" name="cec_org_hidden" value="1" <?php checked( $on ); ?> /> <?php esc_html_e( 'Hide from the website', 'cec' ); ?></label>
				<p class="description"><?php esc_html_e( 'Its page shows "not found" and it is left out of every list, form and filter on the site. Nothing is deleted: untick to bring it back.', 'cec' ); ?></p>
			</td>
		</tr>
		<?php
	}

	public static function save_field( $term_id ) {
		if ( ! isset( $_POST['cec_org_hidden_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['cec_org_hidden_nonce'] ) ), 'cec_org_hidden_' . $term_id ) || ! current_user_can( 'manage_categories' ) ) {
			return;
		}
		$want = ! empty( $_POST['cec_org_hidden'] );
		if ( $want !== self::is_hidden( $term_id ) ) {
			self::set_hidden( $term_id, $want );
		}
	}

	public static function admin_columns( $cols ) {
		$cols['cec_hidden'] = __( 'Hidden', 'cec' );
		return $cols;
	}

	public static function admin_column( $out, $column, $term_id ) {
		if ( 'cec_hidden' === $column ) {
			return self::is_hidden( $term_id ) ? esc_html__( 'Hidden', 'cec' ) : '—';
		}
		return $out;
	}
}
