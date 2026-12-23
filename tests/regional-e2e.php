<?php
// Run by regional-e2e.sh through `wp eval-file`. Prints one "<0|1> <label>" line per check.
// Calendar feeds, the bar guide and city pages (CEC 1.59.0).
wp_set_current_user( 1 );
$check = function ( $label, $pass ) { echo ( $pass ? 1 : 0 ) . " $label\n"; };

// Fake calendar answers for https://feeds.test/* (no network).
$GLOBALS['rg_ics'] = array();
add_filter( 'pre_http_request', function ( $pre, $args, $url ) {
	if ( 0 !== strpos( $url, 'https://feeds.test/' ) ) {
		return $pre;
	}
	$body = isset( $GLOBALS['rg_ics'][ $url ] ) ? $GLOBALS['rg_ics'][ $url ] : null;
	if ( null === $body ) {
		return array( 'headers' => array(), 'body' => 'nope', 'response' => array( 'code' => 404, 'message' => 'Not Found' ), 'cookies' => array(), 'filename' => null );
	}
	return array( 'headers' => array(), 'body' => $body, 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array(), 'filename' => null );
}, 10, 3 );
add_filter( 'http_request_host_is_external', '__return_true' );

$d   = function ( $days, $time ) { return gmdate( 'Ymd', strtotime( current_time( 'Y-m-d' ) . " +$days days" ) ) . 'T' . $time; };
$ics = function ( $events ) {
	$s = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//RG//EN\r\n";
	foreach ( $events as $e ) {
		$s .= "BEGIN:VEVENT\r\nUID:{$e[0]}\r\nSUMMARY:{$e[1]}\r\nDTSTART;TZID=America/New_York:{$e[2]}\r\nDTEND;TZID=America/New_York:{$e[3]}\r\nLOCATION:{$e[4]}\r\nDESCRIPTION:Come out\r\nURL:https://example.org/{$e[0]}\r\nEND:VEVENT\r\n";
	}
	return $s . "END:VCALENDAR\r\n";
};
$mails = function () { $f = ABSPATH . 'wp-content/mail.log'; return file_exists( $f ) ? substr_count( file_get_contents( $f ), 'New event' ) : 0; };

// Clean slate.
foreach ( get_posts( array( 'post_type' => 'cec_event', 'post_status' => 'any', 'posts_per_page' => -1, 's' => 'RG ' ) ) as $p ) { wp_delete_post( $p->ID, true ); }
delete_option( CEC_Feed_Sources::OPTION ); delete_option( CEC_Feed_Sources::LOG );
global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->prefix}cec_subscribers WHERE email LIKE 'rg-%'" );
$wpdb->insert( $wpdb->prefix . 'cec_subscribers', array( 'email' => 'rg-fan@example.com', 'target' => 'all', 'confirmed' => 1, 'token' => 'rgtok', 'created_at' => current_time( 'mysql' ) ) );
$org = wp_insert_term( 'RG Center', 'cec_partner_org' ); $org = is_wp_error( $org ) ? (int) $org->get_error_data() : (int) $org['term_id'];

echo "== Feeds: adding\n";
$check( 'http link refused', is_wp_error( CEC_Feed_Sources::add( array( 'url' => 'http://feeds.test/a.ics' ) ) ) );
$check( 'not a link refused', is_wp_error( CEC_Feed_Sources::add( array( 'url' => 'stonewall' ) ) ) );
$id = CEC_Feed_Sources::add( array( 'label' => 'RG Center', 'url' => 'webcal://feeds.test/a.ics', 'org_id' => $org, 'days' => 30 ) );
$check( 'webcal link accepted as https', is_string( $id ) && 'https://feeds.test/a.ics' === CEC_Feed_Sources::get( $id )['url'] );
$check( 'same link twice refused', is_wp_error( CEC_Feed_Sources::add( array( 'url' => 'https://feeds.test/a.ics' ) ) ) );
$check( 'daily check scheduled', (bool) wp_next_scheduled( CEC_Feed_Sources::HOOK ) );

