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
 *     roundup   bool, also post a weekly roundup of the coming week (0.7.0)
 *     link      calendar page the roundup links to ('' = the site's
 *               events calendar) (0.7.0)
 *     order     how the roundup lists events: 'city' (by city, then
 *               date) or 'date' (date order only) (0.10.0)
 *   roundup_day   weekday of the weekly roundup, 0 = Sunday … 6 = Saturday
 *   roundup_time  its time of day, "HH:MM" in the site's time zone
 *   support_text  a line at the end of every roundup pointing people to
 *                 support ('' = no line) (0.8.0)
 *   support_url   where that line links ('' = the site's mental health
 *                 support page)
 *
 * Online events have no place, so a feed with a state or cities never
 * gets them.
 */
defined( 'ABSPATH' ) || exit;

final class CTI_Announce_Config {

	const OPTION = 'cti_announce';

	/** COL&B Event Board (t.me/colandb_events), from Settings 2026-12-23. */
	const EVENT_BOARD = '-1005948263292';

	/** The roundup's support line (0.8.0); editable on the tab. */
	const SUPPORT_TEXT = 'Going through a hard time with your mental health, family or anything else? You are not alone.';

	public static function defaults() {
		return array(
			'wait'         => 120,
			// Owner, 2026-12-27, chose a weekly roundup; Tuesday 9 AM follows
			// the Tuesday event search and matches the weekly Instagram post.
			'roundup_day'  => 2,
			'roundup_time' => '09:00',
			// Owner, 2026-12-27: "add a line of if you need assistance or
			// help with mental or family issues and direct to the mental
			// health page ... it should be on the bottom of the weekly roundup".
			'support_text' => self::SUPPORT_TEXT,
			'support_url'  => '',
			'feeds'        => array(
				array( 'key' => 'columbus', 'label' => 'Columbus', 'on' => false, 'chat' => self::EVENT_BOARD, 'topic' => 0, 'region' => 'Ohio', 'cities' => array( 'Columbus' ), 'except' => array(), 'roundup' => true, 'link' => '', 'order' => 'date' ),
				array( 'key' => 'ohio', 'label' => 'Rest of Ohio', 'on' => false, 'chat' => self::EVENT_BOARD, 'topic' => 0, 'region' => 'Ohio', 'cities' => array(), 'except' => array( 'Columbus' ), 'roundup' => true, 'link' => '', 'order' => 'city' ),
			),
		);
	}

	public static function all() {
		$saved = get_option( self::OPTION, null );
		if ( ! is_array( $saved ) ) {
			return self::defaults();
		}
		$all                 = wp_parse_args( $saved, self::defaults() );
		$all['feeds']        = array_values( array_filter( array_map( array( __CLASS__, 'clean_feed' ), (array) $all['feeds'] ) ) );
		$all['roundup_day']  = max( 0, min( 6, (int) $all['roundup_day'] ) );
		$all['roundup_time'] = self::clean_time( $all['roundup_time'] );
		$all['support_text'] = sanitize_text_field( (string) $all['support_text'] );
		$all['support_url']  = esc_url_raw( (string) $all['support_url'] );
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
			// Feeds saved before 0.7.0 have no 'roundup': on, as chosen.
			'roundup' => ! isset( $f['roundup'] ) || ! empty( $f['roundup'] ),
			'link'    => isset( $f['link'] ) ? esc_url_raw( trim( (string) $f['link'] ) ) : '',
			// Feeds saved before 0.10.0 have no 'order': by city, as in 0.9.0.
			'order'   => isset( $f['order'] ) && 'date' === $f['order'] ? 'date' : 'city',
		);
	}

	/** "9:00" or "09:00" → "09:00"; anything else → "09:00". */
	public static function clean_time( $time ) {
		if ( preg_match( '/^(\d{1,2}):(\d{2})$/', trim( (string) $time ), $m ) && (int) $m[1] < 24 && (int) $m[2] < 60 ) {
			return sprintf( '%02d:%02d', (int) $m[1], (int) $m[2] );
		}
		return '09:00';
	}

	/** Where the roundup's support line links: the setting, else the site's mental health page. */
	public static function support_url() {
		$url = self::all()['support_url'];
		if ( '' !== $url ) {
			return $url;
		}
		$page = get_page_by_path( 'mental-health-support' );
		return $page && 'publish' === $page->post_status ? (string) get_permalink( $page ) : '';
	}

	/** The calendar page a feed's roundup links to. */
	public static function link( $f ) {
		if ( '' !== $f['link'] ) {
			return $f['link'];
		}
		$page = get_page_by_path( 'community-events' );
		return $page ? get_permalink( $page ) : (string) get_post_type_archive_link( 'cec_event' );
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
