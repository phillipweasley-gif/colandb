<?php
/**
 * Posts queued new events to Telegram (0.5.0).
 *
 * A feed's queue is posted once nothing new has joined it for the wait
 * (Settings, 2 minutes by default), so events published together go out
 * as one post; a queue older than 15 minutes is posted anyway. Each event
 * is looked up again just before posting: one that was unpublished,
 * cancelled, is already over or no longer fits the feed is left out and
 * the reason recorded. A Telegram failure is retried later (5 tries);
 * every post and failure is in the log on the "Post to Telegram" tab.
 */
defined( 'ABSPATH' ) || exit;

final class CTI_Announce_Sender {

	const BACKOFF   = array( 300, 900, 3600, 10800 );
	const MAX_TRIES = 5;
	const MAX_HOLD  = 900; // Post a queue this old even if events keep arriving.

	public static function init() {
		// WP-Cron backup for the call the site makes to itself.
		add_action( CTI_Processor::HOOK, array( __CLASS__, 'run' ) );
	}

	/**
	 * Seconds until some queue is due: 0 = now, -1 = nothing waiting.
	 */
	public static function next_due_in() {
		$best = -1;
		foreach ( CTI_Announce_Queue::queued_feeds() as $key ) {
			$due  = self::due_in( CTI_Announce_Queue::queued( $key ) );
			$best = ( $best < 0 || $due < $best ) ? $due : $best;
		}
		return $best;
	}

	private static function due_in( $rows ) {
		$now    = time();
		$newest = 0;
		$oldest = PHP_INT_MAX;
		$retry  = 0;
		foreach ( $rows as $r ) {
			$t      = strtotime( $r['queued_at'] . ' UTC' );
			$newest = max( $newest, $t );
			$oldest = min( $oldest, $t );
			if ( $r['next_attempt'] ) {
				$retry = max( $retry, strtotime( $r['next_attempt'] . ' UTC' ) );
			}
		}
		$due = min( $newest + CTI_Announce_Config::wait(), $oldest + self::MAX_HOLD );
		return max( 0, max( $due, $retry ) - $now );
	}

	/** @return int Events posted. */
	public static function run() {
		if ( ! CTI_Install::lock( 'announce', 300 ) ) {
			return 0;
		}
		$posted = 0;
		try {
			foreach ( CTI_Announce_Queue::queued_feeds() as $key ) {
				$rows = CTI_Announce_Queue::queued( $key );
				if ( $rows && 0 === self::due_in( $rows ) ) {
					$posted += self::post_feed( $key, $rows );
				}
			}
		} finally {
			CTI_Install::unlock( 'announce' );
		}
		return $posted;
	}

