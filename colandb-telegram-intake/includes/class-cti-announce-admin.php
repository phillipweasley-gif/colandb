<?php
/**
 * Events → Telegram Intake → "Post to Telegram" tab (0.5.0): the feeds
 * (where new events are posted and which places each takes), a test post,
 * and the log of every post, skip and failure, with "Post again".
 */
defined( 'ABSPATH' ) || exit;

final class CTI_Announce_Admin {

	const ACTION = 'cti_announce';

	public static function init() {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
	}

	private static function url( $args = array() ) {
		return add_query_arg( array_merge( array( 'post_type' => 'cec_event', 'page' => CTI_Admin::PAGE, 'tab' => 'announce' ), $args ), admin_url( 'edit.php' ) );
	}

	private static function button( $do, $fields, $label, $class = 'button' ) {
		$out = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin:2px 4px 2px 0;">' . wp_nonce_field( self::ACTION, '_wpnonce', true, false );
		$out .= '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '"><input type="hidden" name="do" value="' . esc_attr( $do ) . '">';
		foreach ( $fields as $k => $v ) {
			$out .= '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
		}
		return $out . '<button type="submit" class="' . esc_attr( $class ) . '">' . esc_html( $label ) . '</button></form>';
	}

	/** "Update the post" (0.11.0): the post number(s), prefilled with the last sample's. */
	private static function update_form( $f ) {
		$out  = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin:2px 4px 2px 0;">' . wp_nonce_field( self::ACTION, '_wpnonce', true, false );
		$out .= '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '"><input type="hidden" name="do" value="roundup_update"><input type="hidden" name="feed" value="' . esc_attr( $f['key'] ) . '">';
		$out .= '<input type="text" name="ids" value="' . esc_attr( implode( ', ', CTI_Announce_Roundup_Edit::last_sample( $f['key'] ) ) ) . '" placeholder="Post link or number" aria-label="Post to update" style="width:11em;"> ';
		return $out . '<button type="submit" class="button">Update the post</button></form>';
	}

