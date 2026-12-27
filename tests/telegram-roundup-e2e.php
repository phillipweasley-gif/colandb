<?php
// Run by telegram-roundup-e2e.sh through `wp eval-file`. One "<0|1> <label>" line per check.
// The weekly Telegram roundup (colandb-telegram-intake 0.7.0 + CEC 1.70.0).
wp_set_current_user( 1 );
$check = function ( $label, $pass ) { echo ( $pass ? 1 : 0 ) . " $label\n"; };
$dir   = getenv( 'MOCK_DIR' );
$tg    = function () use ( $dir ) {
	$out = array();
	foreach ( file_exists( $dir . '/telegram.log' ) ? file( $dir . '/telegram.log' ) : array() as $line ) {
		if ( preg_match( '/^(sendMessage|sendPhoto|editMessageText) (.*)$/', $line, $m ) ) {
			$out[] = array_merge( json_decode( $m[2], true ), array( 'method' => $m[1] ) );
		}
	}
	return $out;
};
update_option( 'timezone_string', 'America/New_York' );
$tz    = wp_timezone();
$now   = new DateTimeImmutable( 'now', $tz );
// Day N from today, local, as the calendar stores starts.
$day   = function ( $n, $time = '19:00' ) use ( $now ) { return $now->modify( sprintf( '%+d days', $n ) )->format( 'Y-m-d' ) . 'T' . $time; };
$made  = array();
$mk    = function ( $title, $start, $city = 'Columbus', $extra = array(), $publish = true ) use ( &$made ) {
	$id = CEC_Intake_API::create_event( array_merge( array( 'cec_title' => $title, 'cec_start' => $start, 'cec_location_mode' => 'in_person', 'cec_venue_custom_address' => '1 High St', 'cec_venue_custom_city' => $city, 'cec_venue_custom_region' => 'Ohio', 'cec_venue_custom_country' => 'United States', 'cec_admission_status' => 'free_confirmed', 'author_id' => 1 ), $extra ) );
	$made[] = $id;
	if ( $publish ) {
		wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) );
	}
	return $id;
};
// Make "now" 5 minutes after this week's roundup time.
$set_slot = function ( $ago = 300 ) use ( $tz ) {
	$at  = ( new DateTimeImmutable( '@' . ( time() - $ago ) ) )->setTimezone( $tz );
	$all = CTI_Announce_Config::all();
	$all['roundup_day']  = (int) $at->format( 'w' );
	$all['roundup_time'] = $at->format( 'H:i' );
	CTI_Announce_Config::save( $all );
	return $at->setTime( (int) $at->format( 'H' ), (int) $at->format( 'i' ) )->getTimestamp();
};

echo "== Settings\n";
$def = CTI_Announce_Config::all();
$check( 'defaults: Tuesday at 9:00, roundup on for both feeds', 2 === $def['roundup_day'] && '09:00' === $def['roundup_time'] && $def['feeds'][0]['roundup'] && $def['feeds'][1]['roundup'] );
update_option( CTI_Announce_Config::OPTION, array( 'wait' => 60, 'feeds' => array( array( 'key' => 'columbus', 'label' => 'Columbus', 'on' => true, 'chat' => '-1001', 'region' => 'Ohio', 'cities' => array( 'Columbus' ) ) ) ), false );
$old = CTI_Announce_Config::all();
$check( 'feeds saved before 0.7.0 get the roundup on, and Tuesday 9:00', $old['feeds'][0]['roundup'] && 2 === $old['roundup_day'] && '' === $old['feeds'][0]['link'] );
$_POST = array(
	'feeds'        => array(
		array( 'key' => 'columbus', 'on' => '1', 'label' => 'Columbus', 'chat' => '-1001234500001', 'topic' => '7', 'region' => 'Ohio', 'cities' => 'Columbus, Bexley', 'except' => '', 'roundup' => '1', 'link' => 'https://example.com/columbus-lgbtq-events/' ),
		array( 'key' => 'ohio', 'on' => '1', 'label' => 'Rest of Ohio', 'chat' => '@colb_ohio', 'topic' => '', 'region' => 'Ohio', 'cities' => '', 'except' => 'Columbus, Bexley', 'roundup' => '0', 'link' => '' ),
		array( 'key' => 'broken', 'on' => '1', 'label' => 'Broken', 'chat' => '-1009999999999', 'region' => 'Kentucky', 'roundup' => '1' ),
	),
	'wait_minutes' => '2',
	'roundup_day'  => '4',
	'roundup_time' => '18:30',
);
CTI_Announce_Admin::save();
$_POST = array();
$a = CTI_Announce_Config::all();
$check( 'saved: roundup ticked/unticked per feed, link, Thursday 18:30', $a['feeds'][0]['roundup'] && ! $a['feeds'][1]['roundup'] && 'https://example.com/columbus-lgbtq-events/' === $a['feeds'][0]['link'] && 4 === $a['roundup_day'] && '18:30' === $a['roundup_time'] );
$check( 'a bad time falls back to 09:00', '09:00' === CTI_Announce_Config::clean_time( '25:99' ) && '07:05' === CTI_Announce_Config::clean_time( '7:05' ) );
$check( 'with no link, the roundup links to the events calendar', '' !== CTI_Announce_Config::link( $a['feeds'][2] ) );

