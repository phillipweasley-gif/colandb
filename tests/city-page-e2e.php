<?php
// City pages in the bar guide's style (CEC 1.64.0). Run by city-page-e2e.sh.
$check = function ( $label, $pass ) { echo ( $pass ? '1 ' : '0 ' ) . $label . "\n"; };
$clean = function () {
	foreach ( get_posts( array( 'post_type' => array( 'cec_event', 'page' ), 'numberposts' => -1, 'post_status' => 'any', 's' => 'CP ' ) ) as $p ) { wp_delete_post( $p->ID, true ); }
	foreach ( get_terms( array( 'taxonomy' => 'cec_venue', 'hide_empty' => false, 'search' => 'CP ' ) ) as $t ) { wp_delete_term( $t->term_id, 'cec_venue' ); }
};
$clean();
if ( getenv( 'CP_CLEAN' ) ) { return; } // Leave nothing behind for the other tests.
update_option( 'timezone_string', 'America/New_York' );

$venue = function ( $name, $city, $listed ) {
	$t = (int) wp_insert_term( $name, 'cec_venue' )['term_id'];
	update_term_meta( $t, 'cec_city', $city ); update_term_meta( $t, 'cec_region', 'OH' ); update_term_meta( $t, 'cec_country', 'United States' );
	update_term_meta( $t, 'cec_address', '1 High St' );
	if ( $listed ) { update_term_meta( $t, 'cec_guide', '1' ); update_term_meta( $t, 'cec_guide_kind', 'bar' ); update_term_meta( $t, 'cec_guide_summary', 'Karaoke Mondays.' ); }
	return $t;
};
$img = function ( $name ) {
	$f = wp_upload_dir()['path'] . "/$name.png";
	$im = imagecreatetruecolor( 800, 600 ); imagefill( $im, 0, 0, imagecolorallocate( $im, 200, 40, 160 ) ); imagepng( $im, $f );
	$a = wp_insert_attachment( array( 'post_mime_type' => 'image/png', 'post_title' => $name, 'post_status' => 'inherit' ), $f );
	require_once ABSPATH . 'wp-admin/includes/image.php';
	wp_update_attachment_metadata( $a, wp_generate_attachment_metadata( $a, $f ) );
	return $a;
};
$v_photo = $venue( 'CP Photo Bar', 'Cptown', true );
CEC_Venue_Photos::set( $v_photo, 'exterior', $img( 'cp-outside' ) );
$v_plain = $venue( 'CP Plain Pub', 'Cptown', true );
$v_other = $venue( 'CP Dayton Club', 'Dayton', true );

$ev = function ( $title, $days, $time, $v, $extra = array() ) {
	$p = wp_insert_post( array( 'post_type' => 'cec_event', 'post_status' => 'publish', 'post_title' => $title, 'post_content' => 'x' ) );
	update_post_meta( $p, '_cec_start', gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . " +$days days" ) ) . 'T' . $time );
	update_post_meta( $p, '_cec_location_mode', 'in_person' );
	update_post_meta( $p, '_cec_time_mode', 'exact' );
	wp_set_object_terms( $p, array( $v ), 'cec_venue' );
	foreach ( $extra as $k => $val ) { update_post_meta( $p, $k, $val ); }
	return $p;
};
$own = $ev( 'CP Own Picture Night', 1, '21:00', $v_plain, array( '_cec_end' => gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' +1 days' ) ) . 'T23:30', '_cec_admission_status' => 'free_confirmed' ) );
set_post_thumbnail( $own, $img( 'cp-own' ) );
$ev( 'CP Venue Picture Night', 1, '22:00', $v_photo );
$ev( 'CP No Picture & "Show"', 3, '20:00', $v_plain );
$ev( 'CP Far Night', 10, '20:00', $v_plain );
$ev( 'CP Dayton Night', 2, '20:00', $v_other );
$root = $ev( 'CP Weekly Karaoke', 2, '19:00', $v_photo );
update_post_meta( $root, '_cec_recurrence_rule', 'weekly' ); update_post_meta( $root, '_cec_recurrence_until', gmdate( 'Y-m-d', strtotime( '+30 days' ) ) );
CEC_Recurrence::update_series( $root );

echo "== Header\n";
$c = do_shortcode( '[cec_city_page city="Cptown" region="OH"]' );
$check( 'H1 "Cptown LGBTQ+ events" (the theme shows no page title)', false !== strpos( $c, '<h1 class="cec-city-title">Cptown LGBTQ+ events</h1>' ) );
$check( 'eyebrow and standard intro line', false !== strpos( $c, 'queer, leather &amp; kink nights in Cptown' ) && false !== strpos( $c, 'community events in Cptown, Ohio: bar nights' ) );
$check( 'intro links to Add your event', (bool) preg_match( '#Hosting something in Cptown\? <a href="[^"]*submit-an-event-2/">Add your event</a>#', $c ) );
$check( 'counts what is coming up and the bars', (bool) preg_match( '#<strong>5</strong> events in the next 45 days#', $c ) && false !== strpos( $c, '<strong>2</strong> bars and places in the guide' ) );
$check( 'buttons: calendar filtered to the city, add your event', (bool) preg_match( '#cec-city-actions"><a class="cec-gb-btn" href="[^"]*cec_city=Cptown#', $c ) && false !== strpos( $c, 'cec-gb-btn-ghost' ) );
$t = do_shortcode( '[cec_city_page city="Cptown" title="Gay Cptown" eyebrow="tonight" intro="Our own words." heading_tag="h2"]' );
$check( 'title, eyebrow, intro and heading tag can be changed', false !== strpos( $t, '<h2 class="cec-city-title">Gay Cptown</h2>' ) && false !== strpos( $t, '>tonight<' ) && false !== strpos( $t, 'Our own words.' ) && false === strpos( $t, 'bar nights, drag shows' ) );
$check( 'heading tag other than h1/h2 refused (h1 used)', false !== strpos( do_shortcode( '[cec_city_page city="Cptown" heading_tag="div"]' ), '<h1 class="cec-city-title">' ) );
$n = do_shortcode( '[cec_city_page city="Cptown" intro="no" submit_url=""]' );
$check( 'intro="no" and submit_url="" leave them out', false === strpos( $n, 'cec-city-intro' ) && false === strpos( $n, 'Add your event' ) );