	public static function render() {
		$all = CTI_Announce_Config::all();
		echo '<h2>Post new events to Telegram</h2>';
		echo '<p>When an event is published on the calendar, the bot posts it to each feed below that is on and that the event fits: its flyer, title, date and time, place, admission, host, a short summary, the ticket link and a link to its page. Each event is its own post; events published together go out a few seconds apart once nobody has published for the wait below. Each event is posted only once per feed, even if it is edited or published again later. Events published with "Don\'t email subscribers" are still posted; to keep one event off Telegram, tick "Don\'t post this event to Telegram" on its edit screen. Online events have no place, so they only go to a feed with no state or cities.</p>';
		if ( ! function_exists( 'cec_get_public_event' ) || ! has_action( 'transition_post_status', array( 'CEC_Went_Live', 'on_status_transition' ) ) ) {
			echo '<div class="notice notice-warning inline"><p>This needs Community Events Calendar 1.68.0 or later. Until then nothing is posted.</p></div>';
		}
		if ( '' === CTI_Config::bot_token() ) {
			echo '<div class="notice notice-warning inline"><p>The bot token is not set (Settings tab), so nothing can be posted.</p></div>';
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::ACTION );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '"><input type="hidden" name="do" value="save">';
		echo '<table class="widefat striped" style="max-width:1200px;"><thead><tr><th>On</th><th>Name</th><th>Telegram group or channel</th><th>Topic number</th><th>State</th><th>Only these cities</th><th>Leave out these cities</th><th>Weekly roundup</th><th>Roundup order</th><th>Roundup links to</th></tr></thead><tbody>';
		$rows   = $all['feeds'];
		$rows[] = array( 'key' => '', 'label' => '', 'on' => false, 'chat' => '', 'topic' => 0, 'region' => 'Ohio', 'cities' => array(), 'except' => array(), 'roundup' => true, 'link' => '', 'order' => 'city' );
		foreach ( $rows as $i => $f ) {
			$n = 'feeds[' . (int) $i . ']';
			echo '<tr>';
			printf( '<td><input type="hidden" name="%1$s[key]" value="%2$s"><input type="checkbox" name="%1$s[on]" value="1" %3$s aria-label="On"></td>', esc_attr( $n ), esc_attr( $f['key'] ), checked( $f['on'], true, false ) );
			printf( '<td><input type="text" name="%s[label]" value="%s" placeholder="%s" style="width:9em;"></td>', esc_attr( $n ), esc_attr( '' === $f['key'] ? '' : $f['label'] ), '' === $f['key'] ? 'Add a feed' : '' );
			printf( '<td><input type="text" name="%s[chat]" value="%s" placeholder="-100… or @name" style="width:12em;"></td>', esc_attr( $n ), esc_attr( $f['chat'] ) );
			printf( '<td><input type="number" min="0" name="%s[topic]" value="%s" placeholder="none" style="width:6em;"></td>', esc_attr( $n ), $f['topic'] ? (int) $f['topic'] : '' );
			printf( '<td><input type="text" name="%s[region]" value="%s" placeholder="any" style="width:7em;"></td>', esc_attr( $n ), esc_attr( $f['region'] ) );
			printf( '<td><input type="text" name="%s[cities]" value="%s" placeholder="any" style="width:12em;"></td>', esc_attr( $n ), esc_attr( implode( ', ', $f['cities'] ) ) );
			printf( '<td><input type="text" name="%s[except]" value="%s" placeholder="none" style="width:12em;"></td>', esc_attr( $n ), esc_attr( implode( ', ', $f['except'] ) ) );
			printf( '<td><input type="hidden" name="%1$s[roundup]" value="0"><input type="checkbox" name="%1$s[roundup]" value="1" %2$s aria-label="Weekly roundup"></td>', esc_attr( $n ), checked( $f['roundup'], true, false ) );
			printf( '<td><select name="%1$s[order]" aria-label="Roundup order"><option value="city" %2$s>By city, then date</option><option value="date" %3$s>By date</option></select></td>', esc_attr( $n ), selected( $f['order'], 'city', false ), selected( $f['order'], 'date', false ) );
			printf( '<td><input type="url" name="%s[link]" value="%s" placeholder="%s" style="width:14em;"></td>', esc_attr( $n ), esc_attr( $f['link'] ), esc_attr( '' === $f['key'] ? '' : 'the events calendar' ) );
			echo '</tr>';
		}
		echo '</tbody></table>';
		printf( '<p><label>Wait <input type="number" min="0" max="30" name="wait_minutes" value="%s" style="width:4em;"> minutes after the last newly published event before posting, so a batch being published goes out together.</label></p>', esc_attr( (string) round( (int) $all['wait'] / 60, 1 ) ) );
		$days = array( 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday' );
		echo '<p><label>Post the weekly roundup on <select name="roundup_day">';
		foreach ( $days as $i => $d ) {
			echo '<option value="' . (int) $i . '" ' . selected( (int) $all['roundup_day'], $i, false ) . '>' . esc_html( $d ) . '</option>';
		}
		printf( '</select></label> <label>at <input type="time" name="roundup_time" value="%s"></label> (site time). It lists the events in the following 7 days, through the day before the next roundup.</p>', esc_attr( $all['roundup_time'] ) );
		printf( '<p><label>Support line at the end of each roundup<br><input type="text" name="support_text" value="%s" style="width:40em;max-width:100%%;"></label><br><label>linking to <input type="url" name="support_url" value="%s" placeholder="%s" style="width:28em;max-width:100%%;"></label> <span class="description">It ends with "Find support and crisis lines". Empty the text to leave the line out.</span></p>', esc_attr( $all['support_text'] ), esc_attr( $all['support_url'] ), esc_attr( '' !== CTI_Announce_Config::support_url() ? CTI_Announce_Config::support_url() : 'the mental health support page' ) );
		echo '<p class="description">Group or channel: the chat ID (a number starting -100) or the public @username. The bot must be a member of a group, or an admin allowed to post in a channel. Topic number: in a group with topics, the number at the end of the topic\'s link (t.me/c/…/<strong>12</strong>); leave empty for a channel or a group without topics. Cities are separated by commas and spelled as on the calendar\'s City filter. To remove a feed, empty its name and group. Weekly roundup: once a week, one post (or a few, in a busy week) listing every event in the feed\'s area for the coming week, by day, with a link to the calendar; it is only posted while the feed is on. Roundup order: \'By city, then date\' puts each city under its own heading, for a feed that covers several cities; \'By date\' lists every event in date order with its town after the venue, for a feed around one city. Roundup links to: the calendar page the roundup ends with, for example the city\'s events page; empty means the events calendar.</p>';
		submit_button( 'Save' );
		echo '</form>';

		echo '<h3>Check a feed</h3><p>Sends a short test post (not an event) to the feed\'s group and topic, so you can see it arrives in the right place.</p><p>';
		foreach ( $all['feeds'] as $f ) {
			if ( '' !== $f['chat'] ) {
				echo self::button( 'test', array( 'feed' => $f['key'] ), 'Send a test post to "' . $f['label'] . '"' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
		}
		echo '</p>';

		$feeds = array_filter(
			$all['feeds'],
			static function ( $f ) {
				return '' !== $f['chat'];
			}
		);
		if ( $feeds ) {
			echo '<h3>Try it with a real event</h3><p>Sends the post a published event would get, flyer and all, to the feed you choose. Nothing is published or emailed, and the event can still be posted normally later.</p>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( self::ACTION, '_wpnonce', true, false ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '"><input type="hidden" name="do" value="sample">';
			echo '<label>Event ID <input type="number" min="1" name="event_id" style="width:7em;" required></label> <label>to <select name="feed">';
			foreach ( $feeds as $f ) {
				echo '<option value="' . esc_attr( $f['key'] ) . '">' . esc_html( $f['label'] ) . '</option>';
			}
			echo '</select></label> <button type="submit" class="button">Send this event\'s post</button></form>';
			echo '<p class="description">The event ID is the number in its edit link (post=<strong>123</strong>). It must be published.</p>';
		}
		self::render_roundup();
		self::render_log();
	}

	/** The weekly roundup: when it posts, what each feed last got, a sample. */
	private static function render_roundup() {
		echo '<h3>Weekly roundup</h3>';
		if ( ! CTI_Announce_Roundup::available() ) {
			echo '<div class="notice notice-warning inline"><p>The weekly roundup needs Community Events Calendar 1.70.0 or later. Until then it is not posted.</p></div>';
		}
		$next = CTI_Announce_Roundup::next_slot();
		echo '<p>Posts every ' . esc_html( CTI_Announce_Roundup::when_label() ) . '. Next: ' . esc_html( wp_date( 'l, F j \a\t g:i a', $next ) ) . '. New events published during the week still get their own post as well.</p>';
		$state = CTI_Announce_Roundup::state();
		$feeds = array_filter(
			CTI_Announce_Config::feeds(),
			static function ( $f ) {
				return '' !== $f['chat'];
			}
		);
		if ( ! $feeds ) {
			return;
		}
		$labels = array( 'sent' => 'Posted', 'empty' => 'Nothing to post (no events)', 'retry' => 'Telegram problem, trying again', 'failed' => 'Failed' );
		echo '<table class="widefat striped" style="max-width:1200px;"><thead><tr><th>Feed</th><th>Roundup</th><th>Last week posted</th><th>Result</th><th></th></tr></thead><tbody>';
		foreach ( $feeds as $f ) {
			$s = isset( $state[ $f['key'] ] ) ? $state[ $f['key'] ] : array();
			printf(
				'<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',
				esc_html( $f['label'] ),
				esc_html( ! $f['on'] ? 'Off (feed is off)' : ( $f['roundup'] ? 'On' : 'Off' ) ),
				esc_html( ! empty( $s['slot'] ) ? wp_date( 'D, M j, g:i a', (int) $s['slot'] ) : 'Never' ),
				esc_html( ! empty( $s['status'] ) ? ( isset( $labels[ $s['status'] ] ) ? $labels[ $s['status'] ] : $s['status'] ) . ( isset( $s['count'] ) && $s['count'] ? ' (' . (int) $s['count'] . ' events)' : '' ) . ( ! empty( $s['reason'] ) ? ': ' . $s['reason'] : '' ) : '' ),
				self::button( 'roundup_sample', array( 'feed' => $f['key'] ), 'Send a sample roundup' ) . self::update_form( $f ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			);
		}
		echo '</tbody></table><p class="description">"Send a sample roundup" posts the next 7 days\' events for that feed now, so you can see it. It doesn\'t count as the week\'s roundup. "Update the post" rewrites a roundup already in the channel (the bot edits its own post, no new post), with this week\'s events and the current settings: it fills in the last sample\'s post number, or enter the post\'s link or number (the last part of its t.me link). A roundup that has become longer or shorter than the post can\'t be updated in place.</p>';
	}

	private static function render_log() {
		echo '<h3>Posts and problems</h3>';
		$rows = CTI_Announce_Queue::recent( 100 );
		if ( ! $rows ) {
			echo '<p>Nothing posted yet.</p>';
		} else {
			echo '<table class="widefat striped" style="max-width:1200px;"><thead><tr><th>Event</th><th>Feed</th><th>Status</th><th>When (UTC)</th><th>Details</th><th></th></tr></thead><tbody>';
			foreach ( $rows as $r ) {
				$feed  = CTI_Announce_Config::feed( $r['feed'] );
				$title = get_the_title( (int) $r['event_id'] );
				printf(
					'<tr><td><a href="%s">%s</a></td><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',
					esc_url( (string) get_edit_post_link( (int) $r['event_id'] ) ),
					esc_html( '' !== $title ? $title : '#' . $r['event_id'] ),
					esc_html( $feed ? $feed['label'] : $r['feed'] ),
					esc_html( isset( CTI_Announce_Queue::STATUS_LABELS[ $r['status'] ] ) ? CTI_Announce_Queue::STATUS_LABELS[ $r['status'] ] : $r['status'] ),
					esc_html( $r['sent_at'] ? $r['sent_at'] : $r['queued_at'] ),
					esc_html( $r['reason'] . ( $r['message_id'] ? ( $r['reason'] ? ' ' : '' ) . 'Telegram message ' . $r['message_id'] . '.' : '' ) ),
					'failed' === $r['status'] ? self::button( 'again', array( 'row' => (int) $r['id'] ), 'Post again' ) : '' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				);
			}
			echo '</tbody></table>';
		}
		global $wpdb;
		$log = $wpdb->get_results( 'SELECT * FROM ' . CTI_Install::table( 'log' ) . " WHERE action LIKE 'announce%' ORDER BY id DESC LIMIT 50", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ( $log ) {
			echo '<h3>Log</h3><table class="widefat striped" style="max-width:1200px;"><tbody>';
			foreach ( $log as $l ) {
				printf( '<tr><td style="white-space:nowrap;">%s</td><td><code>%s</code></td><td>%s</td></tr>', esc_html( $l['created_at'] ), esc_html( $l['action'] ), esc_html( $l['detail'] ) );
			}
			echo '</tbody></table>';
		}
	}

	public static function handle() {
		if ( ! current_user_can( CTI_Admin::CAP ) ) {
			wp_die( 'Not allowed.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );
		$do = isset( $_POST['do'] ) ? sanitize_key( $_POST['do'] ) : '';
		$r  = true;
		switch ( $do ) {
			case 'save':
				self::save();
				$msg = 'Saved.';
				break;
			case 'test':
				$feed = CTI_Announce_Config::feed( isset( $_POST['feed'] ) ? sanitize_key( $_POST['feed'] ) : '' );
				if ( ! $feed || '' === $feed['chat'] ) {
					$r = new WP_Error( 'cti_feed', 'That feed has no group or channel.' );
					break;
				}
				$r   = CTI_Announce_Sender::send( $feed, CTI_Announce_Format::test_message( $feed ) );
				$msg = 'Test post sent to "' . $feed['label'] . '". Check that it arrived in the right place.';
				CTI_Log::add( 0, 0, is_wp_error( $r ) ? 'announce_test_failed' : 'announce_test', $feed['key'] . ': ' . ( is_wp_error( $r ) ? $r->get_error_message() : 'test post sent to ' . $feed['chat'] . ( $feed['topic'] ? ' topic ' . $feed['topic'] : '' ) ) );
				break;
			case 'sample':
				$feed  = CTI_Announce_Config::feed( isset( $_POST['feed'] ) ? sanitize_key( $_POST['feed'] ) : '' );
				$id    = isset( $_POST['event_id'] ) ? (int) $_POST['event_id'] : 0;
				$event = function_exists( 'cec_get_public_event' ) ? cec_get_public_event( $id ) : null;
				if ( ! $feed || '' === $feed['chat'] ) {
					$r = new WP_Error( 'cti_feed', 'That feed has no group or channel.' );
				} elseif ( ! $event ) {
					$r = new WP_Error( 'cti_event', 'Event #' . $id . ' is not a published event.' );
				} else {
					$r   = CTI_Announce_Sender::send_event( $feed, $event );
					$msg = 'Sent the post for "' . $event['title_plain'] . '" to "' . $feed['label'] . '".' . ( ! is_wp_error( $r ) && ! empty( $r['cti_note'] ) ? ' ' . $r['cti_note'] : '' );
				}
				CTI_Log::add( 0, 0, is_wp_error( $r ) ? 'announce_test_failed' : 'announce_test', ( $feed ? $feed['key'] : '?' ) . ': sample post for event #' . $id . ( is_wp_error( $r ) ? ' failed: ' . $r->get_error_message() : ' sent' ) );
				break;
			case 'roundup_sample':
				$feed = CTI_Announce_Config::feed( isset( $_POST['feed'] ) ? sanitize_key( $_POST['feed'] ) : '' );
				if ( ! $feed || '' === $feed['chat'] ) {
					$r = new WP_Error( 'cti_feed', 'That feed has no group or channel.' );
				} elseif ( ! CTI_Announce_Roundup::available() ) {
					$r = new WP_Error( 'cti_cec', 'The weekly roundup needs Community Events Calendar 1.70.0 or later.' );
				} else {
					$r   = CTI_Announce_Roundup::sample( $feed );
					$msg = is_wp_error( $r ) ? '' : sprintf( 'Sent a sample roundup of %d event(s) to "%s" (%d post(s)).', $r['count'], $feed['label'], $r['posts'] );
				}
				CTI_Log::add( 0, 0, is_wp_error( $r ) ? 'announce_test_failed' : 'announce_test', ( $feed ? $feed['key'] : '?' ) . ': sample roundup ' . ( is_wp_error( $r ) ? 'failed: ' . $r->get_error_message() : 'sent' ) );
				break;
			case 'roundup_update':
				$feed = CTI_Announce_Config::feed( isset( $_POST['feed'] ) ? sanitize_key( $_POST['feed'] ) : '' );
				$ids  = CTI_Announce_Roundup_Edit::parse_ids( isset( $_POST['ids'] ) ? sanitize_text_field( wp_unslash( $_POST['ids'] ) ) : '' );
				if ( ! $feed || '' === $feed['chat'] ) {
					$r = new WP_Error( 'cti_feed', 'That feed has no group or channel.' );
				} elseif ( ! CTI_Announce_Roundup::available() ) {
					$r = new WP_Error( 'cti_cec', 'The weekly roundup needs Community Events Calendar 1.70.0 or later.' );
				} else {
					$r   = CTI_Announce_Roundup_Edit::update( $feed, $ids );
					$msg = is_wp_error( $r ) ? '' : sprintf( 'Updated the roundup in "%s": %d event(s) in %d post(s).', $feed['label'], $r['count'], $r['posts'] );
				}
				CTI_Log::add( 0, 0, is_wp_error( $r ) ? 'announce_test_failed' : 'announce_test', ( $feed ? $feed['key'] : '?' ) . ': roundup post ' . implode( ', ', $ids ) . ' update ' . ( is_wp_error( $r ) ? 'failed: ' . $r->get_error_message() : 'done' ) );
				break;
			case 'again':
				$id = isset( $_POST['row'] ) ? (int) $_POST['row'] : 0;
				CTI_Announce_Queue::update( $id, array( 'status' => 'queued', 'attempts' => 0, 'next_attempt' => null, 'reason' => 'Queued again by an editor.', 'queued_at' => gmdate( 'Y-m-d H:i:s', time() - CTI_Announce_Config::wait() ) ) );
				CTI_Announce_Sender::run();
				$msg = 'Tried again. The table shows the result.';
				break;
			default:
				$msg = '';
		}
		$arg = is_wp_error( $r ) ? array( 'cti_err' => rawurlencode( $r->get_error_message() ) ) : array( 'cti_msg' => rawurlencode( $msg ) );
		wp_safe_redirect( add_query_arg( $arg, self::url() ) );
		exit;
	}

	/** Public for the test kit; handle() checks the capability and nonce first. */
	public static function save() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in handle().
		$all   = CTI_Announce_Config::all();
		$feeds = array();
		$used  = array();
		$in    = isset( $_POST['feeds'] ) && is_array( $_POST['feeds'] ) ? wp_unslash( $_POST['feeds'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field cleaned in clean_feed().
		foreach ( $in as $f ) {
			if ( ! is_array( $f ) ) {
				continue;
			}
			$label = isset( $f['label'] ) ? trim( sanitize_text_field( $f['label'] ) ) : '';
			$chat  = isset( $f['chat'] ) ? trim( (string) $f['chat'] ) : '';
			if ( '' === $label && '' === $chat ) {
				continue; // Emptied: removed (or the blank "add" row).
			}
			$key = isset( $f['key'] ) ? sanitize_key( $f['key'] ) : '';
			if ( '' === $key ) {
				$key = sanitize_key( '' !== $label ? $label : 'feed' );
				$key = '' !== $key ? $key : 'feed';
			}
			$base = $key;
			for ( $n = 2; in_array( $key, $used, true ); $n++ ) {
				$key = $base . '-' . $n;
			}
			$used[] = $key;
			$f['key'] = $key;
			$clean    = CTI_Announce_Config::clean_feed( $f );
			if ( $clean ) {
				$feeds[] = $clean;
			}
		}
		$all['feeds'] = $feeds;
		if ( isset( $_POST['wait_minutes'] ) ) {
			$all['wait'] = (int) round( max( 0, min( 30, (float) $_POST['wait_minutes'] ) ) * 60 );
		}
		if ( isset( $_POST['roundup_day'] ) ) {
			$all['roundup_day'] = max( 0, min( 6, (int) $_POST['roundup_day'] ) );
		}
		if ( isset( $_POST['support_text'] ) ) {
			$all['support_text'] = sanitize_text_field( wp_unslash( $_POST['support_text'] ) );
		}
		if ( isset( $_POST['support_url'] ) ) {
			$all['support_url'] = esc_url_raw( trim( wp_unslash( $_POST['support_url'] ) ) );
		}
		if ( isset( $_POST['roundup_time'] ) ) {
			$all['roundup_time'] = CTI_Announce_Config::clean_time( sanitize_text_field( wp_unslash( $_POST['roundup_time'] ) ) );
		}
		CTI_Announce_Config::save( $all );
		// phpcs:enable
	}
}
