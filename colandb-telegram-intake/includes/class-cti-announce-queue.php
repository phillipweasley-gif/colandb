<?php
/**
 * The posted-once record for new events going to Telegram (0.5.0).
 *
 * When the calendar says a new event went live (cec_event_went_live,
 * Community Events Calendar 1.68.0), the event is queued once for each feed
 * that is on and that it fits. A row per feed and event (unique) is what
 * keeps an event from ever being posted twice, even if it is unpublished
 * and published again. An event published quietly (no subscriber email)
 * is still posted; only the event's own "Don't post to Telegram" box
 * (CTI_Announce_Event_Box) keeps it out.
 */
defined( 'ABSPATH' ) || exit;

final class CTI_Announce_Queue {

	const STATUS_LABELS = array(
		'queued'  => 'Waiting to post',
		'sent'    => 'Posted',
		'skipped' => 'Not posted',
		'failed'  => 'Failed',
	);

	public static function init() {
		add_action( 'cec_event_went_live', array( __CLASS__, 'on_went_live' ), 10, 2 );
	}

	public static function table() {
		return CTI_Install::table( 'announcements' );
	}

	public static function on_went_live( $event_id, $context = array() ) {
		$event_id = (int) $event_id;
		$feeds    = CTI_Announce_Config::active_feeds();
		if ( ! $event_id || ! $feeds || ! function_exists( 'cec_get_public_event' ) ) {
			return;
		}
		if ( CTI_Announce_Event_Box::is_off( $event_id ) ) {
			CTI_Log::add( 0, 0, 'announce_skip', sprintf( 'Event #%d is set to "Don\'t post this event to Telegram".', $event_id ) );
			return;
		}
		$event  = cec_get_public_event( $event_id );
		$queued = 0;
		foreach ( $feeds as $feed ) {
			if ( CTI_Announce_Match::fits( $event, $feed ) && self::add( $feed['key'], $event_id ) ) {
				$queued++;
			}
		}
		if ( $queued ) {
			CTI_Announce_Runner::kick();
		}
	}

	/** @return bool True when newly queued (false if this feed already had it). */
	public static function add( $feed_key, $event_id ) {
		global $wpdb;
		if ( self::row( $feed_key, $event_id ) ) {
			return false;
		}
		$suppress = $wpdb->suppress_errors( true );
		$ok       = $wpdb->insert(
			self::table(),
			array(
				'feed'      => $feed_key,
				'event_id'  => (int) $event_id,
				'status'    => 'queued',
				'reason'    => '',
				'queued_at' => current_time( 'mysql', true ),
			)
		);
		$wpdb->suppress_errors( $suppress );
		return (bool) $ok;
	}

	public static function row( $feed_key, $event_id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE feed = %s AND event_id = %d', $feed_key, (int) $event_id ), ARRAY_A );
	}

	/** Rows waiting for one feed, oldest first. */
	public static function queued( $feed_key ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table() . " WHERE feed = %s AND status = 'queued' ORDER BY id ASC LIMIT 100", $feed_key ), ARRAY_A );
	}

	/** Feed keys that have something waiting. */
	public static function queued_feeds() {
		global $wpdb;
		return $wpdb->get_col( 'SELECT DISTINCT feed FROM ' . self::table() . " WHERE status = 'queued'" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	public static function recent( $limit = 50 ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' ORDER BY id DESC LIMIT %d', (int) $limit ), ARRAY_A );
	}

	public static function update( $id, $fields ) {
		global $wpdb;
		$wpdb->update( self::table(), $fields, array( 'id' => (int) $id ) );
	}
}