echo "== Feeds: reading\n";
// An event the calendar already has (added by hand), to be recognized.
$hand = wp_insert_post( array( 'post_type' => 'cec_event', 'post_status' => 'publish', 'post_title' => 'RG Queer Yoga', 'post_content' => 'x' ) );
update_post_meta( $hand, '_cec_start', gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' +5 days' ) ) . 'T18:00' );
$m0 = $mails();
$GLOBALS['rg_ics']['https://feeds.test/a.ics'] = $ics( array(
	array( 'rg-1', 'RG Book Club', $d( 3, '180000' ), $d( 3, '200000' ), '1160 N High St\, Columbus\, OH 43201' ),
	array( 'rg-2', 'RG Game Night', $d( 10, '190000' ), $d( 10, '220000' ), '1160 N High St\, Columbus\, OH 43201' ),
	array( 'rg-3', 'RG Queer Yoga!', $d( 5, '180000' ), $d( 5, '190000' ), 'Columbus' ),
	array( 'rg-old', 'RG Last Year', gmdate( 'Ymd', strtotime( '-20 days' ) ) . 'T180000', gmdate( 'Ymd', strtotime( '-20 days' ) ) . 'T190000', 'x' ),
	array( 'rg-far', 'RG Far Away', $d( 90, '180000' ), $d( 90, '190000' ), 'x' ),
) );
$r = CEC_Feed_Sources::run( $id );
$check( '2 added (past, too-far and duplicate left out): ' . wp_json_encode( $r ), 2 === $r['created'] && 1 === $r['duplicates'] );
$book = get_posts( array( 'post_type' => 'cec_event', 'post_status' => 'any', 'title' => 'RG Book Club', 'fields' => 'ids' ) );
$book = $book ? (int) $book[0] : 0;
$check( 'added pending, never published', $book && 'pending' === get_post_status( $book ) );
$check( 'start, end and address saved', 0 === strpos( get_post_meta( $book, '_cec_start', true ), substr( $d( 3, '' ), 0, 4 ) ) && false !== strpos( get_post_meta( $book, '_cec_end', true ), 'T20:00' ) && false !== strpos( get_post_meta( $book, '_cec_venue_custom_address', true ), 'High St' ) );
$check( 'linked to the feed\'s organization', in_array( $org, wp_get_post_terms( $book, 'cec_partner_org', array( 'fields' => 'ids' ) ), true ) );
$check( 'note for the reviewer names the feed', false !== strpos( implode( ' ', (array) get_post_meta( $book, '_cec_intake_notes', true ) ), 'RG Center calendar feed' ) );
$check( 'event link kept as more info and source', 'https://example.org/rg-1' === get_post_meta( $book, '_cec_more_info_url', true ) && 'https://example.org/rg-1' === get_post_meta( $book, '_cec_source_url', true ) );
$check( 'no email sent', $mails() === $m0 );
$log = wp_json_encode( CEC_Feed_Sources::log_rows() );
$check( 'log says the duplicate was skipped, naming the event', false !== strpos( $log, 'already has it as event #' . $hand ) );
$check( 'feed row shows the last check', '' !== CEC_Feed_Sources::get( $id )['last_run'] && false !== strpos( CEC_Feed_Sources::get( $id )['last_result'], '2 added' ) );

$r = CEC_Feed_Sources::run( $id );
$check( 'second check adds nothing: ' . wp_json_encode( $r ), 0 === $r['created'] && 0 === $r['updated'] && 2 === $r['skipped'] );
$GLOBALS['rg_ics']['https://feeds.test/a.ics'] = str_replace( 'RG Book Club', 'RG Book Club (moved)', $GLOBALS['rg_ics']['https://feeds.test/a.ics'] );
$r = CEC_Feed_Sources::run( $id );
$check( 'a pending event the feed changed is updated', 1 === $r['updated'] && 'RG Book Club (moved)' === get_the_title( $book ) );
wp_update_post( array( 'ID' => $book, 'post_status' => 'publish' ) );
$GLOBALS['rg_ics']['https://feeds.test/a.ics'] = str_replace( 'RG Book Club (moved)', 'RG Book Club (again)', $GLOBALS['rg_ics']['https://feeds.test/a.ics'] );
CEC_Feed_Sources::run( $id );
$check( 'a published event is left alone', 'RG Book Club (moved)' === get_the_title( $book ) );

