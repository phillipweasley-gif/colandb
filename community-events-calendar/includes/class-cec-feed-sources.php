<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Calendar feeds (1.59.0): once a day, reads public .ics calendars that
 * other groups and venues publish (Stonewall Columbus, a club's Google
 * Calendar, ...) and puts their coming events into the review queue.
 *
 * - Never publishes: every event goes in pending through
 *   cec_intake_create_event(), so a person (or Claude, following the
 *   owner's rules) checks it before it goes public and emails anyone.
 * - Each event is remembered by its feed and UID (_cec_feed_key), so the
 *   next run doesn't add it again. A still-pending one is refreshed if the
 *   feed changed it; a reviewed one (published or rejected) is left alone.
 * - Skips an event the calendar already has from another route (same day,
 *   near-identical title, or the same link), and says so in the log.
 * - Only events from now to the feed's "days ahead" (default 60).
 *
 * Feeds and the log are on Events → Calendar Feeds (CEC_Feed_Sources_Admin).
 * Options: cec_feed_sources (list of feeds), cec_feed_log (last 300 lines).
 */
class CEC_Feed_Sources {

	const HOOK       = 'cec_feed_sources_daily';
	const OPTION     = 'cec_feed_sources';
	const LOG        = 'cec_feed_log';
	const LOG_MAX    = 300;
	const MAX_NEW    = 40;
	const MAX_BYTES  = 3145728;

	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'run_all' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
		add_filter( 'cec_audit_action_labels', array( __CLASS__, 'labels' ) );
	}

	public static function labels( $labels ) {
		$labels['event_feed_created'] = __( 'Added from a calendar feed', 'cec' );
		$labels['event_feed_updated'] = __( 'Updated from a calendar feed', 'cec' );
		return $labels;
	}

	public static function schedule() {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + 15 * MINUTE_IN_SECONDS, 'daily', self::HOOK );
		}
	}

	public static function unschedule() {
		wp_clear_scheduled_hook( self::HOOK );
	}

	/* ------------------------------------------------------------------
	 * Feeds
	 * ---------------------------------------------------------------- */

	/** @return array[] id, label, url, org_id, venue_term_id, days, active, last_run, last_result. */
	public static function all() {
		$rows = get_option( self::OPTION, array() );
		return is_array( $rows ) ? array_values( $rows ) : array();
	}

	public static function get( $id ) {
		foreach ( self::all() as $row ) {
			if ( $row['id'] === $id ) {
				return $row;
			}
		}
		return null;
	}

	/**
	 * @param array $f label, url (https), org_id, venue_term_id, days.
	 * @return string|WP_Error The new feed's id.
	 */
	public static function add( $f ) {
		$url = isset( $f['url'] ) ? trim( (string) $f['url'] ) : '';
		$url = preg_replace( '#^webcal://#i', 'https://', $url );
		if ( ! preg_match( '#^https://[^/\s]+\.[^/\s]+#i', $url ) || false === filter_var( $url, FILTER_VALIDATE_URL ) ) {
			return new WP_Error( 'cec_feed_url', __( 'The calendar link must be a public https:// (or webcal://) address.', 'cec' ) );
		}
		foreach ( self::all() as $row ) {
			if ( $row['url'] === $url ) {
				return new WP_Error( 'cec_feed_url', __( 'That calendar is already on the list.', 'cec' ) );
			}
		}
		$label = isset( $f['label'] ) ? trim( sanitize_text_field( (string) $f['label'] ) ) : '';
		$row   = array(
			'id'            => substr( md5( $url ), 0, 10 ),
			'label'         => '' !== $label ? $label : (string) wp_parse_url( $url, PHP_URL_HOST ),
			'url'           => esc_url_raw( $url, array( 'https' ) ),
			'org_id'        => isset( $f['org_id'] ) ? absint( $f['org_id'] ) : 0,
			'venue_term_id' => isset( $f['venue_term_id'] ) ? absint( $f['venue_term_id'] ) : 0,
			'days'          => isset( $f['days'] ) && (int) $f['days'] > 0 ? min( 365, (int) $f['days'] ) : 60,
			'active'        => true,
			'last_run'      => '',
			'last_result'   => '',
		);
		$rows   = self::all();
		$rows[] = $row;
		update_option( self::OPTION, $rows, false );
		return $row['id'];
	}

	public static function remove( $id ) {
		update_option( self::OPTION, array_values( array_filter( self::all(), function ( $r ) use ( $id ) {
			return $r['id'] !== $id;
		} ) ), false );
	}

	public static function set_active( $id, $active ) {
		self::patch( $id, array( 'active' => (bool) $active ) );
	}

	private static function patch( $id, $changes ) {
		$rows = self::all();
		foreach ( $rows as $i => $r ) {
			if ( $r['id'] === $id ) {
				$rows[ $i ] = array_merge( $r, $changes );
			}
		}
		update_option( self::OPTION, $rows, false );
	}

	/* ------------------------------------------------------------------
	 * Log (the plugin's own error log for this job, shown in wp-admin)
	 * ---------------------------------------------------------------- */

	public static function log( $level, $feed_label, $message ) {
		$log   = get_option( self::LOG, array() );
		$log   = is_array( $log ) ? $log : array();
		$log[] = array(
			'time'    => current_time( 'mysql' ),
			'level'   => in_array( $level, array( 'info', 'warning', 'error' ), true ) ? $level : 'info',
			'feed'    => (string) $feed_label,
			'message' => (string) $message,
		);
		if ( count( $log ) > self::LOG_MAX ) {
			$log = array_slice( $log, -self::LOG_MAX );
		}
		update_option( self::LOG, $log, false );
	}

	/** Newest first. */
	public static function log_rows() {
		$log = get_option( self::LOG, array() );
		return is_array( $log ) ? array_reverse( $log ) : array();
	}

	public static function clear_log() {
		update_option( self::LOG, array(), false );
	}

	/* ------------------------------------------------------------------
	 * Reading
	 * ---------------------------------------------------------------- */

	public static function run_all() {
		foreach ( self::all() as $row ) {
			if ( ! empty( $row['active'] ) ) {
				self::run( $row['id'] );
			}
		}
	}

	/**
	 * Reads one feed now.
	 *
	 * @return array{created:int,updated:int,skipped:int,duplicates:int,errors:int}|WP_Error
	 */
	public static function run( $id ) {
		$feed = self::get( $id );
		if ( ! $feed ) {
			return new WP_Error( 'cec_feed_missing', __( 'That calendar feed is not on the list.', 'cec' ) );
		}
		$res = array( 'created' => 0, 'updated' => 0, 'skipped' => 0, 'duplicates' => 0, 'errors' => 0 );

		$raw = self::fetch( $feed['url'] );
		if ( is_wp_error( $raw ) ) {
			self::log( 'error', $feed['label'], $raw->get_error_message() );
			self::finish( $feed, $res, $raw->get_error_message() );
			return $raw;
		}
		$parsed = CEC_Ics_Import::parse_events( $raw );
		foreach ( $parsed['errors'] as $e ) {
			self::log( 'warning', $feed['label'], $e );
		}

		$now   = current_time( 'Y-m-d\TH:i' );
		$until = gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' +' . (int) $feed['days'] . ' days' ) ) . 'T23:59';
		foreach ( self::expand( $feed, $parsed['events'], $now, $until ) as $ev ) {
			$start = $ev['start']->format( 'Y-m-d\TH:i' );
			if ( $start < $now || $start > $until ) {
				continue;
			}
			if ( $res['created'] >= self::MAX_NEW ) {
				self::log( 'warning', $feed['label'], sprintf( 'Stopped after %d new events; the rest come on the next run.', self::MAX_NEW ) );
				break;
			}
			$outcome = self::save( $feed, $ev );
			if ( is_wp_error( $outcome ) ) {
				$res['errors']++;
				self::log( 'error', $feed['label'], sprintf( '"%s" (%s): %s', $ev['title'], $start, $outcome->get_error_message() ) );
				continue;
			}
			$res[ $outcome ]++;
		}
		self::finish( $feed, $res, '' );
		self::log( 'info', $feed['label'], sprintf( 'Checked: %d added for review, %d updated, %d already there, %d look like events the calendar already has, %d errors.', $res['created'], $res['updated'], $res['skipped'], $res['duplicates'], $res['errors'] ) );
		return $res;
	}

	/**
	 * 1.61.0: a repeating entry (RRULE) becomes one event per date inside
	 * the window, leaving out dates the host cancelled (EXDATE) or changed
	 * (a separate entry with RECURRENCE-ID, which comes in on its own).
	 */
	private static function expand( $feed, $events, $now, $until ) {
		$changed = array();
		foreach ( $events as $ev ) {
			if ( ! empty( $ev['recurrence_id'] ) ) {
				$changed[ $ev['uid'] . '|' . $ev['recurrence_id'] ] = true;
			}
		}
		$tz   = wp_timezone();
		$from = new DateTime( str_replace( 'T', ' ', $now ), $tz );
		$to   = new DateTime( str_replace( 'T', ' ', $until ), $tz );
		$out  = array();
		foreach ( $events as $ev ) {
			if ( empty( $ev['rrule'] ) ) {
				$out[] = $ev;
				continue;
			}
			$dates = CEC_Ics_Rrule::occurrences( $ev, $from, $to );
			if ( is_wp_error( $dates ) ) {
				self::log( 'warning', $feed['label'], sprintf( '"%s": %s Only its first date was read.', $ev['title'], $dates->get_error_message() ) );
				$out[] = $ev;
				continue;
			}
			foreach ( $dates as $one ) {
				if ( ! isset( $changed[ $one['uid'] . '|' . $one['start']->format( 'Y-m-d\TH:i' ) ] ) ) {
					$out[] = $one;
				}
			}
		}
		usort(
			$out,
			static function ( $a, $b ) {
				return $a['start'] <=> $b['start'];
			}
		);
		return $out;
	}

	private static function finish( $feed, $res, $error ) {
		self::patch(
			$feed['id'],
			array(
				'last_run'    => current_time( 'mysql' ),
				'last_result' => '' !== $error ? $error : sprintf( '%d added, %d updated, %d duplicates, %d errors', $res['created'], $res['updated'], $res['duplicates'], $res['errors'] ),
			)
		);
	}

	/** @return string|WP_Error The .ics text. */
	private static function fetch( $url ) {
		$r = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 20,
				'redirection'         => 3,
				'limit_response_size' => self::MAX_BYTES,
				'headers'             => array( 'Accept' => 'text/calendar, */*;q=0.5' ),
			)
		);
		if ( is_wp_error( $r ) ) {
			/* translators: %s: the error */
			return new WP_Error( 'cec_feed_fetch', sprintf( __( 'Could not load the calendar: %s', 'cec' ), $r->get_error_message() ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $r );
		$body = (string) wp_remote_retrieve_body( $r );
		if ( 200 !== $code ) {
			/* translators: %d: HTTP status */
			return new WP_Error( 'cec_feed_fetch', sprintf( __( 'The calendar address answered with error %d.', 'cec' ), $code ) );
		}
		if ( false === stripos( $body, 'BEGIN:VCALENDAR' ) ) {
			return new WP_Error( 'cec_feed_fetch', __( 'That address did not return a calendar (.ics) file.', 'cec' ) );
		}
		return $body;
	}

	/** @return string|WP_Error 'created', 'updated', 'skipped' or 'duplicates'. */
	private static function save( $feed, $ev ) {
		$start = $ev['start']->format( 'Y-m-d\TH:i' );
		$end   = $ev['end'] ? $ev['end']->format( 'Y-m-d\TH:i' ) : '';
		$key   = $feed['id'] . '|' . ( '' !== $ev['uid'] ? $ev['uid'] : md5( strtolower( $ev['title'] ) . '|' . $start ) );
		// A repeating feed event shares one UID: keep one row per date.
		if ( ! empty( $ev['repeats'] ) || ! empty( $ev['recurrence_id'] ) || '' === $ev['uid'] ) {
			$key .= '|' . $start;
		}
		$key = substr( $key, 0, 250 );

		$fields = array(
			'cec_title'                => $ev['title'],
			'cec_start'                => $start,
			'cec_end'                  => $end > $start ? $end : '',
			'cec_description'          => wpautop( esc_html( $ev['description'] ) ),
			'cec_time_mode'            => $ev['all_day'] ? 'all_day' : 'exact',
			'cec_location_mode'        => '' !== trim( $ev['location'] ) || $feed['venue_term_id'] ? 'in_person' : 'not_posted',
			'cec_venue_custom_address' => $ev['location'],
		);
		if ( $ev['timezone'] && CEC_Event_Helper::is_valid_timezone( $ev['timezone'] ) ) {
			$fields['cec_timezone'] = $ev['timezone'];
		}
		if ( $ev['url'] && preg_match( '#^https?://#i', $ev['url'] ) ) {
			$fields['cec_more_info_url'] = $ev['url'];
		}
		if ( '' !== $ev['organizer'] ) {
			$fields['cec_host_org_name'] = $ev['organizer'];
		}
		if ( $feed['venue_term_id'] ) {
			$fields['venue_term_id'] = (int) $feed['venue_term_id'];
		}

		$existing = get_posts(
			array(
				'post_type'      => 'cec_event',
				'post_status'    => CEC_Intake_API::ALL_STATUSES,
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_key'       => '_cec_feed_key', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'     => $key, // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		if ( $existing ) {
			$id = (int) $existing[0];
			if ( ! in_array( get_post_status( $id ), CEC_Intake_API::EDITABLE_STATUSES, true ) ) {
				return 'skipped';
			}
			if ( get_post_meta( $id, '_cec_feed_hash', true ) === self::hash( $fields ) ) {
				return 'skipped';
			}
			$ok = CEC_Intake_API::update_event( $id, $fields );
			if ( is_wp_error( $ok ) ) {
				return $ok;
			}
			update_post_meta( $id, '_cec_feed_hash', self::hash( $fields ) );
			CEC_Audit_Log::log( $id, 'event_feed_updated', $feed['label'] );
			return 'updated';
		}

		$dup = self::duplicate_of( $ev['title'], $start, $ev['url'] );
		if ( $dup ) {
			self::log( 'info', $feed['label'], sprintf( 'Skipped "%s" (%s): the calendar already has it as event #%d.', $ev['title'], $start, $dup ) );
			return 'duplicates';
		}

		$notes = array(
			/* translators: 1: feed name, 2: feed address */
			sprintf( __( 'Added from the %1$s calendar feed (%2$s). Check the details and the venue before publishing.', 'cec' ), $feed['label'], $feed['url'] ),
		);
		if ( ! empty( $ev['repeats'] ) ) {
			$notes[] = __( 'This repeats in the source calendar; each date comes in on its own. Consider one repeating event instead.', 'cec' );
		}
		$id = CEC_Intake_API::create_event(
			array_merge(
				$fields,
				array(
					'source_url' => '' !== $ev['url'] && preg_match( '#^https?://#i', $ev['url'] ) ? $ev['url'] : $feed['url'],
					'notes'      => $notes,
					'author_id'  => self::author_id(),
				)
			)
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		update_post_meta( $id, '_cec_feed_key', $key );
		update_post_meta( $id, '_cec_feed_source', $feed['id'] );
		update_post_meta( $id, '_cec_feed_hash', self::hash( $fields ) );
		if ( $feed['org_id'] && term_exists( (int) $feed['org_id'], 'cec_partner_org' ) ) {
			wp_set_object_terms( $id, array( (int) $feed['org_id'] ), 'cec_partner_org', false );
		}
		CEC_Audit_Log::log( $id, 'event_feed_created', $feed['label'] );
		return 'created';
	}

	private static function hash( $fields ) {
		return md5( wp_json_encode( $fields ) );
	}

	/**
	 * An event already on the calendar (any status, not from a feed) on the
	 * same day with a near-identical title or the same link, else 0.
	 */
	public static function duplicate_of( $title, $start, $url = '' ) {
		$rows = CEC_Intake_API::candidates(
			array(
				'start' => substr( $start, 0, 10 ),
				'days'  => 0,
				'urls'  => $url ? array( $url ) : array(),
			)
		);
		$want = self::norm_title( $title );
		foreach ( $rows as $row ) {
			if ( get_post_meta( $row['id'], '_cec_feed_key', true ) ) {
				continue;
			}
			if ( $url && in_array( $url, $row['source_urls'], true ) ) {
				return (int) $row['id'];
			}
			if ( substr( (string) $row['cec_start'], 0, 10 ) !== substr( $start, 0, 10 ) ) {
				continue;
			}
			$have = self::norm_title( $row['cec_title'] );
			similar_text( $want, $have, $pct );
			if ( $want === $have || $pct >= 80 || ( strlen( $want ) > 8 && ( false !== strpos( $have, $want ) || false !== strpos( $want, $have ) ) ) ) {
				return (int) $row['id'];
			}
		}
		return 0;
	}

	private static function norm_title( $t ) {
		$t = strtolower( remove_accents( html_entity_decode( (string) $t, ENT_QUOTES, 'UTF-8' ) ) );
		return trim( preg_replace( '/[^a-z0-9]+/', ' ', $t ) );
	}

	/** The admin who last saved the feeds, else the first administrator. */
	private static function author_id() {
		$id = (int) get_option( 'cec_feed_author', 0 );
		if ( $id && user_can( $id, 'manage_options' ) ) {
			return $id;
		}
		$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID', 'orderby' => 'ID' ) );
		return $admins ? (int) $admins[0] : 0;
	}
}