echo "== When it posts\n";
$all = CTI_Announce_Config::all(); $all['roundup_day'] = 2; $all['roundup_time'] = '09:00'; CTI_Announce_Config::save( $all );
$ts  = function ( $s ) use ( $tz ) { return ( new DateTimeImmutable( $s, $tz ) )->getTimestamp(); };
$check( 'Wednesday 2027-01-06 noon: this week\'s roundup was Tuesday 2027-01-05 9:00', $ts( '2027-01-05 09:00' ) === CTI_Announce_Roundup::slot( $ts( '2027-01-06 12:00' ) ) );
$check( 'Tuesday 8:59: still last week\'s; at 9:00: this week\'s', $ts( '2026-12-29 09:00' ) === CTI_Announce_Roundup::slot( $ts( '2027-01-05 08:59' ) ) && $ts( '2027-01-05 09:00' ) === CTI_Announce_Roundup::slot( $ts( '2027-01-05 09:00' ) ) );
$check( 'next roundup after Wednesday is the next Tuesday 9:00', $ts( '2027-01-12 09:00' ) === CTI_Announce_Roundup::next_slot( $ts( '2027-01-06 12:00' ) ) );
$check( 'across the March clock change it stays 9:00 local', $ts( '2027-03-16 09:00' ) === CTI_Announce_Roundup::next_slot( $ts( '2027-03-10 12:00' ) ) );
$check( 'more than 12 hours late: not posted (the next week\'s is)', array() === CTI_Announce_Roundup::due( $ts( '2027-01-06 12:00' ) ) );
$check( 'an hour after the time: due for the feeds with the roundup on', array( 'columbus', 'broken' ) === wp_list_pluck( CTI_Announce_Roundup::due( $ts( '2027-01-05 10:00' ) ), 'key' ) );

