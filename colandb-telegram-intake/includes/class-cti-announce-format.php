<?php
/**
 * The text of a Telegram post about new events (0.5.0), in Telegram's HTML
 * style. One event: its title, date, place, admission and a link whose
 * preview shows the event page's picture. Several published together: one
 * post listing them in date order (split only if Telegram's 4,096-character
 * limit is reached).
 */
defined( 'ABSPATH' ) || exit;

final class CTI_Announce_Format {

	const LIMIT = 3900; // Under Telegram's 4,096, leaving room for the heading.

	/**
	 * @param array[] $events cec_get_public_event() results.
	 * @return array[] Messages: [ 'text' => string, 'preview_url' => string ('' = no preview) ].
	 */
	public static function messages( $events ) {
		$events = array_values( $events );
		usort(
			$events,
			static function ( $a, $b ) {
				return (int) $a['start_ts'] - (int) $b['start_ts'];
			}
		);
		if ( 1 === count( $events ) ) {
			return array(
				array(
					'text'        => self::heading( 1 ) . "\n\n" . self::block( $events[0], true ) . "\n\n" . self::esc( $events[0]['permalink'] ),
					'preview_url' => (string) $events[0]['permalink'],
				),
			);
		}
		$out   = array();
		$chunk = '';
		foreach ( $events as $event ) {
			$block = self::block( $event, false );
			if ( '' !== $chunk && strlen( $chunk ) + strlen( $block ) + 2 > self::LIMIT ) {
				$out[] = $chunk;
				$chunk = '';
			}
			$chunk .= ( '' === $chunk ? '' : "\n\n" ) . $block;
		}
		$out[]    = $chunk;
		$heading  = self::heading( count( $events ) );
		$messages = array();
		foreach ( $out as $i => $body ) {
			$messages[] = array(
				'text'        => ( 0 === $i ? $heading : $heading . ' (continued)' ) . "\n\n" . $body,
				'preview_url' => '',
			);
		}
		return $messages;
	}

	/** A sample post for the "Send a test post" button. */
	public static function test_message( $feed ) {
		return array(
			'text'        => '🧪 <b>Test post from ' . self::esc( self::site() ) . '</b>' . "\n\n" . 'New events in “' . self::esc( $feed['label'] ) . '” (' . self::esc( CTI_Announce_Config::describe( $feed ) ) . ') will be posted here when they are published on the calendar.',
			'preview_url' => '',
		);
	}

	private static function heading( $count ) {
		$heading = 1 === $count ? 'New on the calendar' : sprintf( '%d new events on the calendar', $count );
		return '🗓 <b>' . self::esc( (string) apply_filters( 'cti_announce_heading', $heading, $count ) ) . '</b>';
	}

	private static function block( $e, $full ) {
		$title = '' !== (string) $e['title_plain'] ? $e['title_plain'] : $e['title'];
		$lines = array( '<b><a href="' . self::esc( $e['permalink'] ) . '">' . self::esc( $title ) . '</a></b>' );
		$when  = self::plain( $e['when_display'] );
		if ( '' !== $when ) {
			$lines[] = '📅 ' . self::esc( $when . ( '' !== (string) $e['timezone_abbr'] ? ' ' . $e['timezone_abbr'] : '' ) );
		}
		$where  = self::plain( isset( $e['location_label'] ) ? $e['location_label'] : '' );
		$detail = self::plain( isset( $e['location_detail'] ) ? $e['location_detail'] : '' );
		$where  = '' !== $detail ? $where . ': ' . $detail : $where;
		if ( '' !== $where ) {
			$lines[] = '📍 ' . self::esc( $where );
		}
		$admission = self::plain( isset( $e['admission_label'] ) ? $e['admission_label'] : '' );
		if ( $full && '' !== $admission ) {
			$lines[] = '🎟 ' . self::esc( $admission );
		}
		return implode( "\n", $lines );
	}

	private static function site() {
		return wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	}

	/**
	 * Site text (which can hold entities like &#8211;) as plain text. Tags
	 * are not stripped: these fields are plain text, and stripping would cut
	 * a title like "R&B <3 Night" at the "<".
	 */
	private static function plain( $text ) {
		return trim( preg_replace( '/\s+/u', ' ', html_entity_decode( (string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
	}

	/** Escapes for Telegram's HTML style. */
	public static function esc( $text ) {
		return str_replace( array( '&', '<', '>', '"' ), array( '&amp;', '&lt;', '&gt;', '&quot;' ), self::plain( $text ) );
	}
}