echo "== Feeds: failures go in the log\n";
$bad = CEC_Feed_Sources::add( array( 'label' => 'RG Gone', 'url' => 'https://feeds.test/gone.ics' ) );
$check( '404 reported as an error', is_wp_error( CEC_Feed_Sources::run( $bad ) ) && 'error' === CEC_Feed_Sources::log_rows()[0]['level'] && false !== strpos( CEC_Feed_Sources::log_rows()[0]['message'], '404' ) );
$GLOBALS['rg_ics']['https://feeds.test/page.ics'] = '<html>hello</html>';
$page = CEC_Feed_Sources::add( array( 'label' => 'RG Page', 'url' => 'https://feeds.test/page.ics' ) );
$check( 'a web page instead of a calendar reported', is_wp_error( CEC_Feed_Sources::run( $page ) ) && false !== strpos( CEC_Feed_Sources::log_rows()[0]['message'], 'did not return a calendar' ) );
CEC_Feed_Sources::set_active( $page, false );
$check( 'paused feed marked inactive', empty( CEC_Feed_Sources::get( $page )['active'] ) );
CEC_Feed_Sources::remove( $page );
$check( 'removed feed gone, others stay', null === CEC_Feed_Sources::get( $page ) && null !== CEC_Feed_Sources::get( $id ) );
ob_start(); CEC_Feed_Sources_Admin::render(); $html = ob_get_clean();
$check( 'admin page lists the calendars and the log', false !== strpos( $html, 'RG Center' ) && false !== strpos( $html, 'already has it as event' ) && false !== strpos( $html, 'Check now' ) );
wp_set_current_user( 0 ); ob_start(); CEC_Feed_Sources_Admin::render(); $anon = ob_get_clean(); wp_set_current_user( 1 );
$check( 'admin page shows nothing to non-admins', '' === $anon );

echo "== Bar guide\n";
$mk = function ( $name, $city, $region ) {
	$t = wp_insert_term( $name, 'cec_venue' ); $t = is_wp_error( $t ) ? (int) $t->get_error_data() : (int) $t['term_id'];
	update_term_meta( $t, 'cec_city', $city ); update_term_meta( $t, 'cec_region', $region ); update_term_meta( $t, 'cec_address', '1 Main St' );
	return $t;
};
$v1 = $mk( 'RG Tavern', 'Akron', 'OH' ); $v2 = $mk( 'RG Lounge', 'Dayton', 'Ohio' ); $v3 = $mk( 'RG Hidden', 'Akron', 'OH' ); $v4 = $mk( 'RG Detroit Bar', 'Detroit', 'MI' );
$check( 'non-https link refused', is_wp_error( CEC_Venue_Guide::update( $v1, array( 'website' => 'http://rg.example' ) ) ) );
$check( 'unknown kind refused', is_wp_error( CEC_Venue_Guide::update( $v1, array( 'kind' => 'castle' ) ) ) );
CEC_Venue_Guide::update( $v1, array( 'listed' => true, 'kind' => 'bar', 'summary' => 'Neighborhood bar <b>with</b> drag.', 'website' => 'https://rg.example', 'instagram' => 'https://instagram.com/rg' ) );
CEC_Venue_Guide::update( $v2, array( 'listed' => true, 'kind' => 'club' ) );
CEC_Venue_Guide::update( $v4, array( 'listed' => true ) );
$ev = wp_insert_post( array( 'post_type' => 'cec_event', 'post_status' => 'publish', 'post_title' => 'RG Bear Night', 'post_content' => 'x' ) );
update_post_meta( $ev, '_cec_start', gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' +4 days' ) ) . 'T21:00' );
wp_set_object_terms( $ev, array( $v1 ), 'cec_venue' );
$g = do_shortcode( '[cec_venue_guide layout="list"]' );
$check( 'Ohio places listed, grouped by city (Akron before Dayton)', false !== strpos( $g, 'RG Tavern' ) && false !== strpos( $g, 'RG Lounge' ) && strpos( $g, '>Akron<' ) < strpos( $g, '>Dayton<' ) );
$check( 'unlisted and out-of-state places left out', false === strpos( $g, 'RG Hidden' ) && false === strpos( $g, 'RG Detroit Bar' ) );
$check( 'kind, address, description (tags stripped) and links shown', false !== strpos( $g, 'Bar</span>' ) && false !== strpos( $g, '1 Main St, Akron' ) && false !== strpos( $g, 'Neighborhood bar with drag.' ) && false !== strpos( $g, 'https://instagram.com/rg' ) );
$check( 'next event at the place shown', false !== strpos( $g, 'RG Bear Night' ) );
$check( 'region="" lists every state', false !== strpos( do_shortcode( '[cec_venue_guide region="" layout="list"]' ), 'RG Detroit Bar' ) );
$check( 'guide CSS enqueued', wp_style_is( 'cec-guide', 'enqueued' ) );