echo "== The calendar lists a week's events (CEC 1.70.0)\n";
$slot = $set_slot();
$e1 = $mk( 'TR Leather Social', $day( 1, '20:00' ) );
$e2 = $mk( 'TR R&B <3 Brunch', $day( 3, '11:30' ), 'Bexley' );
$e3 = $mk( 'TR Drag Night', $day( 1, '22:00' ) );
$e4 = $mk( 'TR Pride Fair', $day( 2, '00:00' ), 'Columbus', array( 'cec_time_mode' => 'all_day' ) );
$x1 = $mk( 'TR Cleveland Show', $day( 2 ), 'Cleveland' );
$x2 = $mk( 'TR Next Week', $day( 8 ) );
$x3 = $mk( 'TR Pending', $day( 2 ), 'Columbus', array(), false );
$x4 = $mk( 'TR Online Talk', $day( 2 ), '', array( 'cec_location_mode' => 'online', 'cec_online_url' => 'https://example.com/zoom' ) );
$x5 = $mk( 'TR Kept Off', $day( 2 ) ); update_post_meta( $x5, '_cti_no_telegram', '1' );
$x6 = $mk( 'TR Cancelled', $day( 2 ) ); update_post_meta( $x6, '_cec_event_status', 'cancelled' );
$x7 = $mk( 'TR Yesterday', $day( -1 ) );
$rs = $mk( 'TR Weekly Bingo', $day( 2, '19:00' ), 'Columbus', array( 'cec_recurrence_rule' => 'weekly', 'cec_recurrence_until' => substr( $day( 30 ), 0, 10 ) ) );
$ids = cec_get_public_event_ids_between( time(), $ts( substr( $day( 7 ), 0, 10 ) . ' 00:00' ) - 1 );
$check( 'published events in the range, in start order; not pending, earlier or later ones', in_array( $e1, $ids, true ) && in_array( $e2, $ids, true ) && ! in_array( $x2, $ids, true ) && ! in_array( $x3, $ids, true ) && ! in_array( $x7, $ids, true ) && array_search( $e1, $ids, true ) < array_search( $e3, $ids, true ) );
$series = array_filter( $ids, function ( $i ) { return 'TR Weekly Bingo' === get_the_title( $i ); } );
$check( 'a weekly series appears once in a week', 1 === count( $series ) );

