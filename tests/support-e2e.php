<?php
// Mental health support page and the city pages' "Need support?" box
// (CEC 1.66.0). Run by support-e2e.sh.
$check = function ( $label, $pass ) { echo ( $pass ? '1 ' : '0 ' ) . $label . "\n"; };
$clean = function () {
	foreach ( get_posts( array( 'post_type' => 'page', 'numberposts' => -1, 'post_status' => 'any', 's' => 'MH ' ) ) as $p ) { wp_delete_post( $p->ID, true ); }
	$o = get_option( 'cec_settings', array() ); unset( $o['support_box_pages'] ); update_option( 'cec_settings', $o );
	if ( get_option( 'mh_e2e_front' ) !== false ) { update_option( 'show_on_front', get_option( 'mh_e2e_front' ) ); delete_option( 'mh_e2e_front' ); }
};
$clean();
if ( getenv( 'MH_CLEAN' ) ) { return; }

echo "== Shortcodes\n";
$check( '[cec_mental_health] and [cec_support_box] registered', shortcode_exists( 'cec_mental_health' ) && shortcode_exists( 'cec_support_box' ) );

$h = do_shortcode( '[cec_mental_health]' );
$check( 'page heading is an H1 "Mental health support"', false !== strpos( $h, '<h1 class="cec-support-title">Mental health support</h1>' ) );
$check( 'heading_tag="h2" gives an H2', false !== strpos( do_shortcode( '[cec_mental_health heading_tag="h2"]' ), '<h2 class="cec-support-title">' ) );
$check( '911 shown as a call link', false !== strpos( $h, 'href="tel:911"' ) );
$check( 'four national lines as cards', 4 === substr_count( substr( $h, 0, strpos( $h, 'cec-support-cities' ) ), 'class="cec-support-line"' ) );
foreach ( array( 'tel:988', 'sms:988', 'tel:18664887386', 'sms:678678', 'tel:18775658860', 'sms:741741' ) as $l ) {
	$check( "national link $l", false !== strpos( $h, 'href="' . $l . '"' ) );
}
$check( 'Trevor text keyword shown', false !== strpos( $h, 'Text START to 678-678' ) );
$check( 'Crisis Text Line keyword shown', false !== strpos( $h, 'Text HOME to 741741' ) );
$check( 'Trans Lifeline hours shown (not 24/7)', false !== strpos( $h, 'Mon–Fri, 1–9 PM Eastern' ) );
$local = array(
	'columbus'   => 'tel:6142762273',
	'cincinnati' => 'tel:5132812273',
	'cleveland'  => 'tel:2166236888',
	'dayton'     => 'tel:9375287777',
	'akron'      => 'tel:3307626110',
	'toledo'     => 'tel:4199042273',
);
foreach ( $local as $slug => $tel ) {
	$start = strpos( $h, 'id="' . $slug . '"' );
	$end   = strpos( $h, '</section>', (int) $start );
	$sec   = false === $start ? '' : substr( $h, $start, $end - $start );
	$check( "$slug: section with its local line", '' !== $sec && false !== strpos( $sec, $tel ) );
	$check( "$slug: city button jumps to it", false !== strpos( $h, 'href="#' . $slug . '"' ) );
	$check( "$slug: affirming and kink-allied directory links", false !== strpos( $sec, 'psychologytoday.com/us/therapists/oh/' . $slug . '?category=gay' ) && false !== strpos( $sec, 'category=sex-positive-kink-allied' ) );
}
$check( 'Cincinnati text line shown', false !== strpos( $h, 'href="sms:839863"' ) );
$check( 'Akron says no affirming service confirmed', false !== strpos( $h, 'not yet found an Akron counseling service' ) );
$check( 'Dayton warmline marked not a crisis line', false !== strpos( $h, 'Not a crisis line.' ) );
$check( 'kink-aware section with KAP', false !== strpos( $h, 'id="kink-aware"' ) && false !== strpos( $h, 'https://www.kapprofessionals.org/' ) );
$check( 'checked date printed', false !== strpos( $h, date_i18n( get_option( 'date_format' ), strtotime( '2026-12-23 12:00' ) ) ) );
$check( 'report link to /need-help/', false !== strpos( $h, home_url( '/need-help/' ) ) );
$check( 'report_url="" hides it', false === strpos( do_shortcode( '[cec_mental_health report_url=""]' ), 'Tell us if one has changed' ) );
$check( 'not-a-crisis-service note', false !== strpos( $h, 'not a crisis or counseling service' ) );
preg_match_all( '/href="tel:([^"]*)"/', $h, $m );
$check( 'every tel: link is digits only', $m[1] && ! array_filter( $m[1], function ( $t ) { return ! ctype_digit( $t ); } ) );
$check( 'no "partner" wording', false === stripos( $h, 'partner' ) );
$check( 'support.css queued', wp_style_is( 'cec-support', 'enqueued' ) );

