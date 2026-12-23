#!/usr/bin/env bash
# Bar guide banner, venue photos, details card, Google reviews (live, capped,
# never stored) and the COL&B call to action (Community Events Calendar 1.60.0).
# Usage: WPTEST=<folder from tests/setup.sh> bash tests/guide-banner-e2e.sh
#        (needs jq; Playwright for the browser part, NODE_PATH as in README)
S=${WPTEST:?set WPTEST to the folder created by tests/setup.sh}
REPO=$(cd "$(dirname "$0")/.." && pwd)
cd $S/wordpress
W="php $S/wp-cli.phar --allow-root"
rm -rf wp-content/plugins/community-events-calendar && cp -r $REPO/community-events-calendar wp-content/plugins/
$W plugin activate community-events-calendar >/dev/null 2>&1
rm -f wp-content/debug.log
OUT=$(timeout 300 $W eval-file $REPO/tests/guide-banner-e2e.php 2>&1)
echo "$OUT" | grep -v '^GBIDS' | sed -e 's/^1 /PASS /' -e 's/^0 /FAIL /'
PASS=$(echo "$OUT" | grep -c '^1 '); FAIL=$(echo "$OUT" | grep -c '^0 ')
echo "$OUT" | grep -vE '^[01] |^== |^GBIDS' | head -20
read -r A1 A2 B1 HID <<<"$(echo "$OUT" | grep '^GBIDS' | cut -d' ' -f2-)"
ok(){ if [ "$2" = "1" ]; then echo "PASS $1"; PASS=$((PASS+1)); else echo "FAIL $1"; FAIL=$((FAIL+1)); fi; }

# Fake Google for the web server (same answers as the PHP test).
cat > wp-content/mu-plugins/gb-test-mock.php <<'PHP'
<?php
add_filter( 'wp_is_application_passwords_available', '__return_true' );
add_filter( 'http_request_host_is_external', '__return_true' );
add_filter( 'pre_http_request', function ( $pre, $args, $url ) {
	if ( 0 === strpos( $url, 'https://places.googleapis.com/' ) ) {
		$n = (int) get_option( 'gb_test_google_calls', 0 ) + 1; update_option( 'gb_test_google_calls', $n, false );
		$body = wp_json_encode( array( 'rating' => 4.6, 'userRatingCount' => 212, 'googleMapsUri' => 'https://maps.google.com/?cid=1', 'reviews' => array(
			array( 'rating' => 5, 'text' => array( 'text' => 'Friendly bartenders, great leather night and a <b>packed</b> patio in summer.', 'languageCode' => 'en' ), 'relativePublishTimeDescription' => '2 weeks ago', 'authorAttribution' => array( 'displayName' => 'Sam P', 'uri' => 'https://www.google.com/maps/contrib/1', 'photoUri' => '' ), 'googleMapsUri' => 'https://www.google.com/maps/reviews/1', 'flagContentUri' => 'https://www.google.com/local/review/rap/report?x=1' ),
			array( 'rating' => 4, 'text' => array( 'text' => str_repeat( 'Long review that goes on. ', 20 ), 'languageCode' => 'en' ), 'relativePublishTimeDescription' => 'a month ago', 'authorAttribution' => array( 'displayName' => 'Jordan', 'uri' => 'https://www.google.com/maps/contrib/2' ), 'googleMapsUri' => 'https://www.google.com/maps/reviews/2' ),
		) ) );
		return array( 'headers' => array(), 'body' => $body, 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array(), 'filename' => null );
	}
	if ( 0 === strpos( $url, 'https://photos.test/' ) ) {
		$im = imagecreatetruecolor( 800, 600 ); imagefill( $im, 0, 0, imagecolorallocate( $im, 40, 90, 160 ) );
		ob_start(); imagejpeg( $im ); $jpg = ob_get_clean();
		if ( ! empty( $args['filename'] ) ) { file_put_contents( $args['filename'], $jpg ); }
		return array( 'headers' => array( 'content-type' => 'image/jpeg' ), 'body' => $jpg, 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array(), 'filename' => $args['filename'] ?? null );
	}
	return $pre;
}, 10, 3 );
// colandb.com is a dark site: show the test page the same way.
add_action( 'wp_head', function () { echo '<style>body,.wp-site-blocks{background:#0f1424!important;color:#ccc}h1,h2{color:#f5f4f7}a{color:#FF50D7}</style>'; } );
PHP
$W option update gb_test_google_calls 0 >/dev/null
$W user delete gb-admin --yes >/dev/null 2>&1; $W user delete gb-sub --yes >/dev/null 2>&1
$W user create gb-admin gb-admin@example.invalid --role=administrator >/dev/null
$W user create gb-sub gb-sub@example.invalid --role=subscriber >/dev/null
ADMIN=$(printf 'gb-admin:%s' "$($W user application-password create gb-admin Claude --porcelain)" | base64 -w0)
SUB=$(printf 'gb-sub:%s' "$($W user application-password create gb-sub Claude --porcelain)" | base64 -w0)
pkill -f "php -S 127.0.0.1:8899" 2>/dev/null; (PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8899 -t . >/dev/null 2>&1 &); sleep 1.5
H='http://127.0.0.1:8899'
R="$H/?rest_route=/cec/v1"

