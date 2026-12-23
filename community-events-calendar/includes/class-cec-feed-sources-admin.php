<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Events → Calendar Feeds (1.59.0): the wp-admin screen for
 * CEC_Feed_Sources. Add or remove a public calendar link, pause it, check
 * one or all now, and read the log of what each check did or why it
 * failed. Administrators only.
 */
class CEC_Feed_Sources_Admin {

	const SLUG = 'cec-calendar-feeds';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
		add_action( 'admin_post_cec_feed_sources', array( __CLASS__, 'handle' ) );
	}

	public static function menu() {
		add_submenu_page(
			'edit.php?post_type=cec_event',
			__( 'Calendar Feeds', 'cec' ),
			__( 'Calendar Feeds', 'cec' ),
			'manage_options',
			self::SLUG,
			array( __CLASS__, 'render' )
		);
	}

	private static function url( $args = array() ) {
		return add_query_arg( array_merge( array( 'post_type' => 'cec_event', 'page' => self::SLUG ), $args ), admin_url( 'edit.php' ) );
	}

	public static function handle() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'cec' ), 403 );
		}
		check_admin_referer( 'cec_feed_sources' );
		$do  = isset( $_POST['cec_do'] ) ? sanitize_key( $_POST['cec_do'] ) : '';
		$id  = isset( $_POST['cec_feed'] ) ? sanitize_key( $_POST['cec_feed'] ) : '';
		$msg = 'saved';
		update_option( 'cec_feed_author', get_current_user_id(), false );
		switch ( $do ) {
			case 'add':
				$r = CEC_Feed_Sources::add(
					array(
						'label'         => isset( $_POST['cec_label'] ) ? sanitize_text_field( wp_unslash( $_POST['cec_label'] ) ) : '',
						'url'           => isset( $_POST['cec_url'] ) ? trim( wp_unslash( $_POST['cec_url'] ) ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- checked in add().
						'org_id'        => isset( $_POST['cec_org'] ) ? absint( $_POST['cec_org'] ) : 0,
						'venue_term_id' => isset( $_POST['cec_venue'] ) ? absint( $_POST['cec_venue'] ) : 0,
						'days'          => isset( $_POST['cec_days'] ) ? absint( $_POST['cec_days'] ) : 60,
					)
				);
				$msg = is_wp_error( $r ) ? 'error:' . $r->get_error_message() : 'added';
				break;
			case 'remove':
				CEC_Feed_Sources::remove( $id );
				$msg = 'removed';
				break;
			case 'pause':
			case 'resume':
				CEC_Feed_Sources::set_active( $id, 'resume' === $do );
				break;
			case 'run':
				$r   = CEC_Feed_Sources::run( $id );
				$msg = is_wp_error( $r ) ? 'error:' . $r->get_error_message() : 'checked';
				break;
			case 'run_all':
				CEC_Feed_Sources::run_all();
				$msg = 'checked';
				break;
			case 'clear_log':
				CEC_Feed_Sources::clear_log();
				break;
		}
		set_transient( 'cec_feed_msg_' . get_current_user_id(), $msg, 60 );
		wp_safe_redirect( self::url() );
		exit;
	}

	private static function button( $do, $label, $feed_id = '', $class = 'button' ) {
		$h  = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline">';
		$h .= wp_nonce_field( 'cec_feed_sources', '_wpnonce', true, false );
		$h .= '<input type="hidden" name="action" value="cec_feed_sources"><input type="hidden" name="cec_do" value="' . esc_attr( $do ) . '">';
		$h .= '<input type="hidden" name="cec_feed" value="' . esc_attr( $feed_id ) . '">';
		$h .= '<button type="submit" class="' . esc_attr( $class ) . '">' . esc_html( $label ) . '</button></form> ';
		return $h;
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$msg = get_transient( 'cec_feed_msg_' . get_current_user_id() );
		delete_transient( 'cec_feed_msg_' . get_current_user_id() );
		$orgs   = get_terms( array( 'taxonomy' => 'cec_partner_org', 'hide_empty' => false ) );
		$venues = get_terms( array( 'taxonomy' => 'cec_venue', 'hide_empty' => false ) );
		$feeds  = CEC_Feed_Sources::all();
		echo '<div class="wrap"><h1>' . esc_html__( 'Calendar Feeds', 'cec' ) . '</h1>';
		echo '<p>' . esc_html__( 'Public calendars (.ics or webcal links) that groups and venues publish. Once a day their coming events are added to the review queue as pending. Nothing here publishes an event or emails anyone.', 'cec' ) . '</p>';
		if ( $msg ) {
			$is_error = 0 === strpos( $msg, 'error:' );
			$text     = $is_error ? substr( $msg, 6 ) : array(
				'added'   => __( 'Calendar added. It is checked once a day, or press Check now.', 'cec' ),
				'removed' => __( 'Calendar removed. Events it already added stay where they are.', 'cec' ),
				'checked' => __( 'Checked. See the log below.', 'cec' ),
				'saved'   => __( 'Saved.', 'cec' ),
			)[ $msg ] ?? __( 'Saved.', 'cec' );
			echo '<div class="notice ' . ( $is_error ? 'notice-error' : 'notice-success' ) . ' is-dismissible"><p>' . esc_html( $text ) . '</p></div>';
		}

		echo '<h2>' . esc_html__( 'Calendars', 'cec' ) . '</h2>';
		if ( $feeds ) {
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Name', 'cec' ) . '</th><th>' . esc_html__( 'Link', 'cec' ) . '</th><th>' . esc_html__( 'Days ahead', 'cec' ) . '</th><th>' . esc_html__( 'Last check', 'cec' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( $feeds as $f ) {
				echo '<tr><td><strong>' . esc_html( $f['label'] ) . '</strong>' . ( empty( $f['active'] ) ? ' <em>(' . esc_html__( 'paused', 'cec' ) . ')</em>' : '' ) . '</td>';
				echo '<td style="word-break:break-all">' . esc_html( $f['url'] ) . '</td><td>' . (int) $f['days'] . '</td>';
				echo '<td>' . esc_html( $f['last_run'] ? $f['last_run'] . ': ' . $f['last_result'] : __( 'Not yet', 'cec' ) ) . '</td><td>';
				echo self::button( 'run', __( 'Check now', 'cec' ), $f['id'] ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside.
				echo self::button( empty( $f['active'] ) ? 'resume' : 'pause', empty( $f['active'] ) ? __( 'Resume', 'cec' ) : __( 'Pause', 'cec' ), $f['id'] ); // phpcs:ignore
				echo self::button( 'remove', __( 'Remove', 'cec' ), $f['id'], 'button-link-delete button' ); // phpcs:ignore
				echo '</td></tr>';
			}
			echo '</tbody></table><p>' . self::button( 'run_all', __( 'Check all now', 'cec' ), '', 'button button-primary' ) . '</p>'; // phpcs:ignore
		} else {
			echo '<p>' . esc_html__( 'No calendars yet.', 'cec' ) . '</p>';
		}

		echo '<h2>' . esc_html__( 'Add a calendar', 'cec' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'cec_feed_sources' );
		echo '<input type="hidden" name="action" value="cec_feed_sources"><input type="hidden" name="cec_do" value="add"><table class="form-table">';
		echo '<tr><th><label for="cec_label">' . esc_html__( 'Name', 'cec' ) . '</label></th><td><input class="regular-text" id="cec_label" name="cec_label" placeholder="Stonewall Columbus"></td></tr>';
		echo '<tr><th><label for="cec_url">' . esc_html__( 'Calendar link (.ics)', 'cec' ) . '</label></th><td><input class="large-text" id="cec_url" name="cec_url" required placeholder="https://"></td></tr>';
		echo '<tr><th><label for="cec_org">' . esc_html__( 'Organization (optional)', 'cec' ) . '</label></th><td><select id="cec_org" name="cec_org"><option value="0">' . esc_html__( '(none)', 'cec' ) . '</option>';
		foreach ( is_wp_error( $orgs ) ? array() : $orgs as $t ) {
			echo '<option value="' . (int) $t->term_id . '">' . esc_html( html_entity_decode( $t->name, ENT_QUOTES, 'UTF-8' ) ) . '</option>';
		}
		echo '</select><p class="description">' . esc_html__( 'Every event from this calendar is linked to this organization.', 'cec' ) . '</p></td></tr>';
		echo '<tr><th><label for="cec_venue">' . esc_html__( 'Venue (optional)', 'cec' ) . '</label></th><td><select id="cec_venue" name="cec_venue"><option value="0">' . esc_html__( '(use each event\'s own location)', 'cec' ) . '</option>';
		foreach ( is_wp_error( $venues ) ? array() : $venues as $t ) {
			echo '<option value="' . (int) $t->term_id . '">' . esc_html( html_entity_decode( $t->name, ENT_QUOTES, 'UTF-8' ) ) . '</option>';
		}
		echo '</select></td></tr>';
		echo '<tr><th><label for="cec_days">' . esc_html__( 'Days ahead', 'cec' ) . '</label></th><td><input type="number" min="1" max="365" id="cec_days" name="cec_days" value="60"></td></tr>';
		echo '</table>';
		submit_button( __( 'Add calendar', 'cec' ) );
		echo '</form>';

		echo '<h2>' . esc_html__( 'Log', 'cec' ) . '</h2>';
		$log = CEC_Feed_Sources::log_rows();
		if ( ! $log ) {
			echo '<p>' . esc_html__( 'Nothing logged yet.', 'cec' ) . '</p>';
		} else {
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Time', 'cec' ) . '</th><th>' . esc_html__( 'Level', 'cec' ) . '</th><th>' . esc_html__( 'Calendar', 'cec' ) . '</th><th>' . esc_html__( 'What happened', 'cec' ) . '</th></tr></thead><tbody>';
			foreach ( array_slice( $log, 0, 100 ) as $l ) {
				$style = 'error' === $l['level'] ? ' style="color:#b32d2e"' : ( 'warning' === $l['level'] ? ' style="color:#996800"' : '' );
				echo '<tr><td>' . esc_html( $l['time'] ) . '</td><td' . $style . '>' . esc_html( $l['level'] ) . '</td><td>' . esc_html( $l['feed'] ) . '</td><td>' . esc_html( $l['message'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput -- $style is fixed text.
			}
			echo '</tbody></table><p>' . self::button( 'clear_log', __( 'Clear the log', 'cec' ) ) . '</p>'; // phpcs:ignore
		}
		echo '</div>';
	}
}