echo "== Need support? box\n";
$b = CEC_Support_Box::render( 'Columbus', home_url( '/mental-health-support/' ) );
$check( 'Columbus box: Netcare first', false !== strpos( $b, 'tel:6142762273' ) && strpos( $b, 'Netcare' ) < strpos( $b, '988 Suicide' ) );
$check( 'Columbus box: all four national lines', false !== strpos( $b, 'tel:988' ) && false !== strpos( $b, 'tel:18664887386' ) && false !== strpos( $b, 'tel:18775658860' ) && false !== strpos( $b, 'sms:741741' ) );
$check( 'Columbus box links to #columbus', false !== strpos( $b, home_url( '/mental-health-support/' ) . '#columbus' ) );
$d = CEC_Support_Box::render( 'dayton', home_url( '/mental-health-support/' ) );
$check( 'Dayton box: 988 once, warmline in', 1 === substr_count( $d, 'href="tel:988"' ) && false !== strpos( $d, 'tel:9375287777' ) );
$u = CEC_Support_Box::render( 'Springfield', home_url( '/mental-health-support/' ) );
$check( 'unknown city: national lines, plain link', false !== strpos( $u, 'tel:988' ) && false === strpos( $u, '#springfield' ) && false !== strpos( $u, 'More mental health support' ) );
$check( 'blank url hides the button', false === strpos( CEC_Support_Box::render( 'Columbus', '' ), 'cec-support-box-more' ) );
$check( 'shortcode form works', false !== strpos( do_shortcode( '[cec_support_box city="Toledo"]' ), 'tel:4199042273' ) );

echo "== On the city page\n";
$c = do_shortcode( '[cec_city_page city="Akron"]' );
$check( 'city page has the box by default', false !== strpos( $c, 'cec-support-box' ) && false !== strpos( $c, 'tel:3307626110' ) && false !== strpos( $c, '/mental-health-support/#akron' ) );
$check( 'support="no" leaves it out', false === strpos( do_shortcode( '[cec_city_page city="Akron" support="no"]' ), 'cec-support-box' ) );
$check( 'support_url moves the link', false !== strpos( do_shortcode( '[cec_city_page city="Akron" support_url="https://example.org/help/"]' ), 'https://example.org/help/#akron' ) );

echo "== Escaping\n";
add_filter( 'cec_support_lines', function ( $l, $k ) { if ( 'crisis' === $k ) { $l[0]['name'] = '<script>x</script>'; $l[0]['tel'] = '9"88'; } return $l; }, 10, 2 );
$e = do_shortcode( '[cec_mental_health]' ) . CEC_Support_Box::render( 'Columbus', '/x/' );
$check( 'filtered names are escaped, tel stays digits', false === strpos( $e, '<script>x' ) && false !== strpos( $e, 'href="tel:988"' ) );
remove_all_filters( 'cec_support_lines' );

$page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'MH Mental health support', 'post_content' => '[cec_mental_health]' ) );
$city = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'MH Columbus events', 'post_content' => '[cec_city_page city="Columbus" support_url="' . get_permalink( $page ) . '"]' ) );
echo "== Main pages setting\n";
$check( 'default list: home, calendar, bar guide, resources, organizations, titleholders', array( '/', '/community-events/', '/ohio-lgbtq-bars/', '/resources/', '/organizations/', '/titleholders/' ) === CEC_Support_Footer::pages() );
$san = CEC_Admin_Settings::sanitize( array( 'support_box_pages' => "https://example.org/Organizations\r\nresources/,\n\n/" ) );
$check( 'saved addresses are tidied to paths', "/Organizations/\n/resources/\n/" === $san['support_box_pages'] );
$check( 'empty setting stays empty (nowhere)', '' === CEC_Admin_Settings::sanitize( array( 'support_box_pages' => '' ) )['support_box_pages'] );
$res   = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'MH Resources', 'post_name' => 'resources', 'post_content' => '<p>MH resources list</p>' ) );
$other = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'MH Other', 'post_name' => 'mh-other', 'post_content' => '<p>MH other page</p>' ) );
$front = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'MH Home', 'post_name' => 'mh-home', 'post_content' => '<p>MH home page</p>' ) );
update_option( 'mh_e2e_front', get_option( 'show_on_front' ) );
update_option( 'show_on_front', 'page' ); update_option( 'page_on_front', $front );
echo "MHPAGE $page $city $res $other $front\n";
