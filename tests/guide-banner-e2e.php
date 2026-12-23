<?php
// Run by guide-banner-e2e.sh through `wp eval-file`. Prints one "<0|1> <label>" line per check.
// Bar guide banner, venue photos, details card, Google reviews and the COL&B call to action (CEC 1.60.0).
wp_set_current_user( 1 );
$check = function ( $label, $pass ) { echo ( $pass ? 1 : 0 ) . " $label\n"; };

// Fake Google and photo hosts (no network).
$GLOBALS['gb_calls'] = array();
add_filter( 'pre_http_request', function ( $pre, $args, $url ) {
	$res = function ( $code, $body, $type = 'application/json' ) {
		return array( 'headers' => array( 'content-type' => $type ), 'body' => $body, 'response' => array( 'code' => $code, 'message' => 'x' ), 'cookies' => array(), 'filename' => null );
	};
	if ( 0 === strpos( $url, 'https://places.googleapis.com/' ) ) {
		$GLOBALS['gb_calls'][] = array( 'url' => $url, 'args' => $args );
		if ( false !== strpos( $url, 'searchText' ) ) {
			return $res( 200, wp_json_encode( array( 'places' => array( array( 'id' => 'ChIJfound_PLACE_id1' ) ) ) ) );
		}
		if ( false !== strpos( $url, 'ChIJbadplace000' ) ) {
			return $res( 403, wp_json_encode( array( 'error' => array( 'message' => 'API key not valid.' ) ) ) );
		}
		return $res( 200, wp_json_encode( array(
			'rating' => 4.6, 'userRatingCount' => 212, 'googleMapsUri' => 'https://maps.google.com/?cid=1',
			'reviews' => array(
				array( 'rating' => 5, 'text' => array( 'text' => 'Great <script>alert(1)</script> bar', 'languageCode' => 'en' ), 'originalText' => array( 'text' => 'Great bar', 'languageCode' => 'en' ), 'relativePublishTimeDescription' => '2 weeks ago', 'authorAttribution' => array( 'displayName' => 'Sam P', 'uri' => 'https://www.google.com/maps/contrib/1', 'photoUri' => 'https://lh3.googleusercontent.com/a.png' ), 'googleMapsUri' => 'https://www.google.com/maps/reviews/1', 'flagContentUri' => 'https://www.google.com/local/review/rap/report?x=1' ),
				array( 'rating' => 4, 'text' => array( 'text' => 'Buen sitio', 'languageCode' => 'en' ), 'originalText' => array( 'text' => 'Buen sitio', 'languageCode' => 'es' ), 'authorAttribution' => array( 'displayName' => 'Al', 'uri' => 'javascript:alert(1)', 'photoUri' => 'http://insecure/a.png' ), 'googleMapsUri' => 'https://www.google.com/maps/reviews/2' ),
			),
		) ) );
	}
	if ( 0 === strpos( $url, 'https://photos.test/' ) ) {
		if ( false !== strpos( $url, 'missing' ) ) {
			return $res( 404, 'no' );
		}
		$im = imagecreatetruecolor( 600, 400 ); imagefill( $im, 0, 0, imagecolorallocate( $im, 200, 60, 150 ) );
		ob_start(); imagejpeg( $im ); $jpg = ob_get_clean();
		if ( ! empty( $args['filename'] ) ) { file_put_contents( $args['filename'], $jpg ); }
		return array( 'headers' => array( 'content-type' => 'image/jpeg' ), 'body' => $jpg, 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array(), 'filename' => $args['filename'] ?? null );
	}
	return $pre;
}, 10, 3 );
add_filter( 'http_request_host_is_external', '__return_true' );

// Clean slate.
foreach ( get_posts( array( 'post_type' => 'cec_event', 'post_status' => 'any', 'posts_per_page' => -1, 's' => 'GB ' ) ) as $p ) { wp_delete_post( $p->ID, true ); }
foreach ( get_terms( array( 'taxonomy' => 'cec_venue', 'hide_empty' => false, 'search' => 'GB ' ) ) as $t ) { wp_delete_term( $t->term_id, 'cec_venue' ); }
foreach ( array( CEC_Guide_Log::OPTION, CEC_Venue_Reviews::KEY_OPTION, CEC_Venue_Reviews::CAP_OPTION, CEC_Venue_Reviews::USAGE_OPTION ) as $o ) { delete_option( $o ); }

