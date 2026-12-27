<?php
/**
 * Which feeds an event belongs in (0.5.0). Reads only what
 * cec_get_public_event() returns: its city, state and country as the
 * calendar's own place filter reads them (Community Events Calendar 1.68.0).
 */
defined( 'ABSPATH' ) || exit;

final class CTI_Announce_Match {

	/** @return string '' when the event fits the feed, else why not. */
	public static function why_not( $event, $feed ) {
		if ( ! is_array( $event ) ) {
			return 'not published';
		}
		$city   = isset( $event['city'] ) ? (string) $event['city'] : '';
		$region = isset( $event['region'] ) ? (string) $event['region'] : '';
		if ( '' !== $feed['region'] && 0 !== strcasecmp( $feed['region'], $region ) ) {
			return '' === $region ? 'no state (online, or no address)' : 'in ' . $region . ', not ' . $feed['region'];
		}
		if ( $feed['cities'] && ! self::in_list( $city, $feed['cities'] ) ) {
			return '' === $city ? 'no city' : 'in ' . $city;
		}
		if ( $feed['except'] && self::in_list( $city, $feed['except'] ) ) {
			return 'in ' . $city . ', which this feed leaves out';
		}
		return '';
	}

	public static function fits( $event, $feed ) {
		return '' === self::why_not( $event, $feed );
	}

	private static function in_list( $city, $list ) {
		foreach ( $list as $item ) {
			if ( '' !== $city && 0 === strcasecmp( trim( $item ), trim( $city ) ) ) {
				return true;
			}
		}
		return false;
	}
}
