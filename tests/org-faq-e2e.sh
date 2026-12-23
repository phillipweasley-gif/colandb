#!/usr/bin/env bash
# Questions and answers on organization and titleholder pages, their search
# titles, and [cec_orgs_faq] for the Organizations page (CEC 1.60.0).
# Loads real pages over HTTP: the "Questions about <group>" section (next
# event with date, time, place and price; what's coming up; regular weekly
# and monthly nights in plain words; where it meets; how to join), questions
# left out when there's nothing true to say, the FAQPage JSON-LD matching
# the page, extra questions from wp-admin and the intake route (checked,
# escaped, links clickable), titleholder wording, hidden and out-of-state
# groups left out, and the page title and description with the next date.
# Runs without Yoast SEO, then again with it if YOAST_ZIP points to a Yoast
# SEO zip (as on colandb.com), where a title typed into Yoast's own box
# for the group must win. Creates and deletes its own "ZZ Faq" data.
# Usage: WPTEST=<folder from tests/setup.sh> [YOAST_ZIP=wordpress-seo.zip] bash tests/org-faq-e2e.sh
# Needs jq.
S=${WPTEST:?set WPTEST to the folder created by tests/setup.sh}
REPO=$(cd "$(dirname "$0")/.." && pwd)
cd $S/wordpress
W="php $S/wp-cli.phar --allow-root"
H=http://localhost:8899
T=$S/orgfaq; rm -rf $T; mkdir -p $T
PASS=0; FAIL=0
ok()   { if [ "$2" = "1" ]; then echo "PASS $1"; PASS=$((PASS+1)); else echo "FAIL $1${3:+ (got: $3)}"; FAIL=$((FAIL+1)); fi; }
ev()   { $W eval "$1" 2>&1; }
has()  { grep -qF -- "$2" "$1" && echo 1 || echo 0; }
lacks(){ grep -qF -- "$2" "$1" && echo 0 || echo 1; }
title(){ php -r 'preg_match("#<title>(.*?)</title>#s", file_get_contents($argv[1]), $m); echo html_entity_decode($m[1] ?? "", ENT_QUOTES | ENT_HTML5, "UTF-8");' "$1"; }
desc() { php -r 'preg_match("#<meta name=\"description\" content=\"([^\"]*)\"#", file_get_contents($argv[1]), $m); echo html_entity_decode($m[1] ?? "", ENT_QUOTES | ENT_HTML5, "UTF-8");' "$1"; }
# The FAQPage JSON-LD as JSON (empty when none).
faqld(){ php -r 'foreach (preg_match_all("#<script type=\"application/ld\+json\"[^>]*>(.*?)</script>#s", file_get_contents($argv[1]), $m) ? $m[1] : array() as $j) { $e = json_decode($j, true); if (($e["@type"] ?? "") === "FAQPage") { echo json_encode($e); } }' "$1"; }
# The visible questions (h3s inside the FAQ section), one per line.
qs()   { php -r '$h = file_get_contents($argv[1]); $i = strpos($h, "cec-org-faq"); if (false === $i) { exit; } preg_match_all("#<h3[^>]*>(.*?)</h3>#s", substr($h, $i), $m); foreach ($m[1] as $q) { echo html_entity_decode($q, ENT_QUOTES | ENT_HTML5, "UTF-8"), "\n"; }' "$1"; }
# The FAQ section's text only.
faqtext(){ php -r '$h = file_get_contents($argv[1]); $i = strpos($h, "<section class=\"cec-org-card cec-org-faq"); if (false === $i) { exit; } $s = substr($h, $i); $s = substr($s, 0, strpos($s, "</section>")); echo html_entity_decode(preg_replace("/\s+/", " ", strip_tags(str_replace(array("</p>", "</li>", "</h3>"), " ", $s))), ENT_QUOTES | ENT_HTML5, "UTF-8");' "$1"; }
cleanup(){
	ev 'foreach ( get_posts( array( "post_type" => array( "cec_event", "page" ), "post_status" => "any", "posts_per_page" => -1, "fields" => "ids" ) ) as $i ) { if ( 0 === strpos( get_the_title( $i ), "ZZ Faq" ) ) { wp_delete_post( $i, true ); } } foreach ( array( "cec_venue" => array( "ZZ Faq Bar" ), "cec_partner_org" => array( "ZZ Faq Group", "ZZ Faq Quiet", "ZZ Faq Holder", "ZZ Faq Hidden", "ZZ Faq Indy", "ZZ Faq Statewide" ) ) as $tax => $names ) { foreach ( $names as $n ) { $t = get_term_by( "name", $n, $tax ); if ( $t ) { wp_delete_term( $t->term_id, $tax ); } } }' >/dev/null
}
# event <title> <start> <end> [status]
event(){
	local id; id=$($W post create --post_type=cec_event --post_status=${4:-publish} --post_title="$1" --post_content="Come along." --porcelain 2>/dev/null)
	$W post meta update $id _cec_start "$2" >/dev/null
	$W post meta update $id _cec_end "$3" >/dev/null
	$W post meta update $id _cec_time_mode exact >/dev/null
	echo $id
}
org(){ ev '$t = wp_insert_term( "'"$1"'", "cec_partner_org", array( "description" => "'"$2"'" ) ); CEC_Orgs::save_profile( $t["term_id"], array( "kind" => "'"${5:-organization}"'", "listed" => "1", "city" => "'"$3"'", "state" => "'"$4"'" ) ); update_term_meta( $t["term_id"], "cec_region", CEC_Orgs::format_location( "'"$3"'", "'"$4"'" ) ); echo $t["term_id"];'; }
link(){ $W post term add $1 cec_partner_org $2 --by=id >/dev/null; }
page(){ curl -s "$(ev "echo get_term_link( (int) $1, 'cec_partner_org' );")" > $T/$2.html; }