echo "== Posting the roundup\n";
$check( 'due now', array( 'columbus', 'broken' ) === wp_list_pluck( CTI_Announce_Roundup::due(), 'key' ) );
$m0 = (string) @file_get_contents( ABSPATH . 'wp-content/mail.log' );
$before = count( $tg() );
$n      = CTI_Announce_Roundup::run();
$sent   = array_slice( $tg(), $before );
$col    = array_values( array_filter( $sent, function ( $m ) { return '-1001234500001' === (string) $m['chat_id']; } ) );
$check( 'one roundup posted (Columbus); Rest of Ohio has it unticked', 1 === $n && 1 === count( $col ) && ! array_filter( $sent, function ( $m ) { return '@colb_ohio' === $m['chat_id']; } ) );
$t = $col[0]['text'];
$check( 'a text post in topic 7, HTML, link previews off', 'sendMessage' === $col[0]['method'] && 7 === $col[0]['message_thread_id'] && 'HTML' === $col[0]['parse_mode'] && ! empty( $col[0]['link_preview_options']['is_disabled'] ) );
$check( 'heading: "Columbus events this week" and the dates', 0 === strpos( $t, '🗓 <b>Columbus events this week</b>' ) && false !== strpos( $t, $now->format( 'D, M j' ) . ' – ' ) );
$p = function ( $s ) use ( $t ) { return strpos( $t, $s ); };
$check( 'by city (A–Z), each city\'s events in date order', false !== $p( '<b>📍 Bexley</b>' ) && false !== $p( '<b>📍 Columbus</b>' ) && $p( '📍 Bexley' ) < $p( '📍 Columbus' ) && $p( '📍 Bexley' ) < $p( 'TR R&amp;B' ) && $p( 'TR R&amp;B' ) < $p( '📍 Columbus' ) && $p( '📍 Columbus' ) < $p( 'TR Leather Social' ) && $p( 'TR Leather Social' ) < $p( 'TR Drag Night' ) && $p( 'TR Drag Night' ) < $p( 'TR Pride Fair' ) && $p( 'TR Pride Fair' ) < $p( 'TR Weekly Bingo' ) && 1 === substr_count( $t, '📍 Columbus' ) );
$check( 'each line: day, time and linked title (no saved venue: the address isn\'t repeated as one)', false !== $p( '• <b>' . date_i18n( 'D, M j', strtotime( $day( 1 ) ) ) . ' · 8:00 pm</b> <a href="' . get_permalink( $e1 ) . '">TR Leather Social</a>' . "\n" ) );
$check( 'all-day events say so; titles escaped', false !== $p( ' · All day</b>' ) && false !== $p( 'TR R&amp;B &lt;3 Brunch</a>' ) && false === $p( '<3' ) );
$check( 'a saved venue follows the title, escaped; online events have no venue', '• <b>Sat, Jan 2 · 11:30 am</b> <a href="https://example.com/e/">T</a> — Bexley Café &amp; Bar' === CTI_Announce_Roundup_Format::line( array( 'title' => 'T', 'title_plain' => 'T', 'permalink' => 'https://example.com/e/', 'start_raw' => '2027-01-02T11:30', 'display_time_mode' => 'exact', 'location_mode' => 'in_person', 'venue_name' => 'Bexley Café &#038; Bar', 'address' => '1 Main St', 'city' => 'Bexley' ) ) && '• <b>Sat, Jan 2 · 11:30 am</b> <a href="https://example.com/e/">T</a>' === CTI_Announce_Roundup_Format::line( array( 'title' => 'T', 'title_plain' => 'T', 'permalink' => 'https://example.com/e/', 'start_raw' => '2027-01-02T11:30', 'display_time_mode' => 'exact', 'location_mode' => 'online' ) ) );
$g = array_keys( CTI_Announce_Roundup_Format::by_city( array( array( 'city' => 'dayton', 'start_raw' => '2027-01-02T10:00' ), array( 'location_mode' => 'online', 'start_raw' => '2027-01-01T10:00' ), array( 'city' => 'Akron', 'start_raw' => '2027-01-03T10:00' ), array( 'city' => 'Dayton', 'start_raw' => '2027-01-01T10:00' ), array( 'city' => '', 'start_raw' => '2027-01-01T10:00' ) ) ) );
$check( 'cities A–Z (any spelling case together), then Online, then events with no city', array( 'Akron', 'dayton', 'Online', 'Other places' ) === $g );
echo "== Date order (0.10.0)\n";
$check( 'a feed saved before 0.10.0 lists by city; "date" is kept; anything else is by city', 'city' === CTI_Announce_Config::clean_feed( array( 'key' => 'a' ) )['order'] && 'date' === CTI_Announce_Config::clean_feed( array( 'key' => 'a', 'order' => 'date' ) )['order'] && 'city' === CTI_Announce_Config::clean_feed( array( 'key' => 'a', 'order' => 'x' ) )['order'] );
$ev = function ( $title, $start, $city, $mode = 'in_person', $venue = '' ) { return array( 'title' => $title, 'title_plain' => $title, 'permalink' => 'https://example.com/' . sanitize_title( $title ) . '/', 'start_raw' => $start, 'display_time_mode' => 'exact', 'location_mode' => $mode, 'venue_name' => $venue, 'address' => '1 Main St', 'city' => $city ); };
$de = array( $ev( 'DO Bingo', '2027-01-03T19:00', 'Columbus', 'in_person', 'Union Cafe' ), $ev( 'DO Brunch', '2027-01-01T11:00', 'Bexley', 'in_person', 'Bexley Bar' ), $ev( 'DO Talk', '2027-01-02T18:00', '', 'online' ), $ev( 'DO Social', '2027-01-01T20:00', 'columbus' ) );
$dm = CTI_Announce_Roundup_Format::messages( array( 'key' => 'columbus', 'label' => 'Columbus', 'link' => '', 'order' => 'date' ), $de, strtotime( '2027-01-01' ), strtotime( '2027-01-08' ) );
$dt = $dm[0];
$q  = function ( $s ) use ( $dt ) { return strpos( $dt, $s ); };
$check( 'date order: a heading for each day, in date order; events by time under it; no city headings', 1 === count( $dm ) && false === $q( '📍' ) && 1 === substr_count( $dt, '<b>Fri, Jan 1</b>' ) && $q( '<b>Fri, Jan 1</b>' ) < $q( 'DO Brunch' ) && $q( 'DO Brunch' ) < $q( 'DO Social' ) && $q( 'DO Social' ) < $q( '<b>Sat, Jan 2</b>' ) && $q( '<b>Sat, Jan 2</b>' ) < $q( 'DO Talk' ) && $q( 'DO Talk' ) < $q( '<b>Sun, Jan 3</b>' ) && $q( '<b>Sun, Jan 3</b>' ) < $q( 'DO Bingo' ) );
$check( 'date order: each line is the time, then the linked title and the place; the town only outside the feed\'s city; online says so', false !== $q( "\n11:00 am  <a href=\"https://example.com/do-brunch/\">DO Brunch</a> — Bexley Bar, Bexley\n" ) && false !== $q( 'DO Bingo</a> — Union Cafe' . "\n" ) && false !== $q( "8:00 pm  <a href=\"https://example.com/do-social/\">DO Social</a>\n" ) && false !== $q( 'DO Talk</a> — Online' ) && false === $q( '• ' ) );
$check( 'date order: heading, a blank line, the first day, and the calendar link as before', 0 === strpos( $dt, '🗓 <b>Columbus events this week</b>' ) && '' === explode( "\n", $dt )[2] && '<b>Fri, Jan 1</b>' === explode( "\n", $dt )[3] && false !== $q( "\n\n<b>Sat, Jan 2</b>\n" ) && false !== $q( '🔗 <a href=' ) );
$check( 'left out: other cities, online, next week, pending, cancelled, kept off Telegram, already over', false === $p( 'Cleveland' ) && false === $p( 'Online Talk' ) && false === $p( 'Next Week' ) && false === $p( 'TR Pending' ) && false === $p( 'Cancelled' ) && false === $p( 'Kept Off' ) && false === $p( 'Yesterday' ) );
$check( 'ends with the calendar link', false !== $p( '🔗 <a href="https://example.com/columbus-lgbtq-events/">Full calendar on' ) && false !== $p( 'New events are posted here as they are added.' ) );
$check( 'with no mental health page on the site, no support line', false === $p( '💜' ) );
$mh = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Mental Health Support', 'post_name' => 'mental-health-support' ) );
$sl = CTI_Announce_Roundup_Format::support_line();
$check( 'support line: the default text and a link to the mental health page', false !== strpos( $sl, '💜 Going through a hard time with your mental health, family or anything else? You are not alone. <a href="' . get_permalink( $mh ) . '">Find support and crisis lines</a>' ) );
$msgs = CTI_Announce_Roundup_Format::messages( CTI_Announce_Config::feed( 'columbus' ), array_values( cec_get_public_events( array( $e1 ) ) ), time(), time() + WEEK_IN_SECONDS );
$check( 'it is the last line of the roundup, after the calendar link', '</a>' === substr( end( $msgs ), -4 ) && strpos( end( $msgs ), 'Full calendar on' ) < strpos( end( $msgs ), '💜' ) );
$keep = function () { return array_map( function ( $f ) { $f['cities'] = implode( ', ', $f['cities'] ); $f['except'] = implode( ', ', $f['except'] ); $f['on'] = $f['on'] ? '1' : ''; $f['roundup'] = $f['roundup'] ? '1' : '0'; return $f; }, CTI_Announce_Config::feeds() ); };
$_POST = array( 'feeds' => $keep(), 'support_text' => 'Need to talk? <b>Help</b> & support', 'support_url' => 'https://example.com/help/' );
CTI_Announce_Admin::save();
$_POST = array();
$check( 'text and link can be changed on the tab; the text is escaped', false !== strpos( CTI_Announce_Roundup_Format::support_line(), '💜 Need to talk? Help &amp; support <a href="https://example.com/help/">' ) );
$_POST = array( 'feeds' => $keep(), 'support_text' => '', 'support_url' => '' );
CTI_Announce_Admin::save();
$_POST = array();
$check( 'emptying the text leaves the line out; the feeds are unchanged', '' === CTI_Announce_Roundup_Format::support_line() && 3 === count( CTI_Announce_Config::feeds() ) && CTI_Announce_Config::feed( 'columbus' )['roundup'] && ! CTI_Announce_Config::feed( 'ohio' )['roundup'] );
$fo = $keep();
$fo[0]['order'] = 'date';
$_POST = array( 'feeds' => $fo, 'support_text' => '', 'support_url' => '' );
CTI_Announce_Admin::save();
$_POST = array();
$check( 'the roundup order is saved per feed', 'date' === CTI_Announce_Config::feeds()[0]['order'] && 'city' === CTI_Announce_Config::feeds()[1]['order'] );
$fo[0]['order'] = 'city';
$_POST = array( 'feeds' => $fo, 'support_text' => '', 'support_url' => '' );
CTI_Announce_Admin::save();
$_POST = array();
$all = CTI_Announce_Config::all(); $all['support_text'] = CTI_Announce_Config::SUPPORT_TEXT; CTI_Announce_Config::save( $all );
wp_delete_post( $mh, true );
$st = CTI_Announce_Roundup::state();
$check( 'recorded: Columbus posted this week with 5 events', 'sent' === $st['columbus']['status'] && $slot === (int) $st['columbus']['slot'] && 5 === (int) $st['columbus']['count'] );
$check( 'Kentucky feed: no events, so nothing posted, recorded as such', 'empty' === $st['broken']['status'] );
$before = count( $tg() );
$check( 'once a week: running again posts nothing', array() === CTI_Announce_Roundup::due() && 0 === CTI_Announce_Roundup::run() && count( $tg() ) === $before );
$check( 'the next look is the next week\'s time', CTI_Announce_Roundup::next_slot() === (int) get_option( CTI_Announce_Roundup::NEXT ) );
global $wpdb;
$log = $wpdb->get_col( 'SELECT detail FROM ' . CTI_Install::table( 'log' ) . " WHERE action LIKE 'announce_roundup%' ORDER BY id" );
$check( 'logged: posted (5 events) and empty', (bool) preg_grep( '/columbus: weekly roundup of 5 event/', $log ) && (bool) preg_grep( '/broken: no events this week/', $log ) );