echo "== City pages\n";
$at = function ( $title, $days, $time, $venue, $mode = 'in_person' ) {
	$p = wp_insert_post( array( 'post_type' => 'cec_event', 'post_status' => 'publish', 'post_title' => $title, 'post_content' => 'x' ) );
	update_post_meta( $p, '_cec_start', gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . " +$days days" ) ) . 'T' . $time );
	update_post_meta( $p, '_cec_location_mode', $mode );
	if ( $venue ) { wp_set_object_terms( $p, array( $venue ), 'cec_venue' ); }
	return $p;
};
$at( 'RG Dayton Drag', 2, '22:00', $v2 );
$at( 'RG Akron Online', 3, '20:00', $v1, 'online' );
$root = $at( 'RG Weekly Karaoke', 1, '21:00', $v1 );
update_post_meta( $root, '_cec_recurrence_rule', 'weekly' ); update_post_meta( $root, '_cec_recurrence_until', gmdate( 'Y-m-d', strtotime( '+40 days' ) ) );
CEC_Recurrence::update_series( $root );
$c = do_shortcode( '[cec_city_page city="Akron" region="OH"]' );
$check( 'Akron page lists Akron events', false !== strpos( $c, 'RG Bear Night' ) && false !== strpos( $c, 'RG Weekly Karaoke' ) );
// 1.64.0: the bars' detail cards list each bar's own next events, so
// check the city's event list (everything before the calendar link).
$list = substr( $c, 0, (int) strpos( $c, 'cec-city-more' ) );
$check( 'other cities and online events left out', false === strpos( $c, 'RG Dayton Drag' ) && false === strpos( $list, 'RG Akron Online' ) );
$check( 'weekly series listed once, marked Repeats', 1 === substr_count( $list, 'RG Weekly Karaoke' ) && false !== strpos( $list, 'Repeats' ) );
$check( 'link to the calendar filtered to the city', false !== strpos( $c, 'cec_city=Akron' ) && false !== strpos( $c, 'cec_region=Ohio' ) );
$check( 'city\'s bars from the guide', false !== strpos( $c, 'Bars and places in Akron' ) && false !== strpos( $c, 'RG Tavern' ) && false === strpos( $c, 'RG Lounge' ) );
$check( 'empty city says so', false !== strpos( do_shortcode( '[cec_city_page city="Toledo"]' ), 'Nothing on the calendar in Toledo yet' ) );
$check( 'no city, no output', '' === do_shortcode( '[cec_city_page]' ) );