	private static function post_feed( $key, $rows ) {
		$feed = CTI_Announce_Config::feed( $key );
		$ok   = array();
		foreach ( $rows as $r ) {
			$why = '';
			if ( ! $feed ) {
				$why = 'This feed was removed from Settings.';
			} elseif ( ! $feed['on'] || '' === $feed['chat'] ) {
				$why = 'This feed was turned off before it was posted.';
			} else {
				$event = function_exists( 'cec_get_public_event' ) ? cec_get_public_event( (int) $r['event_id'] ) : null;
				if ( ! $event ) {
					$why = 'The event is no longer published.';
				} elseif ( CTI_Announce_Event_Box::is_off( (int) $r['event_id'] ) ) {
					$why = 'The event was set to "Don\'t post this event to Telegram".';
				} elseif ( ! empty( $event['is_past'] ) ) {
					$why = 'The event is already over.';
				} elseif ( isset( $event['event_status'] ) && 'cancelled' === $event['event_status'] ) {
					$why = 'The event was cancelled.';
				} elseif ( ! CTI_Announce_Match::fits( $event, $feed ) ) {
					$why = 'The event no longer fits this feed (' . CTI_Announce_Match::why_not( $event, $feed ) . ').';
				}
			}
			if ( '' !== $why ) {
				CTI_Announce_Queue::update( $r['id'], array( 'status' => 'skipped', 'reason' => $why ) );
				CTI_Log::add( 0, 0, 'announce_skip', sprintf( '%s: event #%d not posted. %s', $key, (int) $r['event_id'], $why ) );
				continue;
			}
			$ok[ (int) $r['id'] ] = $event;
		}
		if ( ! $ok ) {
			return 0;
		}

		$first_id = 0;
		foreach ( CTI_Announce_Format::messages( $ok ) as $i => $message ) {
			$result = self::send( $feed, $message );
			if ( is_wp_error( $result ) ) {
				if ( $i > 0 ) {
					// Part of the list went out: don't repeat it on a retry.
					self::mark( array_keys( $ok ), 'failed', 'Only part of a long post went out: ' . $result->get_error_message(), $first_id );
					return count( $ok );
				}
				self::failure( $feed, $rows, array_keys( $ok ), $result );
				return 0;
			}
			if ( ! $first_id && isset( $result['message_id'] ) ) {
				$first_id = (int) $result['message_id'];
			}
		}
		self::mark( array_keys( $ok ), 'sent', '', $first_id );
		CTI_Log::add( 0, 0, 'announce_sent', sprintf( '%s: posted %d event(s) to %s%s (message %d): #%s', $key, count( $ok ), $feed['chat'], $feed['topic'] ? ' topic ' . $feed['topic'] : '', $first_id, implode( ', #', wp_list_pluck( $ok, 'id' ) ) ) );
		return count( $ok );
	}

	/** Sends one message to a feed's group topic or channel. */
	public static function send( $feed, $message ) {
		$params = array(
			'chat_id'    => $feed['chat'],
			'text'       => $message['text'],
			'parse_mode' => 'HTML',
		);
		if ( $feed['topic'] ) {
			$params['message_thread_id'] = (int) $feed['topic'];
		}
		$params['link_preview_options'] = '' !== $message['preview_url']
			? array( 'url' => $message['preview_url'], 'prefer_large_media' => true )
			: array( 'is_disabled' => true );
		return CTI_Telegram::call( 'sendMessage', $params );
	}

	private static function mark( $ids, $status, $reason, $message_id ) {
		foreach ( $ids as $id ) {
			CTI_Announce_Queue::update(
				$id,
				array(
					'status'       => $status,
					'reason'       => $reason,
					'message_id'   => (int) $message_id,
					'sent_at'      => current_time( 'mysql', true ),
					'next_attempt' => null,
				)
			);
		}
	}

	private static function failure( $feed, $rows, $ids, $error ) {
		$tries = 1;
		foreach ( $rows as $r ) {
			if ( in_array( (int) $r['id'], $ids, true ) ) {
				$tries = max( $tries, (int) $r['attempts'] + 1 );
			}
		}
		$retry = 'cti_retry' === $error->get_error_code() && $tries < self::MAX_TRIES;
		$msg   = $error->get_error_message();
		foreach ( $ids as $id ) {
			CTI_Announce_Queue::update(
				$id,
				$retry
					? array( 'attempts' => $tries, 'reason' => 'Try ' . $tries . ' failed: ' . $msg, 'next_attempt' => gmdate( 'Y-m-d H:i:s', time() + self::BACKOFF[ min( $tries - 1, count( self::BACKOFF ) - 1 ) ] ) )
					: array( 'attempts' => $tries, 'status' => 'failed', 'reason' => $msg, 'next_attempt' => null )
			);
		}
		CTI_Log::add( 0, 0, 'announce_failed', sprintf( '%s: %d event(s) not posted to %s%s. %s%s', $feed['key'], count( $ids ), $feed['chat'], $feed['topic'] ? ' topic ' . $feed['topic'] : '', $msg, $retry ? ' Will try again.' : '' ) );
		if ( ! $retry ) {
			CTI_Notify::announce_failed( $feed, count( $ids ), $msg );
		}
	}
}