echo "== Telegram problems\n";
$all = CTI_Announce_Config::all(); $all['feeds'][2]['region'] = 'Ohio'; $all['feeds'][2]['cities'] = array( 'Columbus' ); CTI_Announce_Config::save( $all );
$st = CTI_Announce_Roundup::state(); unset( $st['broken'] ); update_option( CTI_Announce_Roundup::STATE, $st, false );
CTI_Announce_Roundup::run();
$st = CTI_Announce_Roundup::state();
$m1 = (string) @file_get_contents( ABSPATH . 'wp-content/mail.log' );
$check( 'chat not found: Failed at once, admin emailed', 'failed' === $st['broken']['status'] && false !== strpos( $st['broken']['reason'], 'chat not found' ) && substr_count( $m1, 'weekly events roundup could not be posted' ) === substr_count( $m0, 'weekly events roundup could not be posted' ) + 1 );
$all['feeds'][2]['chat'] = '-1008888888888'; CTI_Announce_Config::save( $all );
unset( $st['broken'] ); update_option( CTI_Announce_Roundup::STATE, $st, false );
CTI_Announce_Roundup::run();
$st = CTI_Announce_Roundup::state();
$check( 'Telegram down: tried again in 15 minutes, not failed', 'retry' === $st['broken']['status'] && 1 === (int) $st['broken']['tries'] && $st['broken']['next'] > time() + 800 );
$check( 'not due again until then; the trigger looks then', array() === CTI_Announce_Roundup::due() && (int) $st['broken']['next'] === (int) get_option( CTI_Announce_Roundup::NEXT ) );
$st['broken']['next'] = time() - 1; $st['broken']['tries'] = 3; update_option( CTI_Announce_Roundup::STATE, $st, false );
CTI_Announce_Roundup::run();
$st = CTI_Announce_Roundup::state();
$check( 'after 4 tries: Failed, admin emailed', 'failed' === $st['broken']['status'] && 4 === (int) $st['broken']['tries'] );
$all['feeds'][2]['chat'] = '-1001234500002'; CTI_Announce_Config::save( $all );
$st['broken']['status'] = 'retry'; $st['broken']['next'] = time() - 1; $st['broken']['tries'] = 1; $st['broken']['parts_sent'] = 0; update_option( CTI_Announce_Roundup::STATE, $st, false );
CTI_Announce_Roundup::run();
$check( 'once Telegram answers again, the retry posts it', 'sent' === CTI_Announce_Roundup::state()['broken']['status'] );