rm -rf wp-content/plugins/community-events-calendar && cp -r $REPO/community-events-calendar wp-content/plugins/
$W plugin activate community-events-calendar >/dev/null 2>&1
$W plugin deactivate wordpress-seo >/dev/null 2>&1
$W option update timezone_string America/New_York >/dev/null
$W option update permalink_structure '/%postname%/' >/dev/null 2>&1; $W rewrite flush >/dev/null 2>&1
printf '<?php add_filter( "wp_is_application_passwords_available", "__return_true" );\n' > wp-content/mu-plugins/org-faq-test-app-passwords.php
$W user delete zzfaq-admin --yes >/dev/null 2>&1
$W user create zzfaq-admin zzfaq-admin@example.invalid --role=administrator >/dev/null
ADMIN=$(printf 'zzfaq-admin:%s' "$($W user application-password create zzfaq-admin Claude --porcelain)" | base64 -w0)
SITE=$(ev 'echo CEC_Event_Helper::site_name();')
cleanup
rm -f wp-content/debug.log

BAR=$(ev '$t = wp_insert_term( "ZZ Faq Bar", "cec_venue" ); update_term_meta( $t["term_id"], "cec_address", "1 Faq St" ); update_term_meta( $t["term_id"], "cec_city", "Columbus" ); update_term_meta( $t["term_id"], "cec_region", "OH" ); echo $t["term_id"];')
GROUP=$(org "ZZ Faq Group" "Socials and demos for the curious." Columbus OH)
ev 'CEC_Orgs::save_profile( '$GROUP', array( "highlights" => array( "Safety Education", "Live Demos" ), "socials" => array( "telegram" => "https://t.me/+zzfaq", "website" => "https://zzfaq.example" ), "ask" => array( "fetlife" ) ) );' >/dev/null
QUIET=$(org "ZZ Faq Quiet" "" Cincinnati OH)
HOLDER=$(org "ZZ Faq Holder" "Leather educator." Dayton OH titleholder)
ev 'CEC_Orgs::save_profile( '$HOLDER', array( "title" => "Mr ZZ Leather", "year" => "2026", "producer" => "ZZ Contest" ) );' >/dev/null
HIDDEN=$(org "ZZ Faq Hidden" "Should never show." Columbus OH)
ev 'CEC_Org_Visibility::set_hidden( '$HIDDEN', true );' >/dev/null
INDY=$(org "ZZ Faq Indy" "Out of state." Indianapolis IN)
STATEWIDE=$(org "ZZ Faq Statewide" "Covers the whole state." "" OH)

