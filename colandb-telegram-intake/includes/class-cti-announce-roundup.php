<?php
/**
 * Posts the weekly roundup to each feed that is on and has "Weekly
 * roundup" ticked (0.7.0): at the day and time in Settings (Tuesday 9 AM
 * by default), the events starting in the next 7 days that fit the feed.
 * Owner, 2026-12-27, chose a weekly roundup for events already on the
 * calendar; new events keep getting their own post when published.
 *
 * Once per feed per week: the week each feed last got is kept in the
 * cti_roundup_state option. A roundup more than 12 hours late (the site
 * had no visits, or the plugin was installed mid-week) is not posted; the
 * next week's is. Telegram outages are retried every 15 minutes (4
 * tries); a permanent error emails the site admin. Everything is logged on
 * the "Post to Telegram" tab.
 */
defined( 'ABSPATH' ) || exit;

final class CTI_Announce_Roundup {

	const STATE      = 'cti_roundup_state';
	const NEXT       = 'cti_roundup_next'; // Autoloaded: the trigger reads it on every request.
	const LATE_LIMIT = 43200;              // 12 hours.
	const RETRY      = 900;
	const MAX_TRIES  = 4;

	public static function init() {
		// WP-Cron backup for the trigger (WP-Cron is off on colandb.com).
		add_action( CTI_Processor::HOOK, array( __CLASS__, 'run' ) );
		add_action( 'update_option_' . CTI_Announce_Config::OPTION, array( __CLASS__, 'reschedule' ) );
		add_action( 'add_option_' . CTI_Announce_Config::OPTION, array( __CLASS__, 'reschedule' ) );
	}

	/** True when the calendar can list a week's events (CEC 1.70.0). */
	public static function available() {
		return function_exists( 'cec_get_public_event_ids_between' ) && function_exists( 'cec_get_public_events' );
	}

	/** Feeds that get a roundup: on, with somewhere to post, roundup ticked. */
	public static function feeds() {
		return array_values(
			array_filter(
				CTI_Announce_Config::active_feeds(),
				static function ( $f ) {
					return $f['roundup'];
				}
			)
		);
	}

	/** The latest roundup time at or before $now (Unix time). */
	public static function slot( $now = null ) {
		$now  = null === $now ? time() : (int) $now;
		$all  = CTI_Announce_Config::all();
		$tz   = wp_timezone();
		$time = explode( ':', $all['roundup_time'] );
		$day  = ( new DateTimeImmutable( '@' . $now ) )->setTimezone( $tz );
		$back = ( (int) $day->format( 'w' ) - (int) $all['roundup_day'] + 7 ) % 7;
		$slot = $day->modify( '-' . $back . ' days' )->setTime( (int) $time[0], (int) $time[1] );
		if ( $slot->getTimestamp() > $now ) {
			$slot = $slot->modify( '-7 days' );
		}
		return $slot->getTimestamp();
	}

	/** The next roundup time after $now. */
	public static function next_slot( $now = null ) {
		$now  = null === $now ? time() : (int) $now;
		$slot = ( new DateTimeImmutable( '@' . self::slot( $now ) ) )->setTimezone( wp_timezone() )->modify( '+7 days' );
		return $slot->getTimestamp();
	}

	public static function state() {
		$state = get_option( self::STATE, array() );
		return is_array( $state ) ? $state : array();
	}

	private static function set_state( $key, $row ) {
		$state         = self::state();
		$state[ $key ] = $row;
		update_option( self::STATE, $state, false );
	}

	/** @return array[] Feeds whose roundup should go out now. */
	public static function due( $now = null ) {
		$now  = null === $now ? time() : (int) $now;
		$slot = self::slot( $now );
		if ( ! self::available() || $now - $slot > self::LATE_LIMIT ) {
			return array();
		}
		$state = self::state();
		$out   = array();
		foreach ( self::feeds() as $f ) {
			$s = isset( $state[ $f['key'] ] ) ? $state[ $f['key'] ] : array();
			if ( empty( $s['slot'] ) || (int) $s['slot'] !== $slot ) {
				$out[] = $f; // Not posted this week yet.
			} elseif ( 'retry' === $s['status'] && (int) $s['next'] <= $now ) {
				$out[] = $f;
			}
		}
		return $out;
	}

	/** When the trigger should next look (Unix time); stored for a cheap check. */
	public static function reschedule() {
		$now  = time();
		$next = self::next_slot( $now );
		if ( self::due( $now ) ) {
			$next = $now;
		} else {
			foreach ( self::state() as $s ) {
				if ( isset( $s['status'], $s['next'] ) && 'retry' === $s['status'] && (int) $s['next'] > $now ) {
					$next = min( $next, (int) $s['next'] );
				}
			}
		}
		update_option( self::NEXT, $next, true );
		return $next;
	}

	/** @return int Roundups posted. */
	public static function run() {
		if ( ! self::due() || ! CTI_Install::lock( 'roundup', 600 ) ) {
			return 0;
		}
		$posted = 0;
		try {
			wp_cache_delete( self::STATE, 'options' ); // Another request may have just posted.
			$now  = time();
			$slot = self::slot( $now );
			foreach ( self::due( $now ) as $feed ) {
				$posted += self::post_feed( $feed, $slot, $now ) ? 1 : 0;
			}
		} finally {
			CTI_Install::unlock( 'roundup' );
			self::reschedule();
		}
		return $posted;
	}