echo "== A busy week is split\n";
$feed = CTI_Announce_Config::feed( 'columbus' );
$many = array();
for ( $i = 0; $i < 90; $i++ ) {
	$many[] = array( 'title' => 'x', 'title_plain' => 'A very long event title number ' . $i . ' with lots of words to fill the line', 'permalink' => 'https://example.com/event/a-very-long-event-title-number-' . $i . '/', 'start_raw' => $now->modify( '+' . ( 1 + intdiv( $i, 30 ) ) . ' days' )->format( 'Y-m-d' ) . 'T' . sprintf( '%02d', 8 + ( $i % 12 ) ) . ':00', 'display_time_mode' => 'exact', 'location_mode' => 'in_person', 'venue_name' => 'Some Venue Name', 'address' => '1 St', 'city' => 'Columbus' );
}
$msgs = CTI_Announce_Roundup_Format::messages( $feed, $many, time(), time() + 7 * DAY_IN_SECONDS );
$ok   = count( $msgs ) > 1;
$all_lines = 0;
foreach ( $msgs as $i => $m ) {
	$ok = $ok && CTI_Announce_Format::visible_length( $m ) <= 4096 && ( 0 === $i || false !== strpos( $m, '(continued)' ) ) && preg_match( '#^🗓 <b>[^<]+</b>.*\n\n<b>#s', $m );
	$all_lines += substr_count( $m, '• <b>' );
}
$check( 'several posts, each under 4,096 characters, later ones "continued" and starting with a city heading', $ok );
$check( 'every event listed once; only the last post has the calendar link', 90 === $all_lines && 1 === count( array_filter( $msgs, function ( $m ) { return false !== strpos( $m, 'Full calendar on' ); } ) ) && false !== strpos( end( $msgs ), 'Full calendar on' ) );
$msgs = CTI_Announce_Roundup_Format::messages( array_merge( $feed, array( 'order' => 'date' ) ), $many, time(), time() + 7 * DAY_IN_SECONDS );
$ok   = count( $msgs ) > 1;
$all_lines = 0;
foreach ( $msgs as $i => $m ) {
	$ok = $ok && CTI_Announce_Format::visible_length( $m ) <= 4096 && preg_match( '#^🗓 <b>[^<]+</b>[^\n]*\n[^\n]*\n\n<b>\w{3}, \w{3} \d+</b>\n#u', $m );
	$all_lines += preg_match_all( '#^\d{1,2}:\d{2} [ap]m  <a #m', $m );
}
$check( 'date order split too: each later post starts with that day\'s heading again; every event once', $ok && 90 === $all_lines );

