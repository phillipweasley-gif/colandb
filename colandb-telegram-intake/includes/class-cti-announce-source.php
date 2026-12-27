<?php
/**
 * Keeps the bot from talking to itself where a channel is both read for
 * events and posted to (0.8.0). Owner, 2026-12-27, chose the CCP PAH
 * event channel (@ccpchannel, also on the intake's approved list) for
 * Columbus events.
 *
 * - is_own_post(): a Telegram message that is one of this site's own posts
 *   (an event post or a weekly roundup) is never read back in as a new
 *   event.
 * - came_from(): an event that was itself read from a post in a feed's
 *   channel is not posted back into that same channel; the host already
 *   announced it there. It still appears in the weekly roundup.
 */
defined( 'ABSPATH' ) || exit;

final class CTI_Announce_Source {

	/** True when a message's text is one of the posts this site makes. */
	public static function is_own_post( $msg ) {
		$text = isset( $msg['text'] ) ? (string) $msg['text'] : ( isset( $msg['caption'] ) ? (string) $msg['caption'] : '' );
		if ( '' === $text ) {
			return false;
		}
		$host   = wp_parse_url( home_url(), PHP_URL_HOST );
		$domain = $host ? preg_replace( '/^www\./', '', $host ) : '';
		if ( '' === $domain ) {
			return false;
		}
		return false !== strpos( $text, 'Full details on ' . $domain ) || false !== strpos( $text, 'Full calendar on ' . $domain );
	}

	/** True when the event was read from a post in the feed's own chat. */
	public static function came_from( $event_id, $feed ) {
		global $wpdb;
		$chats = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT DISTINCT p.chat_id FROM ' . CTI_Install::table( 'entries' ) . ' e JOIN ' . CTI_Install::table( 'posts' ) . ' p ON p.id = e.post_id WHERE e.event_id = %d', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				(int) $event_id
			)
		);
		if ( ! $chats ) {
			return false;
		}
		$feed_chat = self::chat_id( $feed['chat'] );
		return '' !== $feed_chat && in_array( $feed_chat, array_map( 'strval', $chats ), true );
	}

	/**
	 * A feed's chat as Telegram's number: "-100…" as is; "@name" asked of
	 * Telegram once a day. '' when it can't be found out.
	 */
	public static function chat_id( $chat ) {
		$chat = (string) $chat;
		if ( preg_match( '/^-?\d+$/', $chat ) ) {
			return $chat;
		}
		$key = 'cti_chat_id_' . md5( strtolower( $chat ) );
		$id  = get_transient( $key );
		if ( false !== $id ) {
			return (string) $id;
		}
		$r  = CTI_Telegram::call( 'getChat', array( 'chat_id' => $chat ) );
		$id = ( ! is_wp_error( $r ) && isset( $r['id'] ) ) ? (string) $r['id'] : '';
		set_transient( $key, $id, '' === $id ? 10 * MINUTE_IN_SECONDS : DAY_IN_SECONDS );
		return $id;
	}
}