# Group: a one-off paid night (next), a weekly series, a 3rd-Friday monthly
# series, plus a past, a cancelled and a draft event that must never show.
ONE=$(event "ZZ Faq Kickoff" 2027-01-05T19:00 2027-01-05T22:00)
$W post term set $ONE cec_venue $BAR --by=id >/dev/null; link $ONE $GROUP
$W post meta update $ONE _cec_admission_status paid >/dev/null; $W post meta update $ONE _cec_price_amount 10 >/dev/null
WEEK=$(event "ZZ Faq Wednesday Social" 2027-01-06T20:00 2027-01-06T23:00)
$W post term set $WEEK cec_venue $BAR --by=id >/dev/null; link $WEEK $GROUP
ev 'update_post_meta( '$WEEK', "_cec_recurrence_rule", "weekly" ); update_post_meta( '$WEEK', "_cec_recurrence_until", "2027-02-24" ); CEC_Recurrence::generate_occurrences( '$WEEK' );' >/dev/null
MONTH=$(event "ZZ Faq Demo Night" 2027-01-15T18:00 2027-01-15T21:00)
$W post term set $MONTH cec_venue $BAR --by=id >/dev/null; link $MONTH $GROUP
ev 'update_post_meta( '$MONTH', "_cec_recurrence_rule", "monthly_weekday" ); update_post_meta( '$MONTH', "_cec_recurrence_ordinals", "3" ); update_post_meta( '$MONTH', "_cec_recurrence_weekdays", "5" ); update_post_meta( '$MONTH', "_cec_recurrence_until", "2027-06-30" ); CEC_Recurrence::generate_occurrences( '$MONTH' );' >/dev/null
PAST=$(event "ZZ Faq Old Party" 2026-01-05T19:00 2026-01-05T22:00); link $PAST $GROUP
GONE=$(event "ZZ Faq Cancelled Thing" 2027-01-04T19:00 2027-01-04T22:00); link $GONE $GROUP
$W post meta update $GONE _cec_event_status cancelled >/dev/null
DRAFT=$(event "ZZ Faq Secret Draft" 2027-01-03T19:00 2027-01-03T22:00 draft); link $DRAFT $GROUP
# Hidden and out-of-state groups each get an event.
HEV=$(event "ZZ Faq Hidden Night" 2027-01-07T19:00 2027-01-07T22:00); link $HEV $HIDDEN
IEV=$(event "ZZ Faq Indy Night" 2027-01-08T19:00 2027-01-08T22:00); link $IEV $INDY
OCC=$(ev 'echo count( get_posts( array( "post_type" => "cec_event", "post_status" => "publish", "posts_per_page" => -1, "fields" => "ids", "meta_key" => "_cec_recurrence_parent_id", "meta_value" => '$WEEK' ) ) );')
ok "weekly series made its later dates" $([ "$OCC" -ge 6 ] && echo 1 || echo 0) "$OCC"

pkill -f "php -S 127.0.0.1:8899" 2>/dev/null; sleep 0.5
(PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8899 -t . >/dev/null 2>&1 &); sleep 1.5

