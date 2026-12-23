#!/usr/bin/env bash
# Search titles, descriptions and Event data on single event pages
# (Community Events Calendar 1.56.0). Loads real event pages over HTTP and
# checks the <title>, the meta description and the schema.org Event JSON-LD:
# date and city in the title, a when-and-where description when there's no
# short description, a PostalAddress with the venue's city and state, the
# full-size image first, and the host's organization page as the organizer
# link (1.56.0); FAQPage data from an event's questions and no organizer
# claimed when there is no host (1.67.0). Runs without Yoast SEO, then again with it if YOAST_ZIP points to a
# Yoast SEO zip (as on colandb.com), where a title or description typed into
# Yoast's own box must win. Creates and deletes its own "ZZ Seo" events.
# Usage: WPTEST=<folder from tests/setup.sh> [YOAST_ZIP=wordpress-seo.zip] bash tests/event-seo-e2e.sh
S=${WPTEST:?set WPTEST to the folder created by tests/setup.sh}
REPO=$(cd "$(dirname "$0")/.." && pwd)
cd $S/wordpress
W="php $S/wp-cli.phar --allow-root"
H=http://localhost:8899
T=$S/eventseo; rm -rf $T; mkdir -p $T
PASS=0; FAIL=0
ok()   { if [ "$2" = "1" ]; then echo "PASS $1"; PASS=$((PASS+1)); else echo "FAIL $1${3:+ (got: $3)}"; FAIL=$((FAIL+1)); fi; }
ev()   { $W eval "$1" 2>&1; }
has()  { grep -qF -- "$2" "$1" && echo 1 || echo 0; }
lacks(){ grep -qF -- "$2" "$1" && echo 0 || echo 1; }
title(){ php -r 'preg_match("#<title>(.*?)</title>#s", file_get_contents($argv[1]), $m); echo html_entity_decode($m[1] ?? "", ENT_QUOTES | ENT_HTML5, "UTF-8");' "$1"; }
desc() { php -r 'preg_match("#<meta name=\"description\" content=\"([^\"]*)\"#", file_get_contents($argv[1]), $m); echo html_entity_decode($m[1] ?? "", ENT_QUOTES | ENT_HTML5, "UTF-8");' "$1"; }
# The Event JSON-LD, or one value from it: jsonld <file> <php expression on $e>
jsonld(){ php -r 'foreach (preg_match_all("#<script type=\"application/ld\+json\"[^>]*>(.*?)</script>#s", file_get_contents($argv[1]), $m) ? $m[1] : array() as $j) { $e = json_decode($j, true); if (($e["@type"] ?? "") === "Event") { echo eval("return " . $argv[2] . ";"); } }' "$1" "$2"; }
# The FAQPage JSON-LD, or one value from it: faq <file> <php expression on $f>
faq(){ php -r 'foreach (preg_match_all("#<script type=\"application/ld\+json\"[^>]*>(.*?)</script>#s", file_get_contents($argv[1]), $m) ? $m[1] : array() as $j) { $f = json_decode($j, true); if (($f["@type"] ?? "") === "FAQPage") { echo eval("return " . $argv[2] . ";"); } }' "$1" "$2"; }
cleanup(){ ev 'foreach ( get_posts( array( "post_type" => "cec_event", "post_status" => "any", "posts_per_page" => -1, "fields" => "ids" ) ) as $i ) { if ( 0 === strpos( get_the_title( $i ), "ZZ Seo" ) ) { wp_delete_post( $i, true ); } } foreach ( array( "cec_venue" => array( "ZZ Seo Bar", "ZZ Seo Hall" ), "cec_partner_org" => array( "ZZ Seo Org" ) ) as $tax => $names ) { foreach ( $names as $n ) { $t = get_term_by( "name", $n, $tax ); if ( $t ) { wp_delete_term( $t->term_id, $tax ); } } }' >/dev/null; }
# event <title> <start> <end or ""> [excerpt] [content]
event(){
	local id; id=$($W post create --post_type=cec_event --post_status=publish --post_title="$1" --post_excerpt="${4:-}" --post_content="${5:-Come along for a night out.}" --porcelain 2>/dev/null)
	$W post meta update $id _cec_start "$2" >/dev/null
	[ -n "$3" ] && $W post meta update $id _cec_end "$3" >/dev/null
	$W post meta update $id _cec_time_mode exact >/dev/null
	echo $id
}
page(){ curl -s "$(ev "echo get_permalink($1);")" > $T/$2.html; }

