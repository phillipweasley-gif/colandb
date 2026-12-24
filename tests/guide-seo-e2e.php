<?php
// Run by guide-seo-e2e.sh through `wp eval-file`. Prints "<0|1> <label>" lines.
// Bar guide search data (CEC 1.63.0): ItemList / LocalBusiness JSON-LD, the FAQ, venue pages.
wp_set_current_user( 1 );
$check = function ( $label, $pass ) { echo ( $pass ? 1 : 0 ) . " $label\n"; };
$ld = function ( $html, $type ) {
	preg_match_all( '#<script type="application/ld\+json">(.*?)</script>#s', $html, $m );
	foreach ( $m[1] as $j ) { $d = json_decode( $j, true ); if ( is_array( $d ) && ( $d['@type'] ?? '' ) === $type ) { return $d; } }
	return null;
};
foreach ( get_posts( array( 'post_type' => 'cec_event', 'post_status' => 'any', 'posts_per_page' => -1, 's' => 'GS ' ) ) as $p ) { wp_delete_post( $p->ID, true ); }
foreach ( get_terms( array( 'taxonomy' => 'cec_venue', 'hide_empty' => false, 'search' => 'GS ' ) ) as $t ) { wp_delete_term( $t->term_id, 'cec_venue' ); }
$mk = function ( $name, $city, $addr ) {
	$t = wp_insert_term( $name, 'cec_venue' ); $t = (int) $t['term_id'];
	update_term_meta( $t, 'cec_city', $city ); update_term_meta( $t, 'cec_region', 'OH' ); update_term_meta( $t, 'cec_address', $addr ); update_term_meta( $t, 'cec_country', 'United States' );
	return $t;
};
$a = $mk( 'GS Saloon', 'Columbus', '10 High St' ); $b = $mk( 'GS Club "Q" & Co', 'Columbus', '20 High St' ); $c = $mk( 'GS Cincy Pub', 'Cincinnati', '30 Race St' ); $h = $mk( 'GS Unlisted', 'Columbus', '1 X St' );
update_term_meta( $a, 'cec_url', 'https://maps.example/gs' );
CEC_Venue_Guide::update( $a, array( 'listed' => true, 'kind' => 'bar', 'summary' => 'Leather night Thursdays.', 'website' => 'https://gs.example', 'instagram' => 'https://instagram.com/gs' ) );
CEC_Venue_Guide::update( $b, array( 'listed' => true, 'kind' => 'club' ) );
CEC_Venue_Guide::update( $c, array( 'listed' => true, 'kind' => 'store', 'summary' => 'Drag Sundays' ) );
$im = imagecreatetruecolor( 400, 300 ); $f = wp_tempnam( 'gs.jpg' ); imagejpeg( $im, $f );
$att = media_handle_sideload( array( 'name' => 'gs-outside.jpg', 'tmp_name' => $f ), 0 );
CEC_Venue_Photos::set( $a, 'exterior', $att, 'https://instagram.com/p/gs' );
$e = wp_insert_post( array( 'post_type' => 'cec_event', 'post_status' => 'publish', 'post_title' => 'GS Bear Night', 'post_content' => 'x' ) );
update_post_meta( $e, '_cec_start', gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' +3 days' ) ) . 'T21:00' );
update_post_meta( $e, '_cec_timezone', 'America/New_York' );
update_post_meta( $e, '_cec_end', gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' +3 days' ) ) . 'T23:30' );
wp_set_object_terms( $e, array( $a ), 'cec_venue' );

echo "== ItemList on the guide\n";
$g = do_shortcode( '[cec_venue_guide]' );
$l = $ld( $g, 'ItemList' );
$check( 'banner carries an ItemList', is_array( $l ) && 3 === $l['numberOfItems'] && 3 === count( $l['itemListElement'] ) );
$items = array(); foreach ( $l['itemListElement'] as $i ) { $items[ $i['item']['name'] ] = $i['item']; }
$s = $items['GS Saloon'] ?? array();
$check( 'bar is BarOrPub, club NightClub, store Store', 'BarOrPub' === ( $s['@type'] ?? '' ) && 'NightClub' === ( $items['GS Club "Q" & Co']['@type'] ?? '' ) && 'Store' === ( $items['GS Cincy Pub']['@type'] ?? '' ) );
$check( 'address with state code and country', '10 High St' === $s['address']['streetAddress'] && 'Columbus' === $s['address']['addressLocality'] && 'OH' === $s['address']['addressRegion'] && 'US' === $s['address']['addressCountry'] );
$check( 'url, map, photo, own links, description', $s['url'] === get_term_link( $a ) && 'https://maps.example/gs' === $s['hasMap'] && 1 === count( $s['image'] ) && array( 'https://gs.example', 'https://instagram.com/gs' ) === $s['sameAs'] && 'Leather night Thursdays.' === $s['description'] );
$check( 'next event with a full start date', 'GS Bear Night' === $s['event'][0]['name'] && 1 === preg_match( '/^\d{4}-\d\d-\d\dT21:00:00-0[45]:00$/', $s['event'][0]['startDate'] ) );
$ev0 = $s['event'][0] ?? array();
$check( 'nested event is full Event data: venue as its location (1.67.1)', 'Place' === ( $ev0['location']['@type'] ?? '' ) && 'GS Saloon' === ( $ev0['location']['name'] ?? '' ) && 'Columbus' === ( $ev0['location']['address']['addressLocality'] ?? '' ) );
$check( '...with end date, status, description, url and no @context', ! empty( $ev0['endDate'] ) && 'https://schema.org/EventScheduled' === ( $ev0['eventStatus'] ?? '' ) && isset( $ev0['description'] ) && get_permalink( $e ) === ( $ev0['url'] ?? '' ) && ! isset( $ev0['@context'] ) );
$check( 'positions follow the page order', 1 === $l['itemListElement'][0]['position'] && 'Columbus' === $l['itemListElement'][0]['item']['address']['addressLocality'] );
$check( 'quotes and & in a name survive as data', isset( $items['GS Club "Q" & Co'] ) );
$check( '"</script>" in text cannot end the data early', false === strpos( CEC_Guide_Schema::tag( array( 'name' => 'a</script><b>' ) ), '</script><b>' ) );
$check( 'no ratings or reviews in the data', false === strpos( wp_json_encode( $l ), 'aggregateRating' ) && false === strpos( wp_json_encode( $l ), '"review' ) );
$check( 'unlisted place left out', ! isset( $items['GS Unlisted'] ) );
$cl = $ld( do_shortcode( '[cec_venue_guide city="Columbus"]' ), 'ItemList' );
$check( 'city list carries its own ItemList', is_array( $cl ) && 2 === $cl['numberOfItems'] && 'LGBTQ+ bars and places in Columbus' === $cl['name'] );

