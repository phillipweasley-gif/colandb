<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Venue photos for the bar guide (1.60.0): an outside (exterior) photo for
 * the guide's scrolling cards and an inside (interior) photo for the
 * details card that opens when someone picks a bar.
 *
 * Owner's rule: only photos the bar or host put online themselves (their
 * website or social accounts), never stock photos. So each photo keeps the
 * page it came from (`*_source`) for the record.
 *
 * Term meta on cec_venue:
 * - cec_guide_photo_exterior, cec_guide_photo_interior  attachment ids
 * - cec_guide_photo_exterior_source, cec_guide_photo_interior_source  https link
 *
 * Set on the venue's wp-admin screen (Events → Venues, media library
 * picker) or through the intake route with exterior_photo_url /
 * interior_photo_url (the image is copied into the media library).
 * Problems copying an image are written to the plugin's error log.
 */
class CEC_Venue_Photos {

	const WHICH = array( 'exterior', 'interior' );

	public static function init() {
		add_action( 'cec_venue_edit_form_fields', array( __CLASS__, 'edit_fields' ), 30 );
		add_action( 'edited_cec_venue', array( __CLASS__, 'save_fields' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_assets' ) );
	}

	public static function labels() {
		return array(
			'exterior' => __( 'Outside photo', 'cec' ),
			'interior' => __( 'Inside photo', 'cec' ),
		);
	}

	/** Attachment id of one photo, or 0. */
	public static function id( $term_id, $which ) {
		$id = (int) get_term_meta( (int) $term_id, 'cec_guide_photo_' . $which, true );
		return ( $id && wp_attachment_is_image( $id ) ) ? $id : 0;
	}

	/** Image URL in a size, or ''. */
	public static function url( $term_id, $which, $size = 'large' ) {
		$id = self::id( $term_id, $which );
		if ( ! $id ) {
			return '';
		}
		$src = wp_get_attachment_image_src( $id, $size );
		return $src ? (string) $src[0] : '';
	}

	/** Both photos for the guide data: ids, urls and source pages. */
	public static function data( $term_id ) {
		$out = array();
		foreach ( self::WHICH as $w ) {
			$out[ $w ] = array(
				'id'     => self::id( $term_id, $w ),
				'url'    => self::url( $term_id, $w, 'large' ),
				'source' => (string) get_term_meta( (int) $term_id, 'cec_guide_photo_' . $w . '_source', true ),
			);
		}
		return $out;
	}

	/**
	 * Sets a photo from an attachment id (0 removes it). Source must be
	 * https or empty.
	 *
	 * @return true|WP_Error
	 */
	public static function set( $term_id, $which, $attachment_id, $source = null ) {
		if ( ! in_array( $which, self::WHICH, true ) ) {
			return new WP_Error( 'cec_photo_which', __( 'Photo must be exterior or interior.', 'cec' ) );
		}
		$attachment_id = (int) $attachment_id;
		if ( $attachment_id && ! wp_attachment_is_image( $attachment_id ) ) {
			return new WP_Error( 'cec_photo_not_image', __( 'That media item is not an image.', 'cec' ) );
		}
		if ( null !== $source && '' !== $source && ! preg_match( '#^https://#i', (string) $source ) ) {
			return new WP_Error( 'cec_photo_source', __( 'The photo source must be an https:// link.', 'cec' ) );
		}
		update_term_meta( (int) $term_id, 'cec_guide_photo_' . $which, $attachment_id ? (string) $attachment_id : '' );
		if ( null !== $source ) {
			update_term_meta( (int) $term_id, 'cec_guide_photo_' . $which . '_source', esc_url_raw( (string) $source, array( 'https' ) ) );
		}
		return true;
	}

	/**
	 * Copies an https image into the media library and sets it as a
	 * venue photo. An empty URL removes the photo.
	 *
	 * @return true|WP_Error
	 */
	public static function set_from_url( $term_id, $which, $url, $source = '' ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return self::set( $term_id, $which, 0, '' );
		}
		if ( ! preg_match( '#^https://[^\s]+$#i', $url ) ) { // download_url() also refuses local and private addresses.
			return new WP_Error( 'cec_photo_url', __( 'The photo must be an https:// image link.', 'cec' ) );
		}
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$term = get_term( (int) $term_id, 'cec_venue' );
		$name = ( $term && ! is_wp_error( $term ) ) ? $term->name : 'Venue';
		/* translators: 1: venue name, 2: outside/inside */
		$desc = sprintf( __( '%1$s (%2$s)', 'cec' ), $name, 'exterior' === $which ? __( 'outside', 'cec' ) : __( 'inside', 'cec' ) );
		$id   = media_sideload_image( $url, 0, $desc, 'id' );
		if ( is_wp_error( $id ) ) {
			CEC_Guide_Log::add( 'error', $name, sprintf( 'Could not copy the %s photo from %s: %s', $which, $url, $id->get_error_message() ) );
			return new WP_Error( 'cec_photo_copy', sprintf( /* translators: %s: error */ __( 'Could not copy the photo: %s', 'cec' ), $id->get_error_message() ) );
		}
		update_post_meta( (int) $id, '_wp_attachment_image_alt', $desc );
		$ok = self::set( $term_id, $which, (int) $id, '' !== (string) $source ? (string) $source : $url );
		if ( is_wp_error( $ok ) ) {
			CEC_Guide_Log::add( 'error', $name, $ok->get_error_message() );
			return $ok;
		}
		CEC_Guide_Log::add( 'info', $name, sprintf( 'Saved the %s photo (media #%d) from %s.', $which, $id, $url ) );
		return true;
	}

	/* ------------------------------------------------------------------
	 * wp-admin
	 * ---------------------------------------------------------------- */

	public static function admin_assets( $hook ) {
		if ( 'term.php' !== $hook || ! isset( $_GET['taxonomy'] ) || 'cec_venue' !== $_GET['taxonomy'] ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		wp_enqueue_media();
		wp_enqueue_script( 'cec-venue-photos-admin', CEC_URL . 'assets/js/venue-photos-admin.js', array( 'jquery' ), CEC_VERSION, true );
		wp_localize_script(
			'cec-venue-photos-admin',
			'cecVenuePhotos',
			array(
				'title'  => __( 'Choose a photo the bar posted itself', 'cec' ),
				'button' => __( 'Use this photo', 'cec' ),
			)
		);
	}

	public static function edit_fields( $term ) {
		wp_nonce_field( 'cec_venue_photos', 'cec_venue_photos_nonce' );
		foreach ( self::labels() as $w => $label ) {
			$id  = self::id( $term->term_id, $w );
			$src = (string) get_term_meta( $term->term_id, 'cec_guide_photo_' . $w . '_source', true );
			?>
			<tr class="form-field cec-venue-photo" data-which="<?php echo esc_attr( $w ); ?>">
				<th scope="row"><?php echo esc_html( $label ); ?></th>
				<td>
					<div class="cec-venue-photo-preview"><?php echo $id ? wp_get_attachment_image( $id, 'medium' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
					<input type="hidden" name="cec_guide_photo_<?php echo esc_attr( $w ); ?>" value="<?php echo esc_attr( $id ? $id : '' ); ?>">
					<button type="button" class="button cec-venue-photo-pick"><?php esc_html_e( 'Choose photo', 'cec' ); ?></button>
					<button type="button" class="button-link cec-venue-photo-remove"<?php echo $id ? '' : ' hidden'; ?>><?php esc_html_e( 'Remove', 'cec' ); ?></button>
					<p><label><?php esc_html_e( 'Where the bar posted it (link):', 'cec' ); ?>
					<input type="url" name="cec_guide_photo_<?php echo esc_attr( $w ); ?>_source" value="<?php echo esc_attr( $src ); ?>" placeholder="https://"></label></p>
					<p class="description"><?php echo 'exterior' === $w ? esc_html__( 'Shown on the bar\'s card in the guide. Only photos the bar posted itself, no stock photos.', 'cec' ) : esc_html__( 'Shown in the details card when someone picks this bar. Only photos the bar posted itself.', 'cec' ); ?></p>
				</td>
			</tr>
			<?php
		}
	}

	public static function save_fields( $term_id ) {
		if ( ! isset( $_POST['cec_venue_photos_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['cec_venue_photos_nonce'] ), 'cec_venue_photos' ) || ! current_user_can( 'manage_categories' ) ) {
			return;
		}
		foreach ( self::WHICH as $w ) {
			$id  = isset( $_POST[ 'cec_guide_photo_' . $w ] ) ? absint( $_POST[ 'cec_guide_photo_' . $w ] ) : 0;
			$src = isset( $_POST[ 'cec_guide_photo_' . $w . '_source' ] ) ? esc_url_raw( wp_unslash( $_POST[ 'cec_guide_photo_' . $w . '_source' ] ), array( 'https' ) ) : '';
			$ok  = self::set( $term_id, $w, $id, $src );
			if ( is_wp_error( $ok ) ) {
				CEC_Guide_Log::add( 'error', (string) get_term_field( 'name', $term_id, 'cec_venue' ), $ok->get_error_message() );
			}
		}
	}
}
