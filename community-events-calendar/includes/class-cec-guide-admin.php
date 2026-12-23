<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Events → Bar Guide (1.60.0): which places are listed and which still
 * need an outside or inside photo, and the guide's error log
 * (CEC_Guide_Log). Administrators only.
 */
class CEC_Guide_Admin {

	const SLUG = 'cec-bar-guide';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 21 );
		add_action( 'admin_post_cec_guide_admin', array( __CLASS__, 'handle' ) );
	}

	public static function menu() {
		add_submenu_page(
			'edit.php?post_type=cec_event',
			__( 'Bar Guide', 'cec' ),
			__( 'Bar Guide', 'cec' ),
			'manage_options',
			self::SLUG,
			array( __CLASS__, 'render' )
		);
	}

	public static function url() {
		return add_query_arg( array( 'post_type' => 'cec_event', 'page' => self::SLUG ), admin_url( 'edit.php' ) );
	}

	public static function handle() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'cec' ), 403 );
		}
		check_admin_referer( 'cec_guide_admin' );
		$do = isset( $_POST['cec_do'] ) ? sanitize_key( $_POST['cec_do'] ) : '';
		if ( 'clear_log' === $do ) {
			CEC_Guide_Log::clear();
		}
		/**
		 * Lets other parts of the guide (e.g. reviews) handle their own
		 * buttons on this screen.
		 */
		do_action( 'cec_guide_admin_handle', $do );
		wp_safe_redirect( self::url() );
		exit;
	}

	public static function button( $do, $label, $class = 'button' ) {
		$h  = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline">';
		$h .= wp_nonce_field( 'cec_guide_admin', '_wpnonce', true, false );
		$h .= '<input type="hidden" name="action" value="cec_guide_admin"><input type="hidden" name="cec_do" value="' . esc_attr( $do ) . '">';
		$h .= '<button type="submit" class="' . esc_attr( $class ) . '">' . esc_html( $label ) . '</button></form> ';
		return $h;
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		echo '<div class="wrap"><h1>' . esc_html__( 'Bar Guide', 'cec' ) . '</h1>';
		echo '<p>' . esc_html__( 'Places ticked "Show this place in the bar and venue guide" on their venue screen. Photos must be ones the bar posted itself.', 'cec' ) . '</p>';

		$venues = CEC_Venue_Guide::listed();
		if ( ! $venues ) {
			echo '<p>' . esc_html__( 'No places listed yet.', 'cec' ) . '</p>';
		} else {
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Place', 'cec' ) . '</th><th>' . esc_html__( 'City', 'cec' ) . '</th><th>' . esc_html__( 'Outside photo', 'cec' ) . '</th><th>' . esc_html__( 'Inside photo', 'cec' ) . '</th></tr></thead><tbody>';
			foreach ( $venues as $v ) {
				$edit = get_edit_term_link( $v['id'], 'cec_venue', 'cec_event' );
				echo '<tr><td><a href="' . esc_url( (string) $edit ) . '">' . esc_html( $v['name'] ) . '</a></td><td>' . esc_html( $v['city'] ) . '</td>';
				foreach ( CEC_Venue_Photos::WHICH as $w ) {
					echo '<td>' . ( $v['photos'][ $w ]['id'] ? '&#10003;' : '<span style="color:#996800">' . esc_html__( 'missing', 'cec' ) . '</span>' ) . '</td>';
				}
				echo '</tr>';
			}
			echo '</tbody></table>';
		}

		/** Extra sections (e.g. reviews settings). */
		do_action( 'cec_guide_admin_sections' );

		echo '<h2>' . esc_html__( 'Log', 'cec' ) . '</h2>';
		$log = CEC_Guide_Log::rows();
		if ( ! $log ) {
			echo '<p>' . esc_html__( 'Nothing logged yet.', 'cec' ) . '</p>';
		} else {
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Time', 'cec' ) . '</th><th>' . esc_html__( 'Level', 'cec' ) . '</th><th>' . esc_html__( 'Place', 'cec' ) . '</th><th>' . esc_html__( 'What happened', 'cec' ) . '</th></tr></thead><tbody>';
			foreach ( array_slice( $log, 0, 100 ) as $l ) {
				$style = 'error' === $l['level'] ? ' style="color:#b32d2e"' : ( 'warning' === $l['level'] ? ' style="color:#996800"' : '' );
				echo '<tr><td>' . esc_html( $l['time'] ) . '</td><td' . $style . '>' . esc_html( $l['level'] ) . '</td><td>' . esc_html( $l['place'] ) . '</td><td>' . esc_html( $l['message'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput -- $style is fixed text.
			}
			echo '</tbody></table><p>' . self::button( 'clear_log', __( 'Clear the log', 'cec' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</div>';
	}
}