$mk = function ( $name, $city, $region = 'OH' ) {
	$t = wp_insert_term( $name, 'cec_venue' ); $t = is_wp_error( $t ) ? (int) $t->get_error_data() : (int) $t['term_id'];
	update_term_meta( $t, 'cec_city', $city ); update_term_meta( $t, 'cec_region', $region ); update_term_meta( $t, 'cec_address', '1 Main St' );
	return $t;
};
$at = function ( $title, $days, $time, $venue ) {
	$p = wp_insert_post( array( 'post_type' => 'cec_event', 'post_status' => 'publish', 'post_title' => $title, 'post_content' => 'x' ) );
	update_post_meta( $p, '_cec_start', gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . " +$days days" ) ) . 'T' . $time );
	update_post_meta( $p, '_cec_location_mode', 'in_person' );
	wp_set_object_terms( $p, array( $venue ), 'cec_venue' );
	return $p;
};
$a1 = $mk( 'GB Leather Lounge', 'Columbus' ); $a2 = $mk( 'The GB Tavern', 'Columbus' ); $b1 = $mk( 'GB Queen City', 'Cincinnati' ); $hid = $mk( 'GB Hidden', 'Columbus' );
CEC_Venue_Guide::update( $a1, array( 'listed' => true, 'kind' => 'bar', 'summary' => 'Leather bar with bear night.', 'website' => 'https://gb.example', 'instagram' => 'https://instagram.com/gb' ) );
CEC_Venue_Guide::update( $a2, array( 'listed' => true, 'kind' => 'club' ) );
CEC_Venue_Guide::update( $b1, array( 'listed' => true, 'kind' => 'bar' ) );

echo "== Photos\n";
$check( 'http photo link refused', is_wp_error( CEC_Venue_Photos::set_from_url( $a1, 'exterior', 'http://photos.test/a.jpg' ) ) );
$check( 'unknown photo slot refused', is_wp_error( CEC_Venue_Photos::set( $a1, 'roof', 0 ) ) );
$check( 'non-image media refused', is_wp_error( CEC_Venue_Photos::set( $a1, 'exterior', wp_insert_post( array( 'post_type' => 'attachment', 'post_mime_type' => 'text/plain', 'post_title' => 'GB txt', 'post_status' => 'inherit' ) ) ) ) );
$r = CEC_Venue_Photos::set_from_url( $a1, 'exterior', 'https://photos.test/outside.jpg', 'https://www.instagram.com/p/gb1/' );
$check( 'outside photo copied into the media library', true === $r && CEC_Venue_Photos::id( $a1, 'exterior' ) > 0 );
$check( 'source page kept', 'https://www.instagram.com/p/gb1/' === CEC_Venue_Photos::data( $a1 )['exterior']['source'] );
CEC_Venue_Photos::set_from_url( $a1, 'interior', 'https://photos.test/inside.jpg' );
$check( 'inside photo saved, source defaults to the image link', CEC_Venue_Photos::id( $a1, 'interior' ) > 0 && 'https://photos.test/inside.jpg' === CEC_Venue_Photos::data( $a1 )['interior']['source'] );
$check( 'failed copy refused and logged', is_wp_error( CEC_Venue_Photos::set_from_url( $b1, 'exterior', 'https://photos.test/missing.jpg' ) ) && false !== strpos( wp_json_encode( CEC_Guide_Log::rows() ), 'Could not copy the exterior photo' ) );
CEC_Venue_Photos::set_from_url( $a2, 'exterior', 'https://photos.test/t.jpg' );
CEC_Venue_Photos::set_from_url( $a2, 'exterior', '' );
$check( 'empty link removes a photo', 0 === CEC_Venue_Photos::id( $a2, 'exterior' ) );