$h1 = do_shortcode( '[cec_venue_guide heading_tag="h1" title="Ohio LGBTQ+ Bars" intro="Gay bars & more."]' );
$check( 'heading_tag="h1" and intro', false !== strpos( $h1, '<h1 class="cec-gb-title">Ohio LGBTQ+ Bars</h1>' ) && false !== strpos( $h1, '<p class="cec-gb-intro">Gay bars &amp; more.</p>' ) );
$check( 'other heading tags refused', false !== strpos( do_shortcode( '[cec_venue_guide heading_tag="script"]' ), '<h2 class="cec-gb-title">' ) );

echo "== FAQ\n";
$q = do_shortcode( '[cec_guide_faq]' );
$check( 'one question per city, biggest first', false !== strpos( $q, 'What LGBTQ+ bars are in Columbus, Ohio?' ) && false !== strpos( $q, 'What LGBTQ+ bars are in Cincinnati, Ohio?' ) && strpos( $q, 'Columbus, Ohio?' ) < strpos( $q, 'Cincinnati, Ohio?' ) );
$check( 'city answer names its places with kind and address', false !== strpos( $q, 'lists 2 LGBTQ+ bars and spaces in Columbus: GS Club &quot;Q&quot; &amp; Co (nightclub, 20 High St) and GS Saloon (bar, 10 High St).' ) && false !== strpos( $q, 'lists 1 LGBTQ+ bar or space in Cincinnati' ) );
$check( 'weekly nights answer from the guide text', false !== strpos( $q, 'GS Cincy Pub in Cincinnati: Drag Sundays. GS Saloon in Columbus: Leather night Thursdays.' ) );
$check( 'calendar and submit answers with links', false !== strpos( $q, '/community-events/' ) && false !== strpos( $q, '/submit-an-event-2/' ) );
$check( 'names are escaped on the page', false !== strpos( $q, 'GS Club &quot;Q&quot; &amp; Co (nightclub, 20 High St)' ) );
$fp = $ld( $q, 'FAQPage' );
$check( 'FAQPage data matches the visible questions', is_array( $fp ) && count( $fp['mainEntity'] ) === substr_count( $q, 'class="cec-faq-q"' ) && substr_count( $q, '<details class="cec-faq-item">' ) === substr_count( $q, '</details>' ) && 'Question' === $fp['mainEntity'][0]['@type'] && false !== strpos( $fp['mainEntity'][0]['acceptedAnswer']['text'], 'GS Saloon' ) );
$check( 'questions open and close (details/summary, closed by default)', substr_count( $q, '<details class="cec-faq-item"><summary><h3 class="cec-faq-q">' ) === count( $fp['mainEntity'] ) && false === strpos( $q, '<details class="cec-faq-item" open' ) );
$check( 'unlisted place not in the FAQ', false === strpos( $q, 'GS Unlisted' ) );

echo "== Venue page pieces\n";
$v = CEC_Venue_Guide::venue( $a );
$check( 'title', 'GS Saloon – LGBTQ+ bar in Columbus, OH: events & nights' === CEC_Venue_Page::title_core( $v ) );
$d = CEC_Venue_Page::description( $v );
$check( 'description: guide text, address, next event, at most 155 chars', 0 === strpos( $d, 'Leather night Thursdays. 10 High St, Columbus, OH. Next: GS Bear Night, ' ) && strlen( $d ) <= 155 );
$check( 'no guide text -> "Name: kind."', 0 === strpos( CEC_Venue_Page::description( CEC_Venue_Guide::venue( $b ) ), 'GS Club "Q" & Co: LGBTQ+ nightclub.' ) );
ob_start(); CEC_Venue_Page::header_html( get_term( $a, 'cec_venue' ) ); $hh = ob_get_clean();
$check( 'header: photo, kind/city, text, map link, links, back to the guide', false !== strpos( $hh, 'alt="Outside GS Saloon"' ) && false !== strpos( $hh, 'LGBTQ+ bar in Columbus, OH' ) && false !== strpos( $hh, 'https://maps.example/gs' ) && false !== strpos( $hh, 'https://instagram.com/gs' ) && false !== strpos( $hh, '/ohio-lgbtq-bars/#bar-gs-saloon-' . $a ) );
ob_start(); CEC_Venue_Page::header_html( get_term( $h, 'cec_venue' ) ); $check( 'unlisted place: no header', '' === ob_get_clean() );

echo "GSIDS $a $h\n";