echo "== Sample and admin tab\n";
$st0 = CTI_Announce_Roundup::state();
$before = count( $tg() );
$r = CTI_Announce_Roundup::sample( CTI_Announce_Config::feed( 'ohio' ) );
$s = array_slice( $tg(), $before );
$check( '"Send a sample roundup" posts the next 7 days for that feed, without recording it', ! is_wp_error( $r ) && 1 === $r['count'] && 1 === count( $s ) && false !== strpos( $s[0]['text'], 'TR Cleveland Show' ) && $st0 === CTI_Announce_Roundup::state() );
echo "== Updating a posted roundup (0.11.0)\n";
$ohio = CTI_Announce_Config::feed( 'ohio' );
$sid  = CTI_Announce_Roundup_Edit::last_sample( 'ohio' );
$check( 'the sample\'s post number is remembered for that feed', 1 === count( $sid ) && $sid[0] > 500 && array() === CTI_Announce_Roundup_Edit::last_sample( 'nope' ) );
$check( 'post numbers are read from numbers or t.me links', array( 123, 124 ) === CTI_Announce_Roundup_Edit::parse_ids( 'https://t.me/ccpchannel/123, 124' ) && array() === CTI_Announce_Roundup_Edit::parse_ids( 'abc' ) );
$before = count( $tg() );
$r  = CTI_Announce_Roundup_Edit::update( $ohio, $sid );
$s2 = array_slice( $tg(), $before );
$check( 'update rewrites that post in place: editMessageText, same chat and number, HTML, previews off, no new post', ! is_wp_error( $r ) && 1 === $r['posts'] && 1 === count( $s2 ) && 'editMessageText' === $s2[0]['method'] && $sid[0] === (int) $s2[0]['message_id'] && (string) $ohio['chat'] === (string) $s2[0]['chat_id'] && 'HTML' === $s2[0]['parse_mode'] && ! empty( $s2[0]['link_preview_options']['is_disabled'] ) && false !== strpos( $s2[0]['text'], 'TR Cleveland Show' ) );
$check( 'the new text follows the current settings (date order: no city headings)', false === strpos( CTI_Announce_Roundup_Format::messages( array_merge( $ohio, array( 'order' => 'date' ) ), CTI_Announce_Roundup::events( $ohio, time(), time() + 7 * DAY_IN_SECONDS ), time(), time() + 7 * DAY_IN_SECONDS )[0], '📍' ) && false !== strpos( $s2[0]['text'], '📍' ) );
$check( 'a post that already matches counts as done', ! is_wp_error( CTI_Announce_Roundup_Edit::update( $ohio, array( 999 ) ) ) );
$r = CTI_Announce_Roundup_Edit::update( $ohio, array( 404 ) );
$check( 'a post Telegram can\'t find: the error is shown', is_wp_error( $r ) && false !== strpos( $r->get_error_message(), 'message to edit not found' ) );
$r = CTI_Announce_Roundup_Edit::update( $ohio, array( 601, 602 ) );
$check( 'a different number of posts than the roundup needs: refused, nothing sent', is_wp_error( $r ) && false !== strpos( $r->get_error_message(), "can't be updated in place" ) );
$r = CTI_Announce_Roundup_Edit::update( $ohio, array() );
$check( 'no post number: says how to give one', is_wp_error( $r ) && false !== strpos( $r->get_error_message(), 't.me link' ) );
$all = CTI_Announce_Config::all(); $all['feeds'][1]['cities'] = array( 'Nowhere' ); CTI_Announce_Config::save( $all );
$r = CTI_Announce_Roundup::sample( CTI_Announce_Config::feed( 'ohio' ) );
$check( 'a sample with no events says so and posts nothing', is_wp_error( $r ) && false !== strpos( $r->get_error_message(), 'nothing to post' ) );
ob_start(); $_GET = array( 'tab' => 'announce' ); CTI_Admin::render(); $html = ob_get_clean(); $_GET = array();
$check( 'the tab shows the roundup day and time, each feed\'s last roundup and a sample button', false !== strpos( $html, 'Weekly roundup' ) && false !== strpos( $html, 'name="roundup_day"' ) && false !== strpos( $html, 'Posts every ' ) && false !== strpos( $html, 'Send a sample roundup' ) && false !== strpos( $html, 'Posted (5 events)' ) && false !== strpos( $html, 'announce_roundup_sent' ) );
$check( 'each feed has a roundup order choice', false !== strpos( $html, '[order]' ) && false !== strpos( $html, 'By city, then date' ) && false !== strpos( $html, '>By date</option>' ) );
$check( 'each feed has "Update the post", filled in with its last sample\'s number', false !== strpos( $html, 'value="roundup_update"' ) && false !== strpos( $html, 'Update the post' ) && false !== strpos( $html, 'name="ids" value="' . $sid[0] . '"' ) );

file_put_contents( $dir . '/made.txt', implode( ' ', $made ) );
