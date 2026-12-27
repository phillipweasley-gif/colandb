<?php
/**
 * Settings for posting new events to Telegram (0.5.0).
 *
 * Each "feed" is one place in Telegram (a group topic or a channel) and the
 * events that go there, chosen by place (owner, 2026-12-27: "We would want
 * a way to configure it to post just events for columbus to start", and
 * "a regional events option as well that excludes columbus but posts the
 * rest of ohio"). Stored in the cti_announce option:
 *
 *   wait   seconds to wait after the last newly published event before
 *          posting, so events published together go out as one post
 *   feeds  list of feeds:
 *     key       short id, never changes (the posted-once record uses it)
 *     label     name shown in wp-admin
 *     on        bool
 *     chat      chat id (-100…) or @username of the group or channel
 *     topic     topic number in a group with topics, 0 for none
 *     region    state the event must be in ('' = any)
 *     cities    the event's city must be one of these ([] = any)
 *     except    the event's city must not be one of these
 *
 * Online events have no place, so a feed with a state or cities never
 * gets them.
 */
defined( 'ABSPATH' ) || exit;

final class CTI_Announce_Config {

	const OPTION = 'cti_announce';

	/** COL&B Event Board (t.me/colandb_events), from Settings 2026-12-23. */
	const EVENT_BOARD = '-1005948263292';

	public static function defaults() {
		return array(
			'wait'  => 120,
			'feeds' => array(
				array( 'key' => 'columbus', 'label' => 'Columbus', 'on' => false, 'chat' => self::EVENT_BOARD, 'topic' => 0, 'region' => 'Ohio', 'cities' => array( 'Columbus' ), 'except' => array() ),
				array( 'key' => 'ohio', 'label' => 'Rest of Ohio', 'on' => false, 'chat' => self::EVENT_BOARD, 'topic' => 0, 'region' => 'Ohio', 'cities' => array(), 'except' => array( 'Columbus' ) ),
			),
		);
	}

	public static function all() {
		$saved = get_option( self::OPTION, null );
		if ( ! is_array( $saved ) ) {
			return self::defaults();
		}
		$all          = wp_parse_args( $saved, self::defaults() );
		$all['feeds'] = array_values( array_filter( array_map( array( __CLASS__, 'clean_feed' ), (array) $all['feeds'] ) ) );
		return $all;
	}

	public static function save( $all ) {
		update_option( self::OPTION, $all, false );
	}

	public static function wait() {
		return max( 0, min( 1800, (int) apply_filters( 'cti_announce_wait', (int) self::all()['wait'] ) ) );
	}

	/** @return array[] Every feed, on or off. */
	public static function feeds() {
		return self::all()['feeds'];
	}

	/** @return array[] Feeds that are on and have somewhere to post. */
	public static function active_feeds() {
		return array_values(
			array_filter(
				self::feeds(),
				static function ( $f ) {
					return $f['on'] && '' !== $f['chat'];
				}
			)
		);
	}

	public static function feed( $key ) {
		foreach ( self::feeds() as $f ) {
			if ( $f['key'] === $key ) {
				return $f;
			}
		}
		return null;
	}

	/** A feed with every field present and tidy, or null when it has no key. */
	public static function clean_feed( $f ) {
		if ( ! is_array( $f ) ) {
			return null;
		}
		$key = isset( $f['key'] ) ? sanitize_key( $f['key'] ) : '';
		if ( '' === $key ) {
			return null;
		}
		return array(
			'key'    => substr( $key, 0, 40 ),
			'label'  => isset( $f['label'] ) && '' !== trim( (string) $f['label'] ) ? sanitize_text_field( $f['label'] ) : $key,
			'on'     => ! empty( $f['on'] ),
			'chat'   => self::clean_chat( isset( $f['chat'] ) ? $f['chat'] : '' ),
			'topic'  => isset( $f['topic'] ) ? max( 0, (int) $f['topic'] ) : 0,
			'region' => isset( $f['region'] ) ? sanitize_text_field( $f['region'] ) : '',
			'cities' => self::clean_list( isset( $f['cities'] ) ? $f['cities'] : array() ),
			'except' => self::clean_list( isset( $f['except'] ) ? $f['except'] : array() ),
		);
	}

	/** "-1001234567890" or "@name"; '' when it is neither. */
	public static function clean_chat( $chat ) {
		$chat = trim( (string) $chat );
		if ( preg_match( '/^-?\d{5,20}$/', $chat ) ) {
			return $chat;
		}
		if ( preg_match( '#^(?:https?://)?(?:t\.me/|@)?([A-Za-z][A-Za-z0-9_]{3,31})$#', $chat, $m ) ) {
			return '@' . $m[1];
		}
		return '';
	}

	/** "Columbus, Bexley" or an array → a clean list of names. */
	public static function clean_list( $value ) {
		$items = is_array( $value ) ? $value : explode( ',', (string) $value );
		$out   = array();
		foreach ( $items as $item ) {
			$item = sanitize_text_field( $item );
			if ( '' !== $item && ! in_array( strtolower( $item ), array_map( 'strtolower', $out ), true ) ) {
				$out[] = $item;
			}
		}
		return $out;
	}

	/** A short description of what a feed takes, e.g. "Ohio, only Columbus". */
	public static function describe( $f ) {
		$parts = array( '' !== $f['region'] ? $f['region'] : 'Any state' );
		if ( $f['cities'] ) {
			$parts[] = 'only ' . implode( ', ', $f['cities'] );
		}
		if ( $f['except'] ) {
			$parts[] = 'not ' . implode( ', ', $f['except'] );
		}
		return implode( ', ', $parts );
	}
}