echo "== Repeating calendar entries (1.61.0)\n";
$old_tz = get_option( 'timezone_string' ); update_option( 'timezone_string', 'America/New_York' );
$ny  = new DateTimeZone( 'America/New_York' );
$mkev = function ( $start, $rrule, $ex = array() ) use ( $ny ) {
	$s = new DateTime( $start, $ny );
	return array( 'title' => 'RG Rule', 'uid' => 'rule', 'start' => $s, 'end' => ( clone $s )->modify( '+3 hours' ), 'all_day' => false, 'timezone' => 'America/New_York', 'rrule' => $rrule, 'exdates' => $ex, 'repeats' => true );
};
$dates = function ( $list ) { return implode( ',', array_map( function ( $e ) { return $e['start']->format( 'm-d H:i' ); }, $list ) ); };
$win = function ( $a, $b ) use ( $ny ) { return array( new DateTime( $a, $ny ), new DateTime( $b, $ny ) ); };
list( $f, $t ) = $win( '2026-03-01 00:00', '2026-03-31 23:59' );
$r = CEC_Ics_Rrule::occurrences( $mkev( '2026-01-01 19:00', 'FREQ=WEEKLY;BYDAY=TH' ), $f, $t );
$check( 'weekly Thursdays in March, still 7 pm after the clock change: ' . $dates( $r ), '03-05 19:00,03-12 19:00,03-19 19:00,03-26 19:00' === $dates( $r ) );
$check( 'end moves with each date', '22:00' === $r[0]['end']->format( 'H:i' ) && '03-05' === $r[0]['end']->format( 'm-d' ) );
$r = CEC_Ics_Rrule::occurrences( $mkev( '2026-01-01 19:00', 'FREQ=WEEKLY;BYDAY=TH', array( '2026-03-12T19:00' ) ), $f, $t );
$check( 'cancelled date (EXDATE) left out', '03-05 19:00,03-19 19:00,03-26 19:00' === $dates( $r ) );
$r = CEC_Ics_Rrule::occurrences( $mkev( '2026-01-01 19:00', 'FREQ=WEEKLY;INTERVAL=2;BYDAY=TH' ), $f, $t );
$check( 'every other Thursday: ' . $dates( $r ), '03-12 19:00,03-26 19:00' === $dates( $r ) );
$r = CEC_Ics_Rrule::occurrences( $mkev( '2026-01-01 19:00', 'FREQ=WEEKLY;BYDAY=TH;COUNT=10' ), $f, $t );
$check( 'COUNT=10 stops after the 10th date (Mar 5)', '03-05 19:00' === $dates( $r ) );
$r = CEC_Ics_Rrule::occurrences( $mkev( '2026-01-01 19:00', 'FREQ=WEEKLY;BYDAY=TH;UNTIL=20260318T235959Z' ), $f, $t );
$check( 'UNTIL stops on time', '03-05 19:00,03-12 19:00' === $dates( $r ) );
list( $f, $t ) = $win( '2026-01-01 00:00', '2026-04-30 23:59' );
$r = CEC_Ics_Rrule::occurrences( $mkev( '2026-01-11 18:00', 'FREQ=MONTHLY;BYDAY=2SU' ), $f, $t );
$check( 'second Sunday each month: ' . $dates( $r ), '01-11 18:00,02-08 18:00,03-08 18:00,04-12 18:00' === $dates( $r ) );
$r = CEC_Ics_Rrule::occurrences( $mkev( '2026-01-30 21:00', 'FREQ=MONTHLY;BYDAY=-1FR' ), $f, $t );
$check( 'last Friday each month: ' . $dates( $r ), '01-30 21:00,02-27 21:00,03-27 21:00,04-24 21:00' === $dates( $r ) );
$r = CEC_Ics_Rrule::occurrences( $mkev( '2026-01-31 20:00', 'FREQ=MONTHLY' ), $f, $t );
$check( 'monthly on the 31st skips short months: ' . $dates( $r ), '01-31 20:00,03-31 20:00' === $dates( $r ) );
$r = CEC_Ics_Rrule::occurrences( $mkev( '2026-01-15 20:00', 'FREQ=MONTHLY;BYMONTHDAY=-1' ), $f, $t );
$check( 'last day of each month: ' . $dates( $r ), '01-31 20:00,02-28 20:00,03-31 20:00,04-30 20:00' === $dates( $r ) );
list( $f, $t ) = $win( '2026-01-01 00:00', '2028-12-31 23:59' );
$r = CEC_Ics_Rrule::occurrences( $mkev( '2024-01-19 12:00', 'FREQ=YEARLY;BYDAY=3FR;BYMONTH=1' ), $f, $t );
$check( 'yearly third Friday of January: ' . $dates( $r ), '01-16 12:00,01-15 12:00,01-21 12:00' === $dates( $r ) );
$check( 'unreadable rule refused', is_wp_error( CEC_Ics_Rrule::occurrences( $mkev( '2026-01-01 19:00', 'FREQ=MONTHLY;BYDAY=TH;BYSETPOS=-1' ), $f, $t ) ) );