echo "== Events by day\n";
$list = substr( $c, 0, (int) strpos( $c, 'cec-city-more' ) );
$check( 'Cptown events only, Dayton left out of the list', false !== strpos( $list, 'CP Own Picture Night' ) && false === strpos( $list, 'CP Dayton Night' ) );
$check( 'grouped by day with data-date and a date tile', 4 === substr_count( $list, 'class="cec-city-day"' ) && false !== strpos( $list, 'data-date="' . gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' +1 days' ) ) . '"' ) && false !== strpos( $list, 'cec-city-date-num' ) );
$check( 'day order follows the dates', strpos( $list, 'CP Own Picture Night' ) < strpos( $list, 'CP Weekly Karaoke' ) && strpos( $list, 'CP Weekly Karaoke' ) < strpos( $list, 'CP No Picture' ) && strpos( $list, 'CP No Picture' ) < strpos( $list, 'CP Far Night' ) );
$check( 'two events on one day share one day group', 1 === preg_match_all( '#<li class="cec-city-day" data-date="' . gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' +1 days' ) ) . '">#', $list ) && (bool) preg_match( '#CP Own Picture Night.*?CP Venue Picture Night.*?</ul></div></li>#s', $list ) );
$check( 'time with end time', false !== strpos( $list, '9:00 pm – 11:30 pm' ) );
$check( 'event picture used', false !== strpos( $list, 'cp-own' ) );
$check( 'no picture: the bar\'s outside photo', (bool) preg_match( '#cp-outside[^"]*"[^<]*</span><span class="cec-city-event-body"><span class="cec-city-event-when">10:00 pm#', $list ) );
$check( 'no picture and no bar photo: COL&B panel', (bool) preg_match( '#cec-city-event-fallback[^<]*>COL<span>&amp;</span>B</span></span><span class="cec-city-event-body"><span class="cec-city-event-when">8:00 pm</span><span class="cec-city-event-title">CP No Picture &amp; &quot;Show&quot;<#', $list ) );
$check( 'title escaped', false === strpos( $list, '& "Show"' ) );
$check( 'price shown when known (Free), not for "not posted"', 1 === substr_count( $list, 'cec-city-event-price' ) && false !== strpos( $list, '>Free<' ) );
$check( 'weekly series once, data-repeats and Repeats tag', 1 === substr_count( $list, 'CP Weekly Karaoke' ) && false !== strpos( $list, 'data-repeats="1"' ) && false !== strpos( $list, '>Repeats<' ) );
$check( 'quick filters present, hidden until the script shows them', (bool) preg_match( '#<div class="cec-city-filters"[^>]*hidden>#', $c ) && 4 === substr_count( $c, 'cec-city-filter"' ) );
$check( 'calendar link kept under the list', false !== strpos( $c, 'See Cptown on the full calendar' ) );

echo "== Bars and call to action\n";
$check( 'bars as the guide\'s photo cards, Cptown only', false !== strpos( $c, 'class="cec-gb"' ) && false !== strpos( $c, 'Bars and places in Cptown' ) && false !== strpos( $c, 'CP Photo Bar' ) && false === strpos( $c, 'CP Dayton Club' ) );
$check( 'one city: no city buttons', false === strpos( $c, 'cec-gb-cities' ) );
$check( 'button under the bars goes to the bar guide', (bool) preg_match( '#<a class="cec-gb-btn" href="[^"]*ohio-lgbtq-bars/">See every Ohio bar in the guide</a>#', $c ) );
$check( 'one ItemList of places (no second list)', 1 === substr_count( $c, '"ItemList"' ) );
$check( 'COL&B call to action at the foot', false !== strpos( $c, 'class="cec-cta"' ) && false === strpos( do_shortcode( '[cec_city_page city="Cptown" cta="no"]' ), 'class="cec-cta"' ) );
$check( 'guide="no" leaves the bars out', false === strpos( do_shortcode( '[cec_city_page city="Cptown" guide="no"]' ), 'class="cec-gb"' ) );

echo "== Empty city and assets\n";
$e = do_shortcode( '[cec_city_page city="Toledo"]' );
$check( 'empty city: message and Add your event button, no filters', false !== strpos( $e, 'Nothing on the calendar in Toledo yet' ) && false !== strpos( $e, 'cec-city-none' ) && false === strpos( $e, 'cec-city-filters' ) && false === strpos( $e, 'events in the next' ) );
$check( 'no city, no output', '' === do_shortcode( '[cec_city_page]' ) );
$check( 'city CSS and script enqueued after guide CSS', wp_style_is( 'cec-city', 'enqueued' ) && wp_script_is( 'cec-city', 'enqueued' ) && in_array( 'cec-guide', wp_styles()->registered['cec-city']->deps, true ) );

$page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'CP Cptown page', 'post_content' => '[cec_city_page city="Cptown" region="Ohio"]' . "\n\n" . '<section class="colb-city-faq" id="faq"><h2>Cptown questions</h2><h3>Q one?</h3><p>A one.</p><h3>Q two?</h3><p>A two.</p><p>More on two.</p><p><em>Checked today.</em></p></section>' ) );
echo 'CPPAGE ' . $page . "\n";