page_checks(){
	echo "== Group page ($1)"
	page $GROUP group
	Q=$(qs $T/group.html); X=$(faqtext $T/group.html)
	ok "FAQ section with heading" $(has $T/group.html 'Questions about ZZ Faq Group</h2>')
	ok "FAQ sits below the events list" $(php -r '$h = file_get_contents($argv[1]); echo (strpos($h, "id=\"cec-org-events\"") < strpos($h, "id=\"cec-org-faq\"")) ? 1 : 0;' $T/group.html)
	ok "what is it: city and state" $(echo "$X" | grep -qF "ZZ Faq Group is a community group based in Columbus, OH." && echo 1 || echo 0)
	ok "what is it: own words and focus" $(echo "$X" | grep -qF "Socials and demos for the curious. Focus: Safety Education and Live Demos." && echo 1 || echo 0)
	ok "next event: the one-off, with date, time, place and price" $(echo "$X" | grep -qF "ZZ Faq Kickoff, Tue, Jan 5, 2027 7:00 pm – 10:00 pm EST, at ZZ Faq Bar, Columbus, OH. Admission: \$10." && echo 1 || echo 0) "$(echo "$X" | grep -o 'ZZ Faq Kickoff, [^?]*Admission[^.]*' | head -1)"
	ok "coming up: the weekly series listed once" $([ "$(echo "$X" | grep -o 'ZZ Faq Wednesday Social (' | wc -l)" = 1 ] && echo 1 || echo 0)
	ok "coming up: dates in order" $(echo "$X" | grep -qF "Tue, Jan 5, 2027: ZZ Faq Kickoff (ZZ Faq Bar, Columbus, OH) Wed, Jan 6, 2027: ZZ Faq Wednesday Social (ZZ Faq Bar, Columbus, OH), repeats every Wednesday Fri, Jan 15, 2027: ZZ Faq Demo Night" && echo 1 || echo 0)
	ok "regular nights: every Wednesday and 3rd Friday in plain words" $(echo "$X" | grep -qF "Yes: ZZ Faq Wednesday Social every Wednesday at ZZ Faq Bar, Columbus, OH and ZZ Faq Demo Night the 3rd Friday of each month at ZZ Faq Bar, Columbus, OH." && echo 1 || echo 0)
	ok "where it meets: venue with street address, once" $([ "$(echo "$X" | grep -o 'ZZ Faq Bar, Columbus, OH (1 Faq St)' | wc -l)" = 1 ] && echo 1 || echo 0)
	ok "how to join: its own links" $(has $T/group.html 'href="https://t.me/+zzfaq" rel="noopener noreferrer" target="_blank">Telegram</a>')
	ok "how to join: networks shared on request" $(echo "$X" | grep -qF "Their FetLife is shared on request" && echo 1 || echo 0)
	ok "past, cancelled and draft events never in the FAQ" $(echo "$X" | grep -qE "Old Party|Cancelled Thing|Secret Draft" && echo 0 || echo 1)
	ok "questions in order" $([ "$(echo "$Q" | head -6 | tr '\n' '|')" = "What is ZZ Faq Group?|When is the next ZZ Faq Group event?|What events does ZZ Faq Group have coming up?|Does ZZ Faq Group have a regular weekly or monthly event?|Where does ZZ Faq Group meet?|How do I join or contact ZZ Faq Group?|" ] && echo 1 || echo 0) "$(echo "$Q" | tr '\n' '|')"
	J=$(faqld $T/group.html)
	ok "FAQPage JSON-LD present" $([ -n "$J" ] && echo 1 || echo 0)
	ok "JSON-LD has the same questions as the page" $([ "$(echo "$J" | jq -r '.mainEntity[].name')" = "$Q" ] && echo 1 || echo 0)
	ok "JSON-LD answers are plain text with the dates" $(echo "$J" | jq -r '.mainEntity[1].acceptedAnswer.text' | grep -q '^ZZ Faq Kickoff, Tue, Jan 5, 2027' && echo 1 || echo 0) "$(echo "$J" | jq -r '.mainEntity[1].acceptedAnswer.text')"

	echo "== Group with no events, titleholder ($1)"
	page $QUIET quiet; QX=$(faqtext $T/quiet.html)
	ok "no events: says so, points to the calendar" $(echo "$QX" | grep -qF "No ZZ Faq Quiet events are on the COL&B community calendar right now. See everything on the community calendar." && echo 1 || echo 0) "$QX"
	ok "no events: no coming-up, regular or where questions" $(qs $T/quiet.html | grep -qE "coming up|regular|meet\?" && echo 0 || echo 1)
	ok "no links: no join question" $(qs $T/quiet.html | grep -q "join" && echo 0 || echo 1)
	page $HOLDER holder; HX=$(faqtext $T/holder.html)
	ok "titleholder: Who is, with title, year and producer" $(echo "$HX" | grep -qF "Who is ZZ Faq Holder? ZZ Faq Holder holds the title Mr ZZ Leather 2026 · Produced by ZZ Contest. Based in Dayton, OH." && echo 1 || echo 0) "$HX"
	ok "titleholder: Where can I see them next" $(qs $T/holder.html | grep -qF "Where can I see ZZ Faq Holder next?" && echo 1 || echo 0)
}

seo_checks(){
	echo "== Search title and description ($1, ending \"$2\")"
	ok "title: name, city, next date" $([ "$(title $T/group.html)" = "ZZ Faq Group – Columbus, OH · Next event Tue, Jan 5, 2027 $2" ] && echo 1 || echo 0) "$(title $T/group.html)"
	ok "title, no events: name and city" $([ "$(title $T/quiet.html)" = "ZZ Faq Quiet – Cincinnati, OH $2" ] && echo 1 || echo 0) "$(title $T/quiet.html)"
	ok "title, titleholder: their title" $([ "$(title $T/holder.html)" = "ZZ Faq Holder – Mr ZZ Leather 2026 $2" ] && echo 1 || echo 0) "$(title $T/holder.html)"
	D=$(desc $T/group.html)
	ok "description: where, then the next event" $(echo "$D" | grep -q "^ZZ Faq Group in Columbus, OH. Next: ZZ Faq Kickoff, Tue, Jan 5, 2027, 7 PM at ZZ Faq Bar, Columbus, OH." && echo 1 || echo 0) "$D"
	ok "description at most 155 characters" $([ "$(php -r 'echo mb_strlen($argv[1]);' "$D")" -le 155 ] && echo 1 || echo 0)
	ok "description, no events: a useful line" $([ "$(desc $T/quiet.html)" = "ZZ Faq Quiet in Cincinnati, OH. Upcoming events, how to get in touch and answers to common questions." ] && echo 1 || echo 0) "$(desc $T/quiet.html)"
}