echo "== Banner\n";
$at( 'GB Bear Night', 3, '21:00', $a1 );
$at( 'GB Drag Brunch', 6, '11:00', $a1 );
$root = $at( 'GB Weekly Karaoke', 1, '21:00', $a1 );
update_post_meta( $root, '_cec_recurrence_rule', 'weekly' ); update_post_meta( $root, '_cec_recurrence_until', gmdate( 'Y-m-d', strtotime( '+40 days' ) ) );
CEC_Recurrence::update_series( $root );
$at( 'GB Hidden Party', 2, '22:00', $hid );
$g = do_shortcode( '[cec_venue_guide]' );
$check( 'no city -> banner layout', false !== strpos( $g, 'class="cec-gb"' ) && false !== strpos( $g, 'data-cec-guide' ) );
$check( 'eyebrow and heading', false !== strpos( $g, 'where are you heading tonight?' ) && false !== strpos( $g, 'Ohio&#039;s queer bars and spaces' ) );
$check( 'heading text can change', false !== strpos( do_shortcode( '[cec_venue_guide title="Bars near you" eyebrow=""]' ), 'Bars near you' ) );
$check( 'city buttons: All Ohio, Columbus (2) before Cincinnati (1)', false !== strpos( $g, '>All Ohio<' ) && strpos( $g, 'data-city="columbus"' ) < strpos( $g, 'data-city="cincinnati"' ) && false !== strpos( $g, 'Columbus <span class="cec-gb-count">2</span>' ) );
$check( 'one card per listed Ohio place, unlisted left out', 3 === substr_count( $g, 'class="cec-gb-card"' ) && false === strpos( $g, 'GB Hidden' ) );
$check( 'card has outside photo with alt text', 1 === preg_match( '#<img class="cec-gb-card-img" src="[^"]+" alt="Outside GB Leather Lounge"#', $g ) );
$check( 'no photo -> colour panel with initials ("The" skipped)', false !== strpos( $g, '<span class="cec-gb-card-fallback" aria-hidden="true">GT</span>' ) );
$check( 'card shows kind, city and next date', false !== strpos( $g, 'cec-gb-card-kind">Nightclub<' ) && false !== strpos( $g, 'cec-gb-card-city">Columbus<' ) && false !== strpos( $g, 'cec-gb-card-next">Next: ' ) );
$check( 'cards link to the venue page (works without JavaScript)', false !== strpos( $g, 'href="' . esc_url( get_term_link( $a1 ) ) . '"' ) );
$dpos = strpos( $g, 'class="cec-gb-panel"' );
$det  = substr( $g, $dpos, strpos( $g, 'application/ld+json' ) - $dpos );
$check( 'a hidden details card per place', 3 === substr_count( $det, '<article class="cec-gb-detail"' ) && 3 === substr_count( $det, ' hidden tabindex="-1"' ) );
$check( 'details card uses the inside photo', 1 === preg_match( '#cec-gb-detail-media"><img src="[^"]+" alt="Inside GB Leather Lounge"#', $det ) );
$check( 'details: summary, address, links', false !== strpos( $det, 'Leather bar with bear night.' ) && false !== strpos( $det, '1 Main St, Columbus' ) && false !== strpos( $det, 'https://instagram.com/gb' ) );
$karaoke = substr_count( $det, 'GB Weekly Karaoke' );
$check( 'coming up: weekly night once, marked Repeats, then dates in order', 1 === $karaoke && false !== strpos( $det, 'cec-gb-event-repeats' ) && strpos( $det, 'GB Weekly Karaoke' ) < strpos( $det, 'GB Bear Night' ) && strpos( $det, 'GB Bear Night' ) < strpos( $det, 'GB Drag Brunch' ) );
$check( 'place with no events says so', false !== strpos( $det, 'Nothing on our calendar here yet.' ) );
$check( '"All events at" button', false !== strpos( $det, 'All events at GB Leather Lounge' ) );
$check( 'calendar button', false !== strpos( $g, 'See every event on the calendar' ) );
$check( 'script and CSS enqueued', wp_script_is( 'cec-guide', 'enqueued' ) && wp_style_is( 'cec-guide', 'enqueued' ) );
$check( 'no reviews box without a Google key', false === strpos( $g, 'cec-gb-reviews' ) );
$l = do_shortcode( '[cec_venue_guide city="Columbus"]' );
$check( 'city= keeps the plain list (city pages)', false !== strpos( $l, 'cec-guide-list' ) && false === strpos( $l, 'cec-gb-track' ) && false === strpos( $l, 'GB Queen City' ) );
$check( 'layout="list" forces the list', false !== strpos( do_shortcode( '[cec_venue_guide layout="list"]' ), 'cec-guide-city' ) );
$c = do_shortcode( '[cec_city_page city="Columbus" region="OH"]' );
// 1.64.0: city pages show their bars as the guide's photo cards, one city, no city buttons.
$check( 'city page shows its bars as photo cards', false !== strpos( $c, 'Bars and places in Columbus' ) && false !== strpos( $c, 'cec-gb-track' ) && false === strpos( $c, 'cec-gb-cities' ) );

echo "== Call to action\n";
$cta = do_shortcode( '[cec_guide_cta]' );
$check( 'default call to action', false !== strpos( $cta, 'Find your people with COL&amp;B' ) && false !== strpos( $cta, '/member-area/' ) && false !== strpos( $cta, '/submit-an-event-2/' ) && 3 === substr_count( $cta, '<li>' ) );
$check( 'no picture -> wordmark panel', false !== strpos( $cta, 'cec-cta-mark' ) );
$cta2 = do_shortcode( '[cec_guide_cta title="Hi" points="One|Two" button2="" image="https://colandb.example/x.png"]' );
$check( 'texts, points and picture can change; empty button left out', false !== strpos( $cta2, '>Hi<' ) && 2 === substr_count( $cta2, '<li>' ) && false === strpos( $cta2, 'submit-an-event' ) && false !== strpos( $cta2, 'https://colandb.example/x.png' ) );
$check( 'non-https picture ignored', false === strpos( do_shortcode( '[cec_guide_cta image="javascript:alert(1)"]' ), 'javascript' ) );

