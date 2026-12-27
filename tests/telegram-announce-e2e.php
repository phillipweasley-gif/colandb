<?php
// Run by telegram-announce-e2e.sh through `wp eval-file`. One "<0|1> <label>" line per check.
// Posting newly published events to Telegram (colandb-telegram-intake 0.5.0 + CEC 1.68.0).
wp_set_current_user( 1 );
$check = function ( $label, $pass ) { echo ( $pass ? 1 : 0 ) . " $label\n"; };
$dir   = getenv( 'MOCK_DIR' );
$tg    = function () use ( $dir ) { // sendMessage / sendPhoto calls so far: [ params + method ]
	$out = array();
	foreach ( file_exists( $dir . '/telegram.log' ) ? file( $dir . '/telegram.log' ) : array() as $line ) {
		if ( preg_match( '/^(sendMessage|sendPhoto) (.*)$/', $line, $m ) ) {
			$out[] = array_merge( json_decode( $m[2], true ), array( 'method' => $m[1] ) );
		}
	}
	return $out;
};
$body = function ( $m ) { return isset( $m['caption'] ) ? $m['caption'] : $m['text']; };
global $wpdb;
$T     = CTI_Announce_Queue::table();
$day   = function ( $n ) { return gmdate( 'Y-m-d', strtotime( "+$n days" ) ); };
$made  = array();
$mk    = function ( $title, $city, $region, $extra = array() ) use ( $day, &$made ) {
	$id = CEC_Intake_API::create_event( array_merge( array( 'cec_title' => $title, 'cec_start' => $day( 10 ) . 'T20:00', 'cec_end' => $day( 10 ) . 'T23:00', 'cec_location_mode' => 'in_person', 'cec_venue_custom_address' => '123 Main St', 'cec_venue_custom_city' => $city, 'cec_venue_custom_region' => $region, 'cec_venue_custom_country' => 'United States', 'cec_admission_status' => 'free_confirmed', 'author_id' => 1 ), $extra ) );
	$made[] = $id;
	return $id;
};
$publish = function ( $id ) { wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) ); };
$row     = function ( $feed, $id ) { return CTI_Announce_Queue::row( $feed, $id ); };
$age     = function () use ( $wpdb, $T ) { $wpdb->query( "UPDATE $T SET queued_at = '" . gmdate( 'Y-m-d H:i:s', time() - 3600 ) . "' WHERE status = 'queued'" ); };

echo "== Setup\n";
$check( 'the announcements table exists (DB version 2)', 2 === (int) get_option( CTI_Install::DB_OPTION ) && $wpdb->get_var( "SELECT COUNT(*) FROM $T" ) !== null );
$def = CTI_Announce_Config::feeds();
$check( 'defaults: Columbus and Rest of Ohio feeds, both off, Event Board chat', 2 === count( $def ) && 'columbus' === $def[0]['key'] && array( 'Columbus' ) === $def[0]['cities'] && array( 'Columbus' ) === $def[1]['except'] && ! $def[0]['on'] && ! $def[1]['on'] && '-1005948263292' === $def[0]['chat'] );