page_checks "no Yoast"
seo_checks "no Yoast" "– $SITE"
ok "hidden group's page is still not found" $([ "$(curl -s -o /dev/null -w '%{http_code}' "$(ev "echo get_term_link( (int) $HIDDEN, 'cec_partner_org' );")")" = 404 ] && echo 1 || echo 0)

echo "== Extra questions: intake route"
B='http://127.0.0.1:8899/?rest_route=/cec/v1/intake'
req(){ curl -s -X "$1" "$B$2" -H "Authorization: Basic $ADMIN" -H 'Content-Type: application/json' ${3:+--data "$3"}; }
st(){ curl -s -o /dev/null -w '%{http_code}' -X "$1" "$B$2" -H "Authorization: Basic $ADMIN" -H 'Content-Type: application/json' ${3:+--data "$3"}; }
R=$(req POST /orgs/$GROUP '{"faq":[{"q":"Is there a dress code?","a":"No. Wear what you like <script>alert(1)</script> and see https://zzfaq.example/rules"}]}')
ok "saved through intake" $([ "$(echo "$R" | jq -r '.faq[0].q')" = "Is there a dress code?" ] && echo 1 || echo 0) "$R"
ok "GET shows it" $([ "$(req GET /orgs/$GROUP | jq -r '.faq | length')" = 1 ] && echo 1 || echo 0)
ok "missing answer refused (400)" $([ "$(st POST /orgs/$GROUP '{"faq":[{"q":"Only a question"}]}')" = 400 ] && echo 1 || echo 0)
ok "not a list refused (400)" $([ "$(st POST /orgs/$GROUP '{"faq":"text"}')" = 400 ] && echo 1 || echo 0)
ELEVEN=$(php -r '$a = array(); for ($i = 1; $i <= 11; $i++) { $a[] = array("q" => "Q$i?", "a" => "A$i."); } echo json_encode(array("faq" => $a));')
ok "more than 10 refused (400)" $([ "$(st POST /orgs/$GROUP "$ELEVEN")" = 400 ] && echo 1 || echo 0)
ok "a refused list left the saved one alone" $([ "$(req GET /orgs/$GROUP | jq -r '.faq | length')" = 1 ] && echo 1 || echo 0)
page $GROUP group
ok "extra question on the page, last" $([ "$(qs $T/group.html | tail -1)" = "Is there a dress code?" ] && echo 1 || echo 0)
ok "its answer is escaped" $(lacks $T/group.html '<script>alert(1)</script>')
ok "its link is clickable" $(has $T/group.html '<a href="https://zzfaq.example/rules"')
ok "and it's in the JSON-LD" $([ "$(faqld $T/group.html | jq -r '.mainEntity[-1].name')" = "Is there a dress code?" ] && echo 1 || echo 0)

