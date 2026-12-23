<?php
/**
 * Publish quietly (1.61.0): an event marked this way goes live without the
 * "New event" email to subscribers. For corrections and catch-up entries
 * (owner, 2026-12-23: "Is there a way to publish them without people
 * getting email notifications since this is a correction? … We need a way
 * to do that"). Normal events still send their email.
 *
 * Set it with the "Don't email subscribers" box on the event edit screen,
 * or the intake field `cec_announce: false`. Stored as `_cec_no_announce`.
 * Only the subscriber email is skipped; everything else about publishing
 * (series dates, audit log, calendar) is unchanged.
 *
 * @package CommunityEventsCalendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEC_Quiet_Publish {

	const META  = '_cec_no_announce';
	const FIELD = 'cec_no_announce';
	const NONCE = 'cec_quiet_publish';

	public static function init() {
		add_action( 'add_meta_boxes_cec_event', array( __CLASS__, 'add_box' ) );
		add_action( 'save_post_cec_event', array( __CLASS__, 'save_box' ), 10, 2 );
	}

	/**
	 * True when publishing this event must not email subscribers. Also
	 * reads the box as it is being submitted, because WordPress changes the
	 * status (and so fires the email) before save_post stores the box.
	 */
	public static function is_quiet( $post_id ) {
		$post_id = (int) $post_id;
		$posted  = self::posted_choice( $post_id );
		if ( null !== $posted ) {
			return $posted;
		}
		return '1' === (string) get_post_meta( $post_id, self::META, true );
	}

	public static function set( $post_id, $quiet ) {
		if ( $quiet ) {
			update_post_meta( (int) $post_id, self::META, '1' );
		} else {
			delete_post_meta( (int) $post_id, self::META );
		}
	}

	/** @return bool|null The box's value in this request, or null if it wasn't submitted. */
	private static function posted_choice( $post_id ) {
		if ( empty( $_POST['cec_quiet_publish_nonce'] ) || empty( $_POST['post_ID'] ) || (int) $_POST['post_ID'] !== $post_id ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return null;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['cec_quiet_publish_nonce'] ) ), self::NONCE . $post_id ) ) {
			return null;
		}
		return ! empty( $_POST[ self::FIELD ] );
	}

	public static function add_box() {
		add_meta_box( 'cec_quiet_publish', __( 'Subscriber email', 'cec' ), array( __CLASS__, 'render_box' ), 'cec_event', 'side', 'high' );
	}

	public static function render_box( $post ) {
		wp_nonce_field( self::NONCE . $post->ID, 'cec_quiet_publish_nonce' );
		$quiet = '1' === (string) get_post_meta( $post->ID, self::META, true );
		echo '<label><input type="checkbox" name="' . esc_attr( self::FIELD ) . '" value="1" ' . checked( $quiet, true, false ) . ' /> ';
		esc_html_e( "Don't email subscribers when this is published", 'cec' );
		echo '</label><p class="description">';
		esc_html_e( 'For corrections and catch-up entries. Leave it unticked for new events, so subscribers hear about them.', 'cec' );
		echo '</p>';
	}

	public static function save_box( $post_id, $post ) {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		$posted = self::posted_choice( (int) $post_id );
		if ( null === $posted || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		self::set( $post_id, $posted );
	}
}
