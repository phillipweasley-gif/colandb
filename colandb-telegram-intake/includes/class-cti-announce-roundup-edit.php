<?php
/**
 * Updating a roundup that is already in a channel (0.11.0): the bot
 * rewrites its own post in place with the feed's current events and
 * settings, instead of posting it again. Owner, 2026-12-27, after the
 * Columbus roundup was changed to date order: "Can you edit the post you
 * just made to reflect that?"
 *
 * Telegram lets a bot edit only its own messages, and only by their
 * message number, so "Send a sample roundup" now remembers the numbers of
 * the posts it made (per feed). A number can also be typed in: it is the
 * last part of the post's link (t.me/channel/123).
 */
defined( 'ABSPATH' ) || exit;

final class CTI_Announce_Roundup_Edit {

	/** Per feed: the last sample's message numbers and when it was sent. */
	const OPTION = 'cti_roundup_samples';

	/** Remembers the posts a sample made, so they can be updated later. */
	public static function remember( $feed_key, $ids ) {
		$all              = get_option( self::OPTION, array() );
		$all              = is_array( $all ) ? $all : array();
		$all[ $feed_key ] = array( 'ids' => array_values( array_filter( array_map( 'intval', (array) $ids ) ) ), 'at' => time() );
		update_option( self::OPTION, $all, false );
	}

	/** @return int[] The message numbers of the feed's last sample. */
	public static function last_sample( $feed_key ) {
		$all = get_option( self::OPTION, array() );
		return is_array( $all ) && isset( $all[ $feed_key ]['ids'] ) ? array_map( 'intval', (array) $all[ $feed_key ]['ids'] ) : array();
	}

	/** "123, 124" or "https://t.me/ccpchannel/123" → [123, 124]. */
	public static function parse_ids( $text ) {
		$ids = array();
		foreach ( preg_split( '/[\s,]+/', trim( (string) $text ) ) as $part ) {
			if ( preg_match( '#(\d+)/?$#', $part, $m ) && (int) $m[1] > 0 ) {
				$ids[] = (int) $m[1];
			}
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * Rewrites the given posts with the next 7 days' roundup, as "Send a
	 * sample roundup" would post it now. The number of posts must match,
	 * since a post can't be added or removed by editing.
	 *
	 * @return array|WP_Error { count, posts }
	 */
	public static function update( $feed, $ids ) {
		if ( ! $ids ) {
			return new WP_Error( 'cti_ids', 'No post to update: send a sample roundup first, or enter the post\'s number (the last part of its t.me link).' );
		}
		$now    = time();
		$to     = (int) ( new DateTimeImmutable( '@' . $now ) )->setTimezone( wp_timezone() )->modify( '+7 days' )->setTime( 0, 0 )->getTimestamp();
		$events = CTI_Announce_Roundup::events( $feed, $now, $to );
		if ( ! $events ) {
			return new WP_Error( 'cti_empty', 'No events in the next 7 days fit "' . $feed['label'] . '", so there is nothing to put in the post.' );
		}
		$texts = CTI_Announce_Roundup_Format::messages( $feed, $events, $now, $to );
		if ( count( $texts ) !== count( $ids ) ) {
			return new WP_Error( 'cti_count', sprintf( 'The roundup is now %d post(s) long but %d post(s) were given, so it can\'t be updated in place. Send a new sample instead.', count( $texts ), count( $ids ) ) );
		}
		foreach ( $texts as $i => $text ) {
			$r = CTI_Telegram::call(
				'editMessageText',
				array(
					'chat_id'              => $feed['chat'],
					'message_id'           => (int) $ids[ $i ],
					'text'                 => $text,
					'parse_mode'           => 'HTML',
					'link_preview_options' => array( 'is_disabled' => true ),
				)
			);
			// Telegram refuses an edit that changes nothing; that post is already right.
			if ( is_wp_error( $r ) && false === stripos( $r->get_error_message(), 'message is not modified' ) ) {
				return $r;
			}
		}
		return array( 'count' => count( $events ), 'posts' => count( $texts ) );
	}
}