	/**
	 * The events for a feed's week: starting from $from (never earlier than
	 * now) until $to, fitting the feed, not cancelled, not kept off Telegram.
	 */
	public static function events( $feed, $from, $to ) {
		if ( ! self::available() ) {
			return array();
		}
		$out = array();
		foreach ( cec_get_public_events( cec_get_public_event_ids_between( $from, $to - 1 ) ) as $id => $e ) {
			if ( ( isset( $e['event_status'] ) && 'cancelled' === $e['event_status'] )
				|| CTI_Announce_Event_Box::is_off( (int) $id )
				|| ! CTI_Announce_Match::fits( $e, $feed ) ) {
				continue;
			}
			$out[] = $e;
		}
		usort(
			$out,
			static function ( $a, $b ) {
				return strcmp( (string) $a['start_raw'], (string) $b['start_raw'] );
			}
		);
		return $out;
	}

	private static function post_feed( $feed, $slot, $now ) {
		$state = self::state();
		$prev  = isset( $state[ $feed['key'] ] ) && (int) $state[ $feed['key'] ]['slot'] === $slot ? $state[ $feed['key'] ] : array();
		$tries = isset( $prev['tries'] ) ? (int) $prev['tries'] + 1 : 1;
		$done  = isset( $prev['parts_sent'] ) ? (int) $prev['parts_sent'] : 0;
		$to    = (int) ( new DateTimeImmutable( '@' . $slot ) )->setTimezone( wp_timezone() )->modify( '+7 days' )->setTime( 0, 0 )->getTimestamp();
		$events = self::events( $feed, max( $slot, $now ), $to );

		if ( ! $events ) {
			self::set_state( $feed['key'], array( 'slot' => $slot, 'status' => 'empty', 'at' => $now, 'count' => 0 ) );
			CTI_Log::add( 0, 0, 'announce_roundup_empty', sprintf( '%s: no events this week, so no roundup was posted.', $feed['key'] ) );
			return false;
		}

		$result = self::send( $feed, $events, max( $slot, $now ), $to, $done );
		if ( is_wp_error( $result['error'] ) ) {
			$msg   = $result['error']->get_error_message();
			$retry = 'cti_retry' === $result['error']->get_error_code() && $tries < self::MAX_TRIES;
			self::set_state(
				$feed['key'],
				array(
					'slot'       => $slot,
					'status'     => $retry ? 'retry' : 'failed',
					'at'         => $now,
					'tries'      => $tries,
					'next'       => $retry ? $now + self::RETRY : 0,
					'parts_sent' => $result['sent'],
					'reason'     => $msg,
					'count'      => count( $events ),
				)
			);
			CTI_Log::add( 0, 0, 'announce_roundup_failed', sprintf( '%s: weekly roundup not posted to %s. %s%s', $feed['key'], $feed['chat'], $msg, $retry ? ' Will try again in 15 minutes.' : '' ) );
			if ( ! $retry ) {
				CTI_Notify::roundup_failed( $feed, $msg );
			}
			return false;
		}
		self::set_state( $feed['key'], array( 'slot' => $slot, 'status' => 'sent', 'at' => $now, 'count' => count( $events ), 'messages' => $result['ids'] ) );
		CTI_Log::add( 0, 0, 'announce_roundup_sent', sprintf( '%s: weekly roundup of %d event(s) posted to %s%s (%d post(s), message %s)', $feed['key'], count( $events ), $feed['chat'], $feed['topic'] ? ' topic ' . $feed['topic'] : '', count( $result['ids'] ), implode( ', ', $result['ids'] ) ) );
		return true;
	}

	/**
	 * Sends a roundup's posts, skipping the first $skip (already sent before
	 * an outage).
	 *
	 * @return array [ 'sent' => posts sent in all, 'ids' => message ids, 'error' => WP_Error|null ].
	 */
	public static function send( $feed, $events, $from, $to, $skip = 0 ) {
		$ids  = array();
		$sent = $skip;
		foreach ( CTI_Announce_Roundup_Format::messages( $feed, $events, $from, $to ) as $i => $text ) {
			if ( $i < $skip ) {
				continue;
			}
			if ( $ids ) {
				sleep( (int) apply_filters( 'cti_announce_gap', 3 ) );
			}
			$r = CTI_Announce_Sender::send( $feed, array( 'text' => $text, 'photo' => '', 'preview_url' => '' ) );
			if ( is_wp_error( $r ) ) {
				return array( 'sent' => $sent, 'ids' => $ids, 'error' => $r );
			}
			$ids[] = isset( $r['message_id'] ) ? (int) $r['message_id'] : 0;
			$sent++;
		}
		return array( 'sent' => $sent, 'ids' => $ids, 'error' => null );
	}

	/** "Send a sample roundup": the next 7 days from now, not recorded. */
	public static function sample( $feed ) {
		$now    = time();
		$to     = (int) ( new DateTimeImmutable( '@' . $now ) )->setTimezone( wp_timezone() )->modify( '+7 days' )->setTime( 0, 0 )->getTimestamp();
		$events = self::events( $feed, $now, $to );
		if ( ! $events ) {
			return new WP_Error( 'cti_empty', 'No events in the next 7 days fit "' . $feed['label'] . '", so there is nothing to post.' );
		}
		$r = self::send( $feed, $events, $now, $to );
		if ( $r['ids'] ) {
			CTI_Announce_Roundup_Edit::remember( $feed['key'], $r['ids'] ); // 0.11.0: so it can be updated in place.
		}
		return is_wp_error( $r['error'] ) ? $r['error'] : array( 'count' => count( $events ), 'posts' => count( $r['ids'] ) );
	}

	/** "Tuesday at 9:00 am" for wp-admin. */
	public static function when_label() {
		$all = CTI_Announce_Config::all();
		$day = array( 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday' );
		return $day[ $all['roundup_day'] ] . ' at ' . date_i18n( 'g:i a', strtotime( '2000-01-01 ' . $all['roundup_time'] ) );
	}
}