echo "== Reviews route"
hdr=$(curl -s -D - -o /tmp/gb-r.json "$R/guide/reviews/$A1")
ok "public, no sign-in needed: 200" $(echo "$hdr" | head -1 | grep -q ' 200' && echo 1 || echo 0)
ok "sent no-store (CDN can't keep review text)" $(echo "$hdr" | grep -qi '^cache-control: no-store' && echo 1 || echo 0)
ok "rating and two reviews" $([ "$(jq -r '"\(.rating)|\(.reviews|length)"' /tmp/gb-r.json)" = "4.6|2" ] && echo 1 || echo 0)
ok "key not in the answer" $(grep -q TESTKEY123 /tmp/gb-r.json && echo 0 || echo 1)
ok "unlisted place: 404" $([ "$(curl -s -o /dev/null -w '%{http_code}' "$R/guide/reviews/$HID")" = 404 ] && echo 1 || echo 0)
for i in $(seq 1 25); do curl -s -o /dev/null -w '%{http_code}\n' "$R/guide/reviews/$A1"; done > /tmp/gb-codes
ok "one visitor limited to 20 in 10 minutes (then 429 with a free Maps link)" $([ "$(grep -c 429 /tmp/gb-codes)" -ge 5 ] && curl -s "$R/guide/reviews/$A1" | jq -e '.maps_url | test("place_id:")' >/dev/null && echo 1 || echo 0)
$W transient delete --all >/dev/null 2>&1