echo "== Google reviews\n";
$check( 'bad place id refused', is_wp_error( CEC_Venue_Reviews::set_place_id( $a1, 'x"><script>' ) ) );
CEC_Venue_Reviews::set_place_id( $a1, 'ChIJleather_lounge_1' );
$check( 'no key -> no request', is_wp_error( CEC_Venue_Reviews::fetch( $a1 ) ) && ! $GLOBALS['gb_calls'] );
update_option( CEC_Venue_Reviews::KEY_OPTION, 'TESTKEY123', false );
$g = do_shortcode( '[cec_venue_guide]' );
$check( 'reviews box only for a place with a place id', 1 === substr_count( $g, 'class="cec-gb-reviews"' ) && false !== strpos( $g, 'guide/reviews/' . $a1 ) );
$check( 'API key never in the page', false === strpos( $g, 'TESTKEY123' ) );
$check( 'free Google Maps link for no-script', false !== strpos( $g, 'place_id:ChIJleather_lounge_1' ) );
$d = CEC_Venue_Reviews::fetch( $a1 );
$call = end( $GLOBALS['gb_calls'] );
$check( 'one Place Details call with only the needed fields', 1 === count( $GLOBALS['gb_calls'] ) && false !== strpos( $call['url'], '/v1/places/ChIJleather_lounge_1' ) && 'rating,userRatingCount,googleMapsUri,reviews' === $call['args']['headers']['X-Goog-FieldMask'] && 'TESTKEY123' === $call['args']['headers']['X-Goog-Api-Key'] );
$check( 'rating, count and reviews returned', 4.6 === $d['rating'] && 212 === $d['count'] && 2 === count( $d['reviews'] ) && 'Sam P' === $d['reviews'][0]['author'] );
$check( 'tags stripped from review text', false === strpos( $d['reviews'][0]['text'], '<script' ) );
$check( 'non-https links dropped', '' === $d['reviews'][1]['author_url'] && '' === $d['reviews'][1]['photo'] );
$check( 'translated review marked', ! $d['reviews'][0]['translated'] && $d['reviews'][1]['translated'] );
$check( 'nothing about the reviews saved', false === strpos( wp_json_encode( get_term_meta( $a1 ) ), 'Sam P' ) && false === strpos( wp_json_encode( wp_load_alloptions() ), 'Sam P' ) );
$check( 'counted this month', 1 === CEC_Venue_Reviews::usage()['details'] );
update_option( CEC_Venue_Reviews::CAP_OPTION, '2', false );
CEC_Venue_Reviews::fetch( $a1 );
$n = count( $GLOBALS['gb_calls'] );
$capped = CEC_Venue_Reviews::fetch( $a1 );
$check( 'monthly limit stops calls', is_wp_error( $capped ) && 'cec_reviews_cap' === $capped->get_error_code() && count( $GLOBALS['gb_calls'] ) === $n );
CEC_Venue_Reviews::fetch( $a1 );
$check( 'limit logged once', 1 === substr_count( wp_json_encode( CEC_Guide_Log::rows() ), 'Monthly review limit' ) );
$u = CEC_Venue_Reviews::usage(); $u['month'] = '2000-01'; update_option( CEC_Venue_Reviews::USAGE_OPTION, $u, false );
$check( 'new month starts at zero', 0 === CEC_Venue_Reviews::usage()['details'] && ! is_wp_error( CEC_Venue_Reviews::fetch( $a1 ) ) );
update_option( CEC_Venue_Reviews::CAP_OPTION, '900', false );
CEC_Venue_Reviews::set_place_id( $a2, 'ChIJbadplace000' );
$check( 'Google refusal logged with its message', is_wp_error( CEC_Venue_Reviews::fetch( $a2 ) ) && false !== strpos( wp_json_encode( CEC_Guide_Log::rows() ), 'API key not valid.' ) );
$f = CEC_Venue_Reviews::find_place_id( $b1 );
$call = end( $GLOBALS['gb_calls'] );
$check( 'place look-up is IDs only and saves the id', 'ChIJfound_PLACE_id1' === $f && 'places.id' === $call['args']['headers']['X-Goog-FieldMask'] && 'ChIJfound_PLACE_id1' === CEC_Venue_Reviews::place_id( $b1 ) && false !== strpos( $call['args']['body'], 'GB Queen City, 1 Main St, Cincinnati' ) );

echo "GBIDS $a1 $a2 $b1 $hid\n";