$off = $mk( 'TA Off Columbus', 'Columbus', 'OH' );
$publish( $off );
$check( 'feeds off: publishing queues nothing', 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM $T" ) );

// Settings through the admin save path.
$_POST = array(
	'feeds'        => array(
		array( 'key' => 'columbus', 'on' => '1', 'label' => 'Columbus', 'chat' => '-1001234500001', 'topic' => '12', 'region' => 'Ohio', 'cities' => 'Columbus', 'except' => '' ),
		array( 'key' => 'ohio', 'on' => '1', 'label' => 'Rest of Ohio', 'chat' => 't.me/colb_ohio', 'topic' => '', 'region' => 'Ohio', 'cities' => '', 'except' => 'Columbus' ),
		array( 'key' => '', 'label' => 'Broken', 'on' => '1', 'chat' => '-1009999999999', 'region' => 'Kentucky' ),
		array( 'key' => '', 'label' => '', 'chat' => '' ),
	),
	'wait_minutes' => '2',
);
CTI_Announce_Admin::save();
$_POST = array();
$f = CTI_Announce_Config::feeds();
$check( 'saved: three feeds, the blank row dropped, a key made for the new one', 3 === count( $f ) && 'broken' === $f[2]['key'] );
$check( 'saved: topic number, t.me link turned into @username, lists split', 12 === $f[0]['topic'] && '@colb_ohio' === $f[1]['chat'] && 0 === $f[1]['topic'] && array( 'Columbus' ) === $f[1]['except'] );
$check( 'saved: wait 2 minutes', 120 === CTI_Announce_Config::wait() );

echo "== Matching\n";
$ev = function ( $c, $r, $mode = 'in_person' ) { return array( 'city' => $c, 'region' => $r, 'location_mode' => $mode ); };
$check( 'Columbus, Ohio fits Columbus, not Rest of Ohio', CTI_Announce_Match::fits( $ev( 'Columbus', 'Ohio' ), $f[0] ) && ! CTI_Announce_Match::fits( $ev( 'Columbus', 'Ohio' ), $f[1] ) );
$check( 'Cleveland, Ohio fits Rest of Ohio, not Columbus', ! CTI_Announce_Match::fits( $ev( 'Cleveland', 'Ohio' ), $f[0] ) && CTI_Announce_Match::fits( $ev( 'Cleveland', 'Ohio' ), $f[1] ) );
$check( 'Columbus, Indiana fits neither', ! CTI_Announce_Match::fits( $ev( 'Columbus', 'Indiana' ), $f[0] ) && ! CTI_Announce_Match::fits( $ev( 'Columbus', 'Indiana' ), $f[1] ) );
$check( 'an online event (no place) fits neither', ! CTI_Announce_Match::fits( $ev( '', '' ), $f[0] ) && ! CTI_Announce_Match::fits( $ev( '', '' ), $f[1] ) );
$check( 'city names match without regard to case', CTI_Announce_Match::fits( $ev( 'COLUMBUS', 'ohio' ), $f[0] ) );

echo "== Publishing queues the event for the right feeds\n";
$c1 = $mk( 'TA Columbus R&B <3 & "Lace" Night', 'Columbus', 'OH', array( 'cec_admission_status' => 'paid', 'cec_price_amount' => 15, 'cec_host_org_name' => 'Test Host Crew', 'cec_rsvp_url' => 'https://tickets.example.com/lace-night?utm=x', 'cec_description' => 'A night of lace and leather with DJs and a dance floor.' ) );
// The flyer (event picture).
$img = wp_insert_attachment( array( 'post_mime_type' => 'image/jpeg', 'post_title' => 'TA flyer', 'post_status' => 'inherit' ), 'ta-flyer.jpg' );
update_post_meta( $img, '_wp_attached_file', 'ta-flyer.jpg' );
set_post_thumbnail( $c1, $img );
$check( 'a pending event is not queued', 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM $T" ) );
$publish( $c1 );
$pub = cec_get_public_event( $c1 );
$check( 'CEC public API now gives city, state, country and image_url', 'Columbus' === $pub['city'] && 'Ohio' === $pub['region'] && 'United States' === $pub['country'] && array_key_exists( 'image_url', $pub ) && array_key_exists( 'location_detail', $pub ) );
$check( 'Columbus event queued for Columbus only', $row( 'columbus', $c1 ) && ! $row( 'ohio', $c1 ) && ! $row( 'broken', $c1 ) );
$cl = $mk( 'TA Cleveland Social', 'Cleveland', 'Ohio' );
$publish( $cl );
$check( 'Cleveland event queued for Rest of Ohio only', $row( 'ohio', $cl ) && ! $row( 'columbus', $cl ) );
$on = $mk( 'TA Online Talk', '', '', array( 'cec_location_mode' => 'online', 'cec_online_url' => 'https://example.com/zoom' ) );
$publish( $on );
$check( 'online event queued nowhere', ! $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $T WHERE event_id = %d", $on ) ) );
$q = $mk( 'TA Quiet Columbus', 'Columbus', 'Ohio', array( 'cec_announce' => false ) );
$publish( $q );
$check( 'published quietly (no subscriber email): still queued for Telegram', (bool) $row( 'columbus', $q ) );
// "Don't post this event to Telegram", ticked on the same click that publishes.
$nb = $mk( 'TA Box Ticked', 'Columbus', 'Ohio' );
$_POST = array( 'post_ID' => $nb, 'cti_no_telegram_nonce' => wp_create_nonce( 'cti_no_telegram' . $nb ), 'cti_no_telegram' => '1' );
$publish( $nb );
$check( '"Don\'t post to Telegram" ticked on the publishing click: not queued, and saved', ! $row( 'columbus', $nb ) && '1' === get_post_meta( $nb, '_cti_no_telegram', true ) );
$fb = $mk( 'TA Box Forged', 'Columbus', 'Ohio' );
$_POST = array( 'post_ID' => $fb, 'cti_no_telegram_nonce' => 'nope', 'cti_no_telegram' => '1' );
$publish( $fb );
$_POST = array();
$check( 'a forged box is ignored: queued', (bool) $row( 'columbus', $fb ) && '' === get_post_meta( $fb, '_cti_no_telegram', true ) );
$rb = $mk( 'TA Box Over REST', 'Columbus', 'Ohio' );
$req = new WP_REST_Request( 'POST', '/wp/v2/cec_event/' . $rb );
$req->set_param( 'cti_no_telegram', true );
$req->set_param( 'status', 'publish' );
$res = rest_do_request( $req );
$check( 'set over the REST API with the publish: not queued', 200 === $res->get_status() && '1' === get_post_meta( $rb, '_cti_no_telegram', true ) && ! $row( 'columbus', $rb ) );
ob_start(); CTI_Announce_Event_Box::render_box( get_post( $nb ) ); $box = ob_get_clean();
$check( 'the edit-screen box shows ticked', false !== strpos( $box, "checked='checked'" ) && false !== strpos( $box, "Don't post this event to Telegram" ) );
$rs = $mk( 'TA Weekly Columbus', 'Columbus', 'Ohio', array( 'cec_recurrence_rule' => 'weekly', 'cec_recurrence_until' => $day( 60 ) ) );
$publish( $rs );
$check( 'a weekly series is queued once, not once per date', 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM $T WHERE feed = 'columbus' AND event_id IN (SELECT ID FROM {$wpdb->posts} WHERE post_title = 'TA Weekly Columbus')" ) && $row( 'columbus', $rs ) );

echo "== Waiting, then one post for events published together\n";
$before = count( $tg() );
$check( 'nothing posts before the wait is over', 0 === CTI_Announce_Sender::run() && count( $tg() ) === $before );
$check( 'next_due_in reports the wait', CTI_Announce_Sender::next_due_in() > 60 );
$age();
$n    = CTI_Announce_Sender::run();
$sent = array_slice( $tg(), $before );
$col  = array_values( array_filter( $sent, function ( $m ) { return '-1001234500001' === $m['chat_id']; } ) );
$ohio = array_values( array_filter( $sent, function ( $m ) { return '@colb_ohio' === $m['chat_id']; } ) );
$check( 'five events posted, one post each: four to Columbus, one to Rest of Ohio', 5 === $n && 4 === count( $col ) && 1 === count( $ohio ) );
$check( 'posted in date order, into topic 12, HTML', 12 === $col[0]['message_thread_id'] && 'HTML' === $col[0]['parse_mode'] );
$lace = array_values( array_filter( $col, function ( $m ) use ( $body ) { return false !== strpos( $body( $m ), 'Lace' ); } ) );
$check( 'the event with a flyer is a photo post: the flyer, with the details as its caption', 1 === count( $lace ) && 'sendPhoto' === $lace[0]['method'] && false !== strpos( $lace[0]['photo'], 'ta-flyer.jpg' ) );
$cap = $lace ? $lace[0]['caption'] : '';
$check( 'title escaped for Telegram HTML', false !== strpos( $cap, '<b>TA Columbus R&amp;B &lt;3 &amp; &quot;Lace&quot; Night</b>' ) && false === strpos( $cap, '<3' ) );
$order = array();
foreach ( array( '<b>TA Columbus', '📅 <b>Date:</b>', '⏰ <b>Time:</b> 8:00 pm – 11:00 pm', '🗺 <b>Address:</b> 123 Main St', '👥 <b>Host:</b> Test Host Crew', '💵 <b>Price:</b> $15', '🎟 <b>Tickets or info:</b> <a href="https://tickets.example.com/lace-night?utm=x">tickets.example.com/lace-night</a>', '📝 <b>About:</b> A night of lace', '🔗 <a href="' . get_permalink( $c1 ) . '">Full details on localhost</a>' ) as $part ) { $order[] = strpos( $cap, $part ); }
$check( 'details in the template order: title, date, time, venue, address, host, price, tickets, about, then the link', ! in_array( false, $order, true ) && $order === array_values( array_unique( $order ) ) && $order == ( function ( $o ) { sort( $o ); return $o; } )( $order ) );
$check( 'the caption fits Telegram\'s 1,024 characters', CTI_Announce_Format::visible_length( $cap ) <= 1024 );
$check( 'events without a picture are text posts with a large preview of their page', 'sendMessage' === $ohio[0]['method'] && get_permalink( $cl ) === $ohio[0]['link_preview_options']['url'] && ! isset( $ohio[0]['message_thread_id'] ) );
$check( 'no saved venue: no Venue line repeating the address', false === strpos( $ohio[0]['text'], 'Venue:' ) );
$check( 'Rest of Ohio post has the date, place, price and link', false !== strpos( $ohio[0]['text'], '<b>TA Cleveland Social</b>' ) && false !== strpos( $ohio[0]['text'], '🗺 <b>Address:</b> 123 Main St, Cleveland, Ohio, United States' ) && false !== strpos( $ohio[0]['text'], '💵 <b>Price:</b> Free' ) && false !== strpos( $ohio[0]['text'], date_i18n( 'l, F j, Y', strtotime( $day( 10 ) ) ) ) );
$check( 'rows marked Posted with the Telegram message id', 'sent' === $row( 'columbus', $c1 )['status'] && (int) $row( 'columbus', $c1 )['message_id'] > 500 && 'sent' === $row( 'ohio', $cl )['status'] );
$check( 'the log records each post', 5 === (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . CTI_Install::table( 'log' ) . " WHERE action = 'announce_sent'" ) );

echo "== Posted only once\n";
$before = count( $tg() );
wp_update_post( array( 'ID' => $c1, 'post_title' => 'TA Columbus Night (edited)' ) );
wp_update_post( array( 'ID' => $c1, 'post_status' => 'draft' ) );
$publish( $c1 );
$age();
CTI_Announce_Sender::run();
$check( 'edited, unpublished and published again: not posted a second time', count( $tg() ) === $before && 1 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $T WHERE event_id = %d", $c1 ) ) );

echo "== Checked again just before posting\n";
$u = $mk( 'TA Unpublished Before Post', 'Columbus', 'Ohio' ); $publish( $u ); wp_update_post( array( 'ID' => $u, 'post_status' => 'draft' ) );
$m = $mk( 'TA Moved To Dayton', 'Columbus', 'Ohio' ); $publish( $m ); update_post_meta( $m, '_cec_venue_custom_city', 'Dayton' );
$tl = $mk( 'TA Ticked After Publish', 'Columbus', 'Ohio' ); $publish( $tl ); update_post_meta( $tl, '_cti_no_telegram', '1' );
$p = $mk( 'TA Past', 'Columbus', 'Ohio', array( 'cec_start' => gmdate( 'Y-m-d', strtotime( '-3 days' ) ) . 'T20:00', 'cec_end' => gmdate( 'Y-m-d', strtotime( '-3 days' ) ) . 'T22:00' ) ); $publish( $p );
$before = count( $tg() );
$age();
CTI_Announce_Sender::run();
$check( 'unpublished, moved out of the feed\'s area, or already over: skipped with the reason, nothing posted', count( $tg() ) === $before && 'skipped' === $row( 'columbus', $u )['status'] && false !== strpos( $row( 'columbus', $u )['reason'], 'no longer published' ) && false !== strpos( $row( 'columbus', $m )['reason'], 'Dayton' ) && ( ! $row( 'columbus', $p ) || 'skipped' === $row( 'columbus', $p )['status'] ) );
$check( 'ticked after publishing but before the post: skipped', 'skipped' === $row( 'columbus', $tl )['status'] && false !== strpos( $row( 'columbus', $tl )['reason'], "Don't post" ) );

echo "== Failures\n";
$k = $mk( 'TA Kentucky', 'Louisville', 'KY' ); $publish( $k ); $age();
$m0 = file_exists( ABSPATH . 'wp-content/mail.log' ) ? substr_count( file_get_contents( ABSPATH . 'wp-content/mail.log' ), 'New events could not be posted' ) : 0;
CTI_Announce_Sender::run();
$check( 'chat not found: Failed at once, with Telegram\'s reason', 'failed' === $row( 'broken', $k )['status'] && false !== strpos( $row( 'broken', $k )['reason'], 'chat not found' ) );
$m1 = substr_count( (string) @file_get_contents( ABSPATH . 'wp-content/mail.log' ), 'New events could not be posted' );
$check( 'the site admin is emailed once about it', $m1 === $m0 + 1 );
// Telegram down: retried later.
$all = CTI_Announce_Config::all(); $all['feeds'][2]['chat'] = '-1008888888888'; CTI_Announce_Config::save( $all );
$k2 = $mk( 'TA Kentucky Two', 'Lexington', 'Kentucky' ); $publish( $k2 ); $age();
CTI_Announce_Sender::run();
$r = $row( 'broken', $k2 );
$check( 'Telegram error 500: kept waiting, try 1 recorded, retry in 5 minutes', 'queued' === $r['status'] && 1 === (int) $r['attempts'] && strtotime( $r['next_attempt'] . ' UTC' ) > time() + 200 );
$check( 'not retried before its time', 0 === CTI_Announce_Sender::run() && 1 === (int) $row( 'broken', $k2 )['attempts'] );
$check( 'nothing secret in the log', false === strpos( (string) $wpdb->get_var( 'SELECT GROUP_CONCAT(detail) FROM ' . CTI_Install::table( 'log' ) ), getenv( 'COLANDB_TG_BOT_TOKEN' ) ) );
$all['feeds'][2]['chat'] = '-1001234500003'; CTI_Announce_Config::save( $all );
$wpdb->update( $T, array( 'next_attempt' => gmdate( 'Y-m-d H:i:s', time() - 1 ) ), array( 'id' => $r['id'] ) );
CTI_Announce_Sender::run();
$check( 'after the fix, the retry posts it', 'sent' === $row( 'broken', $k2 )['status'] );
// Post again from the admin table.
$wpdb->update( $T, array( 'status' => 'queued', 'attempts' => 0, 'queued_at' => gmdate( 'Y-m-d H:i:s', time() - 3600 ) ), array( 'id' => $row( 'broken', $k )['id'] ) );
CTI_Announce_Sender::run();
$check( '"Post again" on a failed row posts it once the group is fixed', 'sent' === $row( 'broken', $k )['status'] );

echo "== Turned off\n";
$all = CTI_Announce_Config::all(); $all['feeds'][0]['on'] = true; CTI_Announce_Config::save( $all );
$x = $mk( 'TA Off Later', 'Columbus', 'Ohio' ); $publish( $x );
$all['feeds'][0]['on'] = false; CTI_Announce_Config::save( $all ); $age();
$before = count( $tg() );
CTI_Announce_Sender::run();
$check( 'a feed turned off before posting: skipped, nothing sent', count( $tg() ) === $before && 'skipped' === $row( 'columbus', $x )['status'] );

echo "== Pictures: flyer first, else the host's logo; long text shortened\n";
$base = array( 'id' => 1, 'title' => 'T', 'title_plain' => 'T', 'permalink' => 'https://example.com/e/', 'start_raw' => '2027-01-02T20:00', 'end_raw' => '2027-01-02T23:00', 'display_time_mode' => 'exact', 'timezone_abbr' => 'EST', 'location_mode' => 'in_person', 'venue_name' => 'V', 'address' => '1 St', 'city' => 'Columbus', 'city_region_country' => 'Columbus, Ohio', 'admission_label' => 'Free', 'host_name' => 'H' );
$p1 = CTI_Announce_Format::event_post( array_merge( $base, array( 'image_url' => 'https://example.com/flyer.jpg', 'host_logo_url' => 'https://example.com/logo.png' ) ) );
$p2 = CTI_Announce_Format::event_post( array_merge( $base, array( 'image_url' => '', 'host_logo_url' => 'https://example.com/logo.png' ) ) );
$check( 'the flyer wins over the host logo; with no flyer the logo is used', 'https://example.com/flyer.jpg' === $p1['photo'] && 'https://example.com/logo.png' === $p2['photo'] );
$p3 = CTI_Announce_Format::event_post( array_merge( $base, array( 'image_url' => 'https://example.com/f.jpg', 'summary' => str_repeat( 'Very long description words. ', 80 ) ) ) );
$check( 'a long "About" is shortened so the caption fits, the link kept', CTI_Announce_Format::visible_length( $p3['text'] ) <= 1024 && false !== strpos( $p3['text'], '…' ) && false !== strpos( $p3['text'], 'Full details on' ) );
$check( 'a several-day event shows a date range; a late night does not', 'Fri, Jul 30 – Sun, Aug 1, 2027' === CTI_Announce_Format::date_line( array( 'start_raw' => '2027-07-30T12:00', 'end_raw' => '2027-08-01T18:00', 'display_time_mode' => 'exact' ) ) && 'Saturday, January 2, 2027' === CTI_Announce_Format::date_line( array( 'start_raw' => '2027-01-02T21:00', 'end_raw' => '2027-01-03T02:00', 'display_time_mode' => 'exact' ) ) );
$check( 'all-day and varies times read plainly', 'All day' === CTI_Announce_Format::time_line( array( 'start_raw' => '2027-01-02T00:00', 'display_time_mode' => 'all_day' ) ) && 'Schedule varies' === CTI_Announce_Format::time_line( array( 'start_raw' => '2027-01-02T00:00', 'display_time_mode' => 'varies' ) ) );
$on2 = CTI_Announce_Format::event_post( array_merge( $base, array( 'location_mode' => 'online', 'venue_name' => '', 'address' => '' ) ) );
$check( 'an online event says Venue: Online and no address', false !== strpos( $on2['text'], '📍 <b>Venue:</b> Online' ) && false === strpos( $on2['text'], 'Address' ) );
// Telegram can't fetch the picture: the text post goes out instead.
$before = count( $tg() );
$res    = CTI_Announce_Sender::send_event( CTI_Announce_Config::feed( 'ohio' ), array_merge( cec_get_public_event( $cl ), array( 'image_url' => 'https://unreachable.example.com/x.jpg' ) ) );
$after  = array_slice( $tg(), $before );
$check( 'picture not reachable: posted as text instead, with a note', ! is_wp_error( $res ) && 2 === count( $after ) && 'sendPhoto' === $after[0]['method'] && 'sendMessage' === $after[1]['method'] && false !== strpos( $res['cti_note'], 'without the picture' ) );
// The host logo comes through the calendar's public API.
$org = wp_insert_term( 'TA Logo Org', 'cec_partner_org' );
$lg  = wp_insert_attachment( array( 'post_mime_type' => 'image/png', 'post_title' => 'TA logo', 'post_status' => 'inherit' ), 'ta-logo.png' );
update_post_meta( $lg, '_wp_attached_file', 'ta-logo.png' );
update_term_meta( $org['term_id'], 'cec_logo_id', $lg );
wp_set_object_terms( $cl, array( $org['term_id'] ), 'cec_partner_org' );
$pe = cec_get_public_event( $cl );
$check( 'CEC public API: host_logo_url from the linked organization, host_name falls back to it', false !== strpos( $pe['host_logo_url'], 'ta-logo.png' ) && 'TA Logo Org' === $pe['host_name'] );
wp_delete_term( $org['term_id'], 'cec_partner_org' ); wp_delete_attachment( $lg, true ); wp_delete_attachment( $img, true );

echo "== Admin tab\n";
ob_start(); $_GET = array( 'tab' => 'announce' ); CTI_Admin::render(); $html = ob_get_clean(); $_GET = array();
$check( 'the "Post to Telegram" tab shows the feeds, a test button and the log', false !== strpos( $html, 'Post new events to Telegram' ) && false !== strpos( $html, 'value="Rest of Ohio"' ) && false !== strpos( $html, 'Send a test post to' ) && false !== strpos( $html, 'Posts and problems' ) && false !== strpos( $html, 'announce_sent' ) );
$check( 'the tab offers "Try it with a real event"', false !== strpos( $html, 'Try it with a real event' ) );
$check( 'the tab escapes event titles', false === strpos( $html, 'R&B <3' ) );
$before = count( $tg() );
$res    = CTI_Announce_Sender::send( CTI_Announce_Config::feed( 'ohio' ), CTI_Announce_Format::test_message( CTI_Announce_Config::feed( 'ohio' ) ) );
$last   = $tg(); $last = end( $last );
$check( 'test post goes to the feed\'s chat and says what it is', ! is_wp_error( $res ) && '@colb_ohio' === $last['chat_id'] && false !== strpos( $last['text'], 'Test post' ) && false !== strpos( $last['text'], 'Ohio, not Columbus' ) );

echo "== A channel that is both read and posted to (0.8.0)\n";
$dom = preg_replace( '/^www\./', '', wp_parse_url( home_url(), PHP_URL_HOST ) );
$check( 'the site\'s own event post and roundup are recognised; other posts are not', CTI_Announce_Source::is_own_post( array( 'caption' => "Leather Night\n\n🔗 Full details on $dom" ) ) && CTI_Announce_Source::is_own_post( array( 'text' => "🗓 Columbus events this week\n🔗 Full calendar on $dom" ) ) && ! CTI_Announce_Source::is_own_post( array( 'text' => 'Leather Night Saturday 9pm at the Eagle' ) ) );
$old = get_option( CTI_Config::OPTION );
$clean_src = function () use ( $wpdb ) {
	$ids = $wpdb->get_col( 'SELECT id FROM ' . CTI_Install::table( 'posts' ) . " WHERE chat_id = '-1007777777777'" );
	if ( $ids ) {
		$wpdb->query( 'DELETE FROM ' . CTI_Install::table( 'entries' ) . ' WHERE post_id IN (' . implode( ',', array_map( 'intval', $ids ) ) . ')' );
	}
	$wpdb->query( 'DELETE FROM ' . CTI_Install::table( 'posts' ) . " WHERE chat_id = '-1007777777777'" );
	$wpdb->query( 'DELETE FROM ' . CTI_Install::table( 'updates' ) . ' WHERE update_id BETWEEN 990001 AND 990003' );
};
$clean_src();
update_option( CTI_Config::OPTION, array_merge( CTI_Config::defaults(), array( 'channels' => CTI_Config::parse_channels( '-1007777777777 | yes | Source Channel' ), 'dry_run' => false ) ) );
$cnt = function () use ( $wpdb ) { return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . CTI_Install::table( 'posts' ) . " WHERE chat_id = '-1007777777777'" ); };
$p0 = $cnt();
$r1 = CTI_Receiver::receive( array( 'update_id' => 990001, 'channel_post' => array( 'message_id' => 41, 'date' => time(), 'chat' => array( 'id' => -1007777777777, 'type' => 'channel', 'username' => 'colb_src' ), 'caption' => "TA Echo\n\n🔗 Full details on $dom" ) ) );
$r2 = CTI_Receiver::receive( array( 'update_id' => 990002, 'channel_post' => array( 'message_id' => 42, 'date' => time(), 'chat' => array( 'id' => -1007777777777, 'type' => 'channel', 'username' => 'colb_src' ), 'text' => "🗓 Columbus events this week\n🔗 Full calendar on $dom" ) ) );
$check( 'the bot\'s own posts in a channel it reads are not read back in', 'filtered_own_post' === $r1 && 'filtered_own_post' === $r2 && $cnt() === $p0 );
$r3 = CTI_Receiver::receive( array( 'update_id' => 990003, 'channel_post' => array( 'message_id' => 43, 'date' => time(), 'chat' => array( 'id' => -1007777777777, 'type' => 'channel', 'username' => 'colb_src' ), 'text' => 'TA Host Post: Leather Night, Saturday 9pm' ) ) );
$check( 'a host\'s own post in that channel is still read', 'filtered_own_post' !== $r3 && $cnt() === $p0 + 1 );
// An event that came from that post: not posted back to the same channel.
$src = $mk( 'TA From The Channel', 'Columbus', 'Ohio' );
$pid = (int) $wpdb->get_var( 'SELECT id FROM ' . CTI_Install::table( 'posts' ) . " WHERE chat_id = '-1007777777777' AND message_id = 43" );
$wpdb->insert( CTI_Install::table( 'entries' ), array( 'post_id' => $pid, 'idx' => 0, 'status' => 'submitted', 'reason' => '', 'title' => 'TA From The Channel', 'proposed' => '', 'previous' => '', 'candidates' => '', 'event_id' => $src, 'created_at' => current_time( 'mysql', true ), 'updated_at' => current_time( 'mysql', true ) ) );
$all = CTI_Announce_Config::all();
$all['feeds'][0]['on'] = true; $all['feeds'][0]['chat'] = '-1001234500001';
$all['feeds'][] = array( 'key' => 'src', 'label' => 'Source', 'on' => true, 'chat' => '@colb_src', 'topic' => 0, 'region' => 'Ohio', 'cities' => array( 'Columbus' ), 'except' => array() );
$all['feeds'][] = array( 'key' => 'num', 'label' => 'Source by number', 'on' => true, 'chat' => '-1007777777777', 'topic' => 0, 'region' => 'Ohio', 'cities' => array( 'Columbus' ), 'except' => array() );
CTI_Announce_Config::save( $all );
$publish( $src );
$age();
$before = count( $tg() );
CTI_Announce_Sender::run();
$sent = array_slice( $tg(), $before );
$to = function ( $chat ) use ( $sent ) { return count( array_filter( $sent, function ( $m ) use ( $chat ) { return (string) $m['chat_id'] === $chat && false !== strpos( $m['caption'] ?? $m['text'], 'TA From The Channel' ); } ) ); };
$check( 'an event read from a channel\'s post is not posted back there (by @username or number), with the reason', 0 === $to( '@colb_src' ) && 0 === $to( '-1007777777777' ) && 'skipped' === $row( 'src', $src )['status'] && false !== strpos( $row( 'src', $src )['reason'], 'same Telegram channel' ) && 'skipped' === $row( 'num', $src )['status'] );
$check( 'but it is still posted to the other feeds', 1 === $to( '-1001234500001' ) );
$all = CTI_Announce_Config::all(); $all['feeds'] = array_values( array_filter( $all['feeds'], function ( $f ) { return ! in_array( $f['key'], array( 'src', 'num' ), true ); } ) ); CTI_Announce_Config::save( $all );
update_option( CTI_Config::OPTION, $old );
$clean_src();

// The live-publish path over HTTP is checked by the shell script. Tidy up here.
file_put_contents( $dir . '/made.txt', implode( ' ', $made ) );
