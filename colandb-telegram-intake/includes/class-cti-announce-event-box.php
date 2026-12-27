<?php
/**
 * A per-event "Don't post to Telegram" choice (0.5.0), on the event edit
 * screen, separate from the calendar's "Don't email subscribers" box: a
 * quiet publish (no email) is still posted to Telegram unless this is
 * ticked (coordinator review of PR 125: many events are added quietly, and
 * the owner's ask was to post "when a corresponding event is available
 * and added to the website").
 *
 * Stored as _cti_no_telegram ('1'). Also settable through the REST API as
 * the field "cti_no_telegram": true, by anyone who can edit the event. Read at publish time, and again just
 * before posting, so ticking it after publishing still stops the post.
 */
defined( 'ABSPATH' ) || exit;

final class CTI_Announce_Event_Box {

	const META  = '_cti_no_telegram';
	const FIELD = 'cti_no_telegram';
	const NONCE = 'cti_no_telegram';

	/** Choices sent in this REST request, by event ID (see rest_choice()). */
	private static $rest = array();

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_meta' ) );
		add_filter( 'rest_pre_insert_cec_event', array( __CLASS__, 'rest_choice' ), 10, 2 );
		add_action( 'add_meta_boxes_cec_event', array( __CLASS__, 'add_box' ) );
		add_action( 'save_post_cec_event', array( __CLASS__, 'save_box' ), 10, 2 );
	}

	/** The REST field (events don't expose custom fields, so not register_post_meta). */
	public static function register_meta() {
		register_rest_field(
			'cec_event',
			self::FIELD,
			array(
				'get_callback'    => static function ( $post ) {
					return '1' === (string) get_post_meta( (int) $post['id'], self::META, true );
				},
				'update_callback' => static function ( $value, $post ) {
					if ( ! current_user_can( 'edit_post', $post->ID ) ) {
						return new WP_Error( 'cti_forbidden', 'Not allowed.', array( 'status' => 403 ) );
					}
					if ( $value ) {
						update_post_meta( $post->ID, self::META, '1' );
					} else {
						delete_post_meta( $post->ID, self::META );
					}
					return true;
				},
				'schema'          => array(
					'description' => "Don't post this event to Telegram.",
					'type'        => 'boolean',
					'context'     => array( 'view', 'edit' ),
				),
			)
		);
	}

	/**
	 * True when this event must not be posted to Telegram. Reads the box as
	 * it is being submitted too, because WordPress publishes (and so queues
	 * the post) before save_post stores the box.
	 */
	public static function is_off( $post_id ) {
		$post_id = (int) $post_id;
		if ( isset( self::$rest[ $post_id ] ) ) {
			return self::$rest[ $post_id ];
		}
		$posted = self::posted_choice( $post_id );
		if ( null !== $posted ) {
			return $posted;
		}
		return '1' === (string) get_post_meta( $post_id, self::META, true );
	}

	/**
	 * The REST API publishes before it saves extra fields, so a request
	 * that sets the field and publishes at once is remembered here first.
	 * The field's update_callback still saves it afterwards.
	 */
	public static function rest_choice( $prepared, $request ) {
		$id = isset( $prepared->ID ) ? (int) $prepared->ID : 0;
		if ( $id && null !== $request->get_param( self::FIELD ) && current_user_can( 'edit_post', $id ) ) {
			self::$rest[ $id ] = rest_sanitize_boolean( $request->get_param( self::FIELD ) );
		}
		return $prepared;
	}

	/** @return bool|null The box's value in this request, or null if it wasn't submitted. */
	private static function posted_choice( $post_id ) {
		if ( empty( $_POST['cti_no_telegram_nonce'] ) || empty( $_POST['post_ID'] ) || (int) $_POST['post_ID'] !== $post_id ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return null;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['cti_no_telegram_nonce'] ) ), self::NONCE . $post_id ) ) {
			return null;
		}
		return ! empty( $_POST[ self::FIELD ] );
	}

	public static function add_box() {
		add_meta_box( 'cti_no_telegram', 'Telegram', array( __CLASS__, 'render_box' ), 'cec_event', 'side', 'high' );
	}

	public static function render_box( $post ) {
		wp_nonce_field( self::NONCE . $post->ID, 'cti_no_telegram_nonce' );
		$off = '1' === (string) get_post_meta( $post->ID, self::META, true );
		echo '<label><input type="checkbox" name="' . esc_attr( self::FIELD ) . '" value="1" ' . checked( $off, true, false ) . ' /> Don\'t post this event to Telegram</label>';
		echo '<p class="description">New events are posted to the Telegram feeds they fit when published (Events → Telegram Intake → Post to Telegram), even when subscribers aren\'t emailed.</p>';
	}

	public static function save_box( $post_id, $post ) {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		$posted = self::posted_choice( (int) $post_id );
		if ( null === $posted || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( $posted ) {
			update_post_meta( $post_id, self::META, '1' );
		} else {
			delete_post_meta( $post_id, self::META );
		}
	}
}