echo "== Venue intake route (photos, place id)"
req(){ curl -s -X "$2" "$R/intake$3" -H "Authorization: Basic $1" -H 'Content-Type: application/json' ${4:+--data "$4"}; }
st(){ curl -s -o /dev/null -w '%{http_code}' -X "$2" "$R/intake$3" -H "Authorization: Basic $1" -H 'Content-Type: application/json' ${4:+--data "$4"}; }
ok "subscriber can't set photos" $([ "$(st "$SUB" POST /venues/$A2 '{"exterior_photo_url":"https://photos.test/x.jpg"}')" = 403 ] && echo 1 || echo 0)
r=$(req "$ADMIN" POST /venues/$A2 '{"exterior_photo_url":"https://photos.test/tavern.jpg","exterior_photo_source":"https://www.facebook.com/gbtavern/photos/1","google_place_id":"ChIJtavern_place_99"}')
ok "admin sets outside photo, source and place id" $([ "$(echo "$r" | jq -r '"\(.photos.exterior.id > 0)|\(.photos.exterior.source)|\(.google_place_id)"')" = "true|https://www.facebook.com/gbtavern/photos/1|ChIJtavern_place_99" ] && echo 1 || echo 0)
ok "http photo link -> 400" $([ "$(st "$ADMIN" POST /venues/$A2 '{"interior_photo_url":"http://photos.test/x.jpg"}')" = 400 ] && echo 1 || echo 0)
ok "bad place id -> 400" $([ "$(st "$ADMIN" POST /venues/$A2 '{"google_place_id":"<b>"}')" = 400 ] && echo 1 || echo 0)

echo "== wp-admin"
ADM=$($W eval 'wp_set_current_user( get_user_by( "login", "gb-admin" )->ID ); ob_start(); CEC_Guide_Admin::render(); $h = ob_get_clean(); echo ( false !== strpos( $h, "GB Leather Lounge" ) && false !== strpos( $h, "Monthly limit" ) && false === strpos( $h, "TESTKEY123" ) && false !== strpos( $h, "Review loads this month" ) && false !== strpos( $h, "Log" ) ) ? 1 : 0;' 2>&1)
ok "Bar Guide screen: places, photo status, review settings, log; key not shown" "$ADM"
SUBV=$($W eval 'wp_set_current_user( get_user_by( "login", "gb-sub" )->ID ); ob_start(); CEC_Guide_Admin::render(); echo "" === ob_get_clean() ? 1 : 0;' 2>&1)
ok "Bar Guide screen empty for non-admins" "$SUBV"
VF=$($W eval '$t = get_term( '$A1', "cec_venue" ); ob_start(); do_action( "cec_venue_edit_form_fields", $t, "cec_venue" ); $h = ob_get_clean(); echo ( false !== strpos( $h, "Outside photo" ) && false !== strpos( $h, "Inside photo" ) && false !== strpos( $h, "Google place ID" ) && false !== strpos( $h, "ChIJleather_lounge_1" ) ) ? 1 : 0;' 2>&1)
ok "venue screen has photo pickers and place id" "$VF"

echo "== Browser"
PAGE=$($W post create --post_type=page --post_status=publish --post_title='GB Bar Guide' --post_content='<p>Queer bars across Ohio.</p>[cec_venue_guide][cec_guide_cta]' --porcelain)
NODE_PATH=${NODE_PATH:-/opt/node-tools/node_modules} timeout 120 node $REPO/tests/guide-banner-e2e.js "$H/?page_id=$PAGE" "${GB_SHOTS:-/tmp/gb-shots}" > /tmp/gb-js.out 2>&1
cat /tmp/gb-js.out | sed -n '1,60p' | grep -E '^(PASS|FAIL|ERR)'
PASS=$((PASS + $(grep -c '^PASS' /tmp/gb-js.out))); FAIL=$((FAIL + $(grep -c '^FAIL' /tmp/gb-js.out) + $(grep -c '^ERR' /tmp/gb-js.out)))

pkill -f "php -S 127.0.0.1:8899" 2>/dev/null
# Clean up.
$W post delete $PAGE --force >/dev/null 2>&1
$W eval 'foreach ( get_posts( array( "post_type" => "cec_event", "post_status" => "any", "posts_per_page" => -1, "s" => "GB " ) ) as $p ) { wp_delete_post( $p->ID, true ); } foreach ( get_terms( array( "taxonomy" => "cec_venue", "hide_empty" => false, "search" => "GB " ) ) as $t ) { wp_delete_term( $t->term_id, "cec_venue" ); } foreach ( array( "cec_guide_log", "cec_guide_google_key", "cec_guide_reviews_cap", "cec_guide_reviews_usage", "gb_test_google_calls" ) as $o ) { delete_option( $o ); }' >/dev/null 2>&1
$W user delete gb-admin --yes >/dev/null 2>&1; $W user delete gb-sub --yes >/dev/null 2>&1
rm -f wp-content/mu-plugins/gb-test-mock.php
ok "no PHP warnings" $([ ! -s wp-content/debug.log ] && echo 1 || (tail -5 wp-content/debug.log; echo 0))
echo "RESULT: $PASS passed, $FAIL failed"
[ $FAIL = 0 ]
