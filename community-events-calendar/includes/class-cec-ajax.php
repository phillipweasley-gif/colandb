<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEC_Ajax {

	public static function calendar_month() {
		// A host-level page cache doesn't know to skip admin-ajax.php calls
		// unless told to; these headers stop a cached response here from
		// serving a stale calendar to everyone until the cache expires.
		nocache_headers();
		check_ajax_referer( 'cec_frontend', 'nonce' );
		$month = isset( $_POST['month'] ) ? absint( $_POST['month'] ) : (int) date_i18n( 'n' );
		$year  = isset( $_POST['year'] ) ? absint( $_POST['year'] ) : (int) date_i18n( 'Y' );
		$location = CEC_Locations::filter_from( $_POST );
		wp_send_json_success( array( 'html' => CEC_Shortcodes::render_month_html( $month, $year, 0, $location ) ) );
	}

	/**
	 * Phone week view navigation (1.57.0): one week, by its first day.
	 */
	public static function calendar_week() {
		nocache_headers();
		check_ajax_referer( 'cec_frontend', 'nonce' );
		$week = CEC_Phone_Week::clean_date( isset( $_POST['week'] ) ? sanitize_text_field( wp_unslash( $_POST['week'] ) ) : '' );
		$start = CEC_Phone_Week::week_start( '' !== $week ? $week : date_i18n( 'Y-m-d' ) );
		$location = CEC_Locations::filter_from( $_POST );
		wp_send_json_success(
			array(
				'week' => $start,
				'html' => CEC_Phone_Week::render( $start, $location ),
			)
		);
	}

	public static function filter_events() {
		nocache_headers();
		check_ajax_referer( 'cec_frontend', 'nonce' );

		$filters = array(
			'cec_event_type'  => isset( $_POST['cec_event_type'] ) ? sanitize_title( wp_unslash( $_POST['cec_event_type'] ) ) : '',
			'cec_venue'       => isset( $_POST['cec_venue'] ) ? sanitize_title( wp_unslash( $_POST['cec_venue'] ) ) : '',
			'cec_date_range'  => isset( $_POST['cec_date_range'] ) ? sanitize_key( wp_unslash( $_POST['cec_date_range'] ) ) : 'all_upcoming',
			'cec_sort'        => isset( $_POST['cec_sort'] ) ? sanitize_text_field( wp_unslash( $_POST['cec_sort'] ) ) : 'date_asc',
		);
		$view  = isset( $_POST['view'] ) && 'list' === $_POST['view'] ? 'list' : 'grid';
		$count = isset( $_POST['count'] ) ? absint( $_POST['count'] ) : 12;

		wp_send_json_success( array( 'html' => CEC_Shortcodes::render_events_html( $filters, $view, $count ) ) );
	}
}