// A feed with a weekly night, one cancelled date and one changed date.
$w0 = new DateTime( 'next thursday 19:00', $ny ); $w0->modify( '-14 days' );
$wd = function ( $weeks, $time = '190000' ) use ( $w0 ) { return ( clone $w0 )->modify( "+$weeks weeks" )->format( 'Ymd' ) . 'T' . $time; };
$GLOBALS['rg_ics']['https://feeds.test/weekly.ics'] = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nBEGIN:VEVENT\r\nUID:rg-weekly\r\nSUMMARY:RG Thursday Social\r\nDTSTART;TZID=America/New_York:" . $wd( 0 ) . "\r\nDTEND;TZID=America/New_York:" . $wd( 0, '220000' ) . "\r\nRRULE:FREQ=WEEKLY;BYDAY=TH\r\nEXDATE;TZID=America/New_York:" . $wd( 3 ) . "\r\nLOCATION:RG Saloon\r\nEND:VEVENT\r\nBEGIN:VEVENT\r\nUID:rg-weekly\r\nRECURRENCE-ID;TZID=America/New_York:" . $wd( 4 ) . "\r\nSUMMARY:RG Thursday Social (holiday party)\r\nDTSTART;TZID=America/New_York:" . $wd( 4, '200000' ) . "\r\nDTEND;TZID=America/New_York:" . $wd( 4, '230000' ) . "\r\nLOCATION:RG Saloon\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
$wk = CEC_Feed_Sources::add( array( 'label' => 'RG Weekly', 'url' => 'https://feeds.test/weekly.ics', 'days' => 30 ) );
$m0 = $mails();
$r  = CEC_Feed_Sources::run( $wk );
$got = get_posts( array( 'post_type' => 'cec_event', 'post_status' => 'any', 'posts_per_page' => -1, 's' => 'RG Thursday Social', 'orderby' => 'meta_value', 'meta_key' => '_cec_start', 'order' => 'ASC' ) );
$starts = array_map( function ( $p ) { return substr( get_post_meta( $p->ID, '_cec_start', true ), 5 ) . ' ' . $p->post_title; }, $got );
$check( 'weekly feed entry brought in date by date (cancelled date out, changed date once at its new time): ' . implode( '; ', $starts ), count( $got ) >= 3 && count( $got ) <= 5 && ! in_array( false, array_map( function ( $p ) { return 'pending' === $p->post_status; }, $got ), true ) && 1 === count( array_filter( $starts, function ( $x ) { return false !== strpos( $x, 'holiday party' ) && false !== strpos( $x, 'T20:00' ); } ) ) && 0 === count( array_filter( $starts, function ( $x ) use ( $wd ) { $d = substr( $wd( 3 ), 4, 2 ) . '-' . substr( $wd( 3 ), 6, 2 ); return 0 === strpos( $x, $d ); } ) ) && 0 === count( array_filter( $starts, function ( $x ) use ( $wd ) { $d = substr( $wd( 4 ), 4, 2 ) . '-' . substr( $wd( 4 ), 6, 2 ) . 'T19:00'; return 0 === strpos( $x, $d ); } ) ) );
$r2 = CEC_Feed_Sources::run( $wk );
$check( 'second check adds no copies', 0 === $r2['created'] );
$check( 'no email from the weekly feed', $mails() === $m0 );
update_option( 'timezone_string', $old_tz );

// Clean up.
foreach ( get_posts( array( 'post_type' => 'cec_event', 'post_status' => 'any', 'posts_per_page' => -1, 's' => 'RG ' ) ) as $p ) { wp_delete_post( $p->ID, true ); }
foreach ( get_posts( array( 'post_type' => 'cec_event', 'post_status' => 'any', 'posts_per_page' => -1, 'meta_key' => '_cec_recurrence_parent_id', 'meta_value' => $root ) ) as $p ) { wp_delete_post( $p->ID, true ); }
foreach ( array( $v1, $v2, $v3, $v4 ) as $t ) { wp_delete_term( $t, 'cec_venue' ); }
wp_delete_term( $org, 'cec_partner_org' );
delete_option( CEC_Feed_Sources::OPTION ); delete_option( CEC_Feed_Sources::LOG );
$wpdb->query( "DELETE FROM {$wpdb->prefix}cec_subscribers WHERE email LIKE 'rg-%'" );
