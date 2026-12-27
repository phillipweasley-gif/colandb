<?php
/**
 * One signal for "a new event just went live" (1.68.0), for other plugins
 * that announce events, such as the Telegram plugin posting new events to
 * a Telegram group (owner, 2026-12-27: "Is there a way for the bot to post
 * into a telegram channel when a corresponding event is available and
 * added to the website?").
 *
 * Fires `cec_event_went_live( $event_id, $context )` under exactly the
 * rules the subscriber email follows: a cec_event moving to publish from
 * any other status, a series' first event but not each generated date.
 * $context['quiet'] is true when the event was published quietly
 * (CEC_Quiet_Publish: a correction or catch-up entry), so a listener can
 * skip it the same way the email does.
 *
 * Read the event itself through cec_get_public_event(); this class passes
 * only its ID.
 *
 * @package CommunityEventsCalendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEC_Went_Live {

	const ACTION = 'cec_event_went_live';

	public static function init() {
		// After the series and email handlers (priority 10), so a listener
		// sees the event as they left it.
		add_action( 'transition_post_status', array( __CLASS__, 'on_status_transition' ), 20, 3 );
	}

	public static function on_status_transition( $new_status, $old_status, $post ) {
		if ( ! is_object( $post ) || 'cec_event' !== $post->post_type || $new_status === $old_status || 'publish' !== $new_status ) {
			return;
		}
		if ( CEC_Recurrence::is_occurrence( $post->ID ) ) {
			return;
		}
		do_action( self::ACTION, (int) $post->ID, array( 'quiet' => CEC_Quiet_Publish::is_quiet( $post->ID ) ) );
	}
}