rm -rf wp-content/plugins/community-events-calendar && cp -r $REPO/community-events-calendar wp-content/plugins/
$W plugin activate community-events-calendar >/dev/null 2>&1
$W plugin deactivate wordpress-seo >/dev/null 2>&1
$W option update timezone_string America/New_York >/dev/null
$W option update permalink_structure '/%postname%/' >/dev/null 2>&1; $W rewrite flush >/dev/null 2>&1
SITE=$(ev 'echo CEC_Event_Helper::site_name();')
cleanup

# Venues: one with city/state/country (country typed "USA"), one with only a street line.
BAR=$(ev '$t = wp_insert_term( "ZZ Seo Bar", "cec_venue" ); update_term_meta( $t["term_id"], "cec_address", "202 E. Long St" ); update_term_meta( $t["term_id"], "cec_city", "Columbus" ); update_term_meta( $t["term_id"], "cec_region", "OH" ); update_term_meta( $t["term_id"], "cec_country", "USA" ); echo $t["term_id"];')
HALL=$(ev '$t = wp_insert_term( "ZZ Seo Hall", "cec_venue" ); update_term_meta( $t["term_id"], "cec_address", "1 Main St" ); echo $t["term_id"];')
ORG=$(ev '$t = wp_insert_term( "ZZ Seo Org", "cec_partner_org" ); echo $t["term_id"];')
ORGURL=$(ev "echo get_term_link( $ORG, 'cec_partner_org' );")