echo "== Extra questions: wp-admin text box"
R=$(ev 'list( $rows, $problems ) = CEC_Org_Faq::parse_text( "Q: Do I need a membership?\nA: No.\nEveryone 21+ is welcome.\n\nQ: Question with no answer\n\nstray line" ); echo json_encode( array( $rows, $problems ) );')
ok "Q:/A: read, answer continues on the next line" $([ "$(echo "$R" | jq -r '.[0][0].a')" = "No.
Everyone 21+ is welcome." ] && echo 1 || echo 0) "$R"
ok "question without an answer reported, not saved" $([ "$(echo "$R" | jq -r '.[0] | length')" = 1 ] && echo "$R" | jq -r '.[1][]' | grep -q "Question with no answer" && echo 1 || echo 0)
ok "stray line reported" $(echo "$R" | jq -r '.[1][]' | grep -q "stray line" && echo 1 || echo 0)
NONCE=$(ev 'wp_set_current_user( get_user_by( "login", "zzfaq-admin" )->ID ); echo wp_create_nonce( "cec_org_profile_'$GROUP'" );')
R=$(ev 'wp_set_current_user( get_user_by( "login", "zzfaq-admin" )->ID ); $_POST = array( "cec_org_profile_nonce" => "'$NONCE'", "cec_org_faq" => "Q: Do I need a membership?\nA: No.\n\nQ: Bad one" ); CEC_Org_Faq::save_field( '$GROUP' ); echo json_encode( array( CEC_Org_Faq::custom( '$GROUP' ), get_transient( "cec_org_faq_problems_'$GROUP'" ) ) );')
ok "wp-admin save replaces the extra questions" $([ "$(echo "$R" | jq -r '.[0][0].q + "|" + (.[0] | length | tostring)')" = "Do I need a membership?|1" ] && echo 1 || echo 0) "$R"
ok "wp-admin save keeps a note of what was left out" $(echo "$R" | jq -r '.[1][]' | grep -q "Bad one" && echo 1 || echo 0)
ok "edit screen shows the box with the saved text" $(ev 'ob_start(); CEC_Org_Faq::edit_field( get_term( '$GROUP' ) ); echo ob_get_clean();' | grep -q 'Q: Do I need a membership?' && echo 1 || echo 0)
ok "wrong nonce changes nothing" $([ "$(ev 'wp_set_current_user( get_user_by( "login", "zzfaq-admin" )->ID ); $_POST = array( "cec_org_profile_nonce" => "bad", "cec_org_faq" => "" ); CEC_Org_Faq::save_field( '$GROUP' ); echo count( CEC_Org_Faq::custom( '$GROUP' ) );')" = 1 ] && echo 1 || echo 0)

echo "== [cec_orgs_faq] on the Organizations page"
mkpage(){ ev '$id = wp_insert_post( array( "post_type" => "page", "post_status" => "publish", "post_title" => "'"$1"'", "post_content" => "'"$2"'" ) ); echo get_permalink( $id );'; }
ORGS=$(mkpage "ZZ Faq Organizations" '[cec_orgs_faq]')
mkpage "ZZ Faq Columbus Events" '[cec_city_page city=\"Columbus\" region=\"Ohio\"]' >/dev/null
curl -s "$ORGS" > $T/orgs.html; OX=$(faqtext $T/orgs.html); OQ=$(qs $T/orgs.html)
ok "find-a-group question first" $([ "$(echo "$OQ" | head -1)" = "How do I find leather, kink and BDSM groups near me in Ohio?" ] && echo 1 || echo 0) "$(echo "$OQ" | head -1)"
ok "Columbus links to its city page" $(grep -o '<a href="[^"]*zz-faq-columbus-events/">Columbus</a>' $T/orgs.html | grep -q . && echo 1 || echo 0)
ok "a question per city, Columbus first" $(echo "$OQ" | grep -qx "What leather, kink and BDSM groups are in Columbus, Ohio?" && echo "$OQ" | grep -qx "What leather, kink and BDSM groups are in Cincinnati, Ohio?" && echo 1 || echo 0) "$OQ"
ok "group listed with its next event date" $(echo "$OX" | grep -qF "ZZ Faq Group (next event Tue, Jan 5, 2027: ZZ Faq Kickoff)" && echo 1 || echo 0)
ok "titleholders not listed as groups" $(echo "$OX" | grep -qF "ZZ Faq Holder" && echo 0 || echo 1)
ok "hidden group never shown" $(grep -qE "ZZ Faq Hidden" $T/orgs.html && echo 0 || echo 1)
ok "out-of-state group left out with state OH" $(grep -qF "ZZ Faq Indy" $T/orgs.html && echo 0 || echo 1)
ok "next group events with dates, soonest first" $(echo "$OX" | grep -qF "When is the next group event in Ohio? Tue, Jan 5, 2027: ZZ Faq Kickoff (ZZ Faq Group, ZZ Faq Bar, Columbus, OH) Wed, Jan 6, 2027: ZZ Faq Wednesday Social" && echo 1 || echo 0)
ok "regular nights listed" $(echo "$OX" | grep -qF "ZZ Faq Wednesday Social: every Wednesday, ZZ Faq Bar, Columbus, OH (ZZ Faq Group)" && echo 1 || echo 0)
ok "a group with no city: statewide question, no \"Elsewhere\"" $(echo "$OQ" | grep -qx "Which leather, kink and BDSM groups cover all of Ohio?" && ! grep -q "Elsewhere" $T/orgs.html && echo 1 || echo 0) "$(echo "$OQ" | tr '\n' '|')"
ok "find-a-group answer mentions statewide groups" $(echo "$OX" | grep -qF "Some groups cover all of Ohio." && echo 1 || echo 0)
ok "statewide question comes after the cities" $([ "$(echo "$OQ" | grep -n "cover all of Ohio" | cut -d: -f1)" -gt "$(echo "$OQ" | grep -n "in Cincinnati, Ohio" | cut -d: -f1)" ] && echo 1 || echo 0)
ok "how to get listed links the submit form" $(has $T/orgs.html '/submit-organization/">Submit an Organization or Titleholder</a>')
J=$(faqld $T/orgs.html)
ok "FAQPage JSON-LD matches the questions" $([ "$(echo "$J" | jq -r '.mainEntity[].name')" = "$OQ" ] && echo 1 || echo 0)
ALL=$(mkpage "ZZ Faq All States" '[cec_orgs_faq state=\"\" heading=\"\"]')
curl -s "$ALL" > $T/all.html
ok "state=\"\": out-of-state group included with its state" $(qs $T/all.html | grep -qx "What leather, kink and BDSM groups are in Indianapolis, IN?" && echo 1 || echo 0) "$(qs $T/all.html | tr '\n' '|')"
ok "heading=\"\": no heading" $(lacks $T/all.html 'Questions about finding a group')

if [ -n "$YOAST_ZIP" ]; then
	$W plugin install "$YOAST_ZIP" --activate --force >/dev/null 2>&1
	ev '$o = get_option( "wpseo_titles" ); $o["company_alternate_name"] = "ZZB"; update_option( "wpseo_titles", $o ); if ( class_exists( "WPSEO_Options" ) ) { WPSEO_Options::clear_cache(); }' >/dev/null
	$W yoast index --reindex >/dev/null 2>&1
	page $GROUP group; page $QUIET quiet; page $HOLDER holder
	seo_checks "Yoast SEO" "| ZZB"
	ok "Yoast: FAQ JSON-LD still printed" $([ -n "$(faqld $T/group.html)" ] && echo 1 || echo 0)
	ok "Yoast: one description tag" $([ "$(grep -c '<meta name="description"' $T/group.html)" = 1 ] && echo 1 || echo 0)
	echo "== Yoast box typed by hand wins"
	ev '$m = get_option( "wpseo_taxonomy_meta", array() ); $m["cec_partner_org"]['$GROUP'] = array( "wpseo_title" => "Hand Title", "wpseo_desc" => "Hand description." ); update_option( "wpseo_taxonomy_meta", $m ); $t = get_term( '$GROUP' ); do_action( "edited_term", $t->term_id, $t->term_taxonomy_id, "cec_partner_org" );' >/dev/null
	$W yoast index --reindex >/dev/null 2>&1
	page $GROUP group
	ok "hand-typed title kept" $([ "$(title $T/group.html)" = "Hand Title" ] && echo 1 || echo 0) "$(title $T/group.html)"
	ok "hand-typed description kept" $([ "$(desc $T/group.html)" = "Hand description." ] && echo 1 || echo 0) "$(desc $T/group.html)"
	ev '$m = get_option( "wpseo_taxonomy_meta", array() ); unset( $m["cec_partner_org"]['$GROUP'] ); update_option( "wpseo_taxonomy_meta", $m );' >/dev/null
	$W plugin deactivate wordpress-seo >/dev/null 2>&1
fi

echo "== Clean"
ok "no plugin warnings in debug.log" $( [ -f wp-content/debug.log ] && grep -E 'community-events-calendar' wp-content/debug.log | grep -qiE 'warning|notice|fatal|deprecated' && echo 0 || echo 1)
[ -f wp-content/debug.log ] && grep -E 'community-events-calendar' wp-content/debug.log | head -5
cleanup
$W user delete zzfaq-admin --yes >/dev/null 2>&1
rm -f wp-content/mu-plugins/org-faq-test-app-passwords.php
pkill -f "php -S 127.0.0.1:8899" 2>/dev/null
echo; echo "$PASS passed, $FAIL failed"
[ $FAIL -eq 0 ]