# A night out ending at 1:30 AM the next day, no short description, at the bar, hosted by the org, with a photo.
NIGHT=$(event "ZZ Seo Karaoke Night" 2027-03-12T19:00 2027-03-13T01:30 "" "Sing your heart out with friends. Drinks specials all night.")
$W post term set $NIGHT cec_venue $BAR --by=id >/dev/null
$W post term set $NIGHT cec_partner_org $ORG --by=id >/dev/null
php -r '$i = imagecreatetruecolor(1600, 1000); imagejpeg($i, $argv[1]);' $T/photo.jpg 2>/dev/null || cp $REPO/tests/*.jpg $T/photo.jpg 2>/dev/null
IMG=$($W media import $T/photo.jpg --post_id=$NIGHT --featured_image --porcelain 2>/dev/null)
# A weekend, with a short description, at the street-only hall.
WKND=$(event "ZZ Seo Leather Weekend" 2027-01-22T00:00 2027-01-24T23:59 "Three days of leather, workshops and a Saturday contest.")
$W post term set $WKND cec_venue $HALL --by=id >/dev/null
# Across months, and with the city already in its title.
ACROSS=$(event "ZZ Seo Columbus Bash" 2027-01-30T18:00 2027-02-01T12:00 "")
$W post term set $ACROSS cec_venue $BAR --by=id >/dev/null
# A national weekend with an FAQ section in its text (block comments, entities, a list and a link in the answers, a heading with no answer).
FAQ_HTML='<!-- wp:paragraph --><p>Intro.</p><!-- /wp:paragraph --><h2>Event details</h2><p>Details.</p><h2 class="x">Frequently asked questions</h2><p>Lead line.</p><!-- wp:heading {"level":3} --><h3>When is ZZ Seo Fest 2027?</h3><!-- /wp:heading --><p>July 29 &ndash; August 1, 2027, in Columbus.</p><h3>How much are tickets?</h3><p>From $259.</p><ul><li>On site: $309</li></ul><h3>Empty heading</h3><h3>Where do I &amp; my friends stay?</h3><p>At the <a href="https://example.com">host hotel</a>.</p><h2>Official links</h2><h3>Not a question</h3><p>Link list.</p>'
FEST=$(event "ZZ Seo Fest 2027" 2027-07-29T00:00 2027-08-01T23:59 "Short." "$FAQ_HTML")
# Online.
ONLINE=$(event "ZZ Seo Web Class" 2027-04-02T19:30 2027-04-02T21:00 "")
$W post meta update $ONLINE _cec_location_mode online >/dev/null
$W post meta update $ONLINE _cec_online_url "https://example.com/class" >/dev/null

pkill -f "php -S 127.0.0.1:8899" 2>/dev/null; sleep 0.5
(PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8899 -t . >/dev/null 2>&1 &); sleep 1.5

schema_checks() {
	echo "== Event data ($1)"
	page $NIGHT night
	ok "address is a PostalAddress" $([ "$(jsonld $T/night.html '$e["location"]["address"]["@type"]')" = PostalAddress ] && echo 1 || echo 0)
	ok "street, city and state" $([ "$(jsonld $T/night.html '$e["location"]["address"]["streetAddress"]."|".$e["location"]["address"]["addressLocality"]."|".$e["location"]["address"]["addressRegion"]')" = "202 E. Long St|Columbus|OH" ] && echo 1 || echo 0) "$(jsonld $T/night.html 'json_encode($e["location"])')"
	ok "country USA written as US" $([ "$(jsonld $T/night.html '$e["location"]["address"]["addressCountry"]')" = US ] && echo 1 || echo 0)
	ok "full-size photo first, card size second" $([ "$(jsonld $T/night.html 'count($e["image"]) . "|" . (false === strpos($e["image"][0], "x") || !preg_match("#-\d+x\d+\.#", $e["image"][0]) ? "full" : "sized")')" = "2|full" ] && echo 1 || echo 0) "$(jsonld $T/night.html 'json_encode($e["image"])')"
	ok "organizer links to the host's organization page" $([ "$(jsonld $T/night.html '$e["organizer"]["url"]')" = "$ORGURL" ] && echo 1 || echo 0)
	ok "start and end times unchanged" $([ "$(jsonld $T/night.html '$e["startDate"]."|".$e["endDate"]')" = "2027-03-12T19:00:00-05:00|2027-03-13T01:30:00-05:00" ] && echo 1 || echo 0) "$(jsonld $T/night.html '$e["startDate"]."|".$e["endDate"]')"
	page $WKND wknd
	ok "street only: address stays plain text" $([ "$(jsonld $T/wknd.html '$e["location"]["address"]')" = "1 Main St" ] && echo 1 || echo 0)
	ok "no host and no organization: no organizer claimed (1.67.0)" $([ "$(jsonld $T/wknd.html 'array_key_exists("organizer", $e) ? "yes" : "no"')" = no ] && echo 1 || echo 0) "$(jsonld $T/wknd.html 'json_encode($e["organizer"] ?? null)')"
	ok "linked organization named as organizer" $([ "$(jsonld $T/night.html '$e["organizer"]["name"]')" = "ZZ Seo Org" ] && echo 1 || echo 0)
	page $FEST fest
	ok "FAQPage data on an event with questions (1.67.0)" $([ "$(faq $T/fest.html 'count($f["mainEntity"])')" = 3 ] && echo 1 || echo 0) "$(faq $T/fest.html 'json_encode($f)')"
	ok "...questions in order, entities decoded, empty heading left out" $([ "$(faq $T/fest.html 'implode("|", array_column($f["mainEntity"], "name"))')" = "When is ZZ Seo Fest 2027?|How much are tickets?|Where do I & my friends stay?" ] && echo 1 || echo 0) "$(faq $T/fest.html 'implode("|", array_column($f["mainEntity"], "name"))')"
	ok "...answers plain text, list and link text kept" $([ "$(faq $T/fest.html '$f["mainEntity"][0]["acceptedAnswer"]["text"]."|".$f["mainEntity"][1]["acceptedAnswer"]["text"]."|".$f["mainEntity"][2]["acceptedAnswer"]["text"]')" = "July 29 – August 1, 2027, in Columbus.|From \$259. On site: \$309|At the host hotel." ] && echo 1 || echo 0) "$(faq $T/fest.html 'json_encode(array_column(array_column($f["mainEntity"], "acceptedAnswer"), "text"))')"
	ok "...questions after the next h2 not included" $(lacks $T/fest.html '"name":"Not a question"')
	ok "...one FAQPage block" $([ "$(grep -o '"@type":"FAQPage"' $T/fest.html | wc -l)" = 1 ] && echo 1 || echo 0)
	ok "...page still shows the questions as rows" $(has $T/fest.html 'cec-faq-item')
	ok "event without questions: no FAQPage" $(lacks $T/night.html 'FAQPage')
	page $ONLINE online
	ok "online event: VirtualLocation unchanged" $([ "$(jsonld $T/online.html '$e["location"]["@type"]')" = VirtualLocation ] && echo 1 || echo 0)
}

title_checks() {
	echo "== Titles and descriptions ($1, ending \"$2\")"
	page $NIGHT night; page $WKND wknd; page $ACROSS across; page $ONLINE online
	ok "night out: one date, time-free, city" $([ "$(title $T/night.html)" = "ZZ Seo Karaoke Night – Fri, Mar 12, 2027 · Columbus, OH $2" ] && echo 1 || echo 0) "$(title $T/night.html)"
	ok "weekend: date range, no city on file so none shown" $([ "$(title $T/wknd.html)" = "ZZ Seo Leather Weekend – Jan 22–24, 2027 $2" ] && echo 1 || echo 0) "$(title $T/wknd.html)"
	ok "across months, city already in the title not repeated" $([ "$(title $T/across.html)" = "ZZ Seo Columbus Bash – Jan 30 – Feb 1, 2027 $2" ] && echo 1 || echo 0) "$(title $T/across.html)"
	ok "online event says Online" $([ "$(title $T/online.html)" = "ZZ Seo Web Class – Fri, Apr 2, 2027 · Online $2" ] && echo 1 || echo 0) "$(title $T/online.html)"
}

desc_checks() {
	echo "== Descriptions ($1)"
	D=$(desc $T/night.html)
	ok "no short description: starts with when and where" $([ "${D:0:63}" = "Fri, Mar 12, 2027, 7 PM at ZZ Seo Bar, Columbus, OH. Sing your " ] && echo 1 || echo 0) "$D"
	ok "description at most 155 characters" $([ "$(php -r 'echo mb_strlen($argv[1]);' "$D")" -le 155 ] && echo 1 || echo 0)
	ok "short description kept as written" $([ "$(desc $T/wknd.html)" = "Three days of leather, workshops and a Saturday contest." ] && echo 1 || echo 0) "$(desc $T/wknd.html)"
	ok "online: 7:30 PM online" $(desc $T/online.html | grep -q '^Fri, Apr 2, 2027, 7:30 PM online\.' && echo 1 || echo 0) "$(desc $T/online.html)"
	ok "share preview title matches" $(has $T/night.html 'property="og:title" content="ZZ Seo Karaoke Night – Fri, Mar 12, 2027 · Columbus, OH')
}

schema_checks "no Yoast"
title_checks "no Yoast" "– $SITE"
ok "no Yoast: no description tag added by the plugin" $(lacks $T/night.html '<meta name="description"')
ok "other pages keep WordPress's own title" $(curl -s $H/ | grep -o "<title>[^<]*" | grep -q "^<title>$(php -r 'echo htmlspecialchars($argv[1]);' "$SITE")" && echo 1 || echo 0)

if [ -n "$YOAST_ZIP" ]; then
	$W plugin install "$YOAST_ZIP" --activate --force >/dev/null 2>&1
	ev '$o = get_option( "wpseo_titles" ); $o["company_alternate_name"] = "ZZB"; update_option( "wpseo_titles", $o ); $o = get_option( "wpseo_titles" ); $o["metadesc-cec_event"] = "%%excerpt%%"; update_option( "wpseo_titles", $o );' >/dev/null
	ev 'if ( class_exists( "WPSEO_Options" ) ) { WPSEO_Options::clear_cache(); }' >/dev/null
	$W yoast index --reindex >/dev/null 2>&1
	schema_checks "Yoast SEO"
	title_checks "Yoast SEO" "| ZZB"
	desc_checks "Yoast SEO"
	echo "== Yoast boxes typed by hand win"
	$W post meta update $NIGHT _yoast_wpseo_title "Hand Title" >/dev/null
	$W post meta update $NIGHT _yoast_wpseo_metadesc "Hand description." >/dev/null
	$W yoast index --reindex >/dev/null 2>&1
	page $NIGHT night
	ok "hand-typed SEO title kept" $([ "$(title $T/night.html)" = "Hand Title" ] && echo 1 || echo 0) "$(title $T/night.html)"
	ok "hand-typed description kept" $([ "$(desc $T/night.html)" = "Hand description." ] && echo 1 || echo 0) "$(desc $T/night.html)"
	$W plugin deactivate wordpress-seo >/dev/null 2>&1
fi

echo "== Clean"
ok "no plugin warnings in debug.log" $( [ -f wp-content/debug.log ] && grep -E 'community-events-calendar' wp-content/debug.log | grep -qiE 'warning|notice|fatal|deprecated' && echo 0 || echo 1)
cleanup
pkill -f "php -S 127.0.0.1:8899" 2>/dev/null
echo; echo "$PASS passed, $FAIL failed"
[ $FAIL -eq 0 ]
