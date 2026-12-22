#!/usr/bin/env bash
# One-week links for the events list (Community Events Calendar 1.55.0):
# `?cec_date_range=week-YYYY-MM-DD` shows the seven days starting that date,
# for the QR code on the weekly Instagram post. Checks which events fall in
# the week (edges, multi-day, no end time), the filter label, the AJAX
# filter, a real page load, the sort toggle, ended events, and that bad
# values fall back to All Upcoming. Creates and deletes its own "ZZ Wk" events.
# Usage: WPTEST=<folder from tests/setup.sh> bash tests/week-link-e2e.sh
S=${WPTEST:?set WPTEST to the folder created by tests/setup.sh}
REPO=$(cd "$(dirname "$0")/.." && pwd)
cd $S/wordpress
W="php $S/wp-cli.phar --allow-root"
PASS=0; FAIL=0
ok()   { if [ "$2" = "1" ]; then echo "PASS $1"; PASS=$((PASS+1)); else echo "FAIL $1 (got: $2)"; FAIL=$((FAIL+1)); fi; }
ev()   { $W eval "$1" 2>&1; }
cleanup(){ ev 'foreach ( get_posts( array( "post_type" => "cec_event", "post_status" => "any", "posts_per_page" => -1, "fields" => "ids" ) ) as $i ) { if ( 0 === strpos( get_the_title( $i ), "ZZ Wk" ) ) { wp_delete_post( $i, true ); } } if ( $p = get_page_by_path( "zz-week-list" ) ) { wp_delete_post( $p->ID, true ); }' >/dev/null; }
# event <title> <start: days from week start> <start time> <end: days from week start or "none"> <end time>
event(){
	local id; id=$($W post create --post_type=cec_event --post_status=publish --post_title="$1" --porcelain 2>/dev/null)
	ev "\$b = strtotime( '$WEEK' ); update_post_meta($id,'_cec_start',date( 'Y-m-d', \$b + ($2) * DAY_IN_SECONDS ).'T$3'); if ( 'none' !== '$4' ) { update_post_meta($id,'_cec_end',date( 'Y-m-d', \$b + ($4) * DAY_IN_SECONDS ).'T$5'); }" >/dev/null
}
# Titles in list view for a date-range value (as the page reads it from the URL).
titles(){ ev "\$_GET['cec_date_range'] = '$1'; \$_GET['cec_view'] = 'list'; ${2:-} echo do_shortcode( '[cec_events count=\"50\"]' );" | grep -o 'cec-row-title"><a [^>]*>[^<]*' | sed 's/.*>//' | grep '^ZZ Wk' | tr '\n' '|'; }

rm -rf wp-content/plugins/community-events-calendar && cp -r $REPO/community-events-calendar wp-content/plugins/
$W plugin activate community-events-calendar >/dev/null 2>&1
cleanup

# A week starting 10 days from today (a Wednesday-or-whatever: the week
# starts on the date given, not on the First Day of Week setting).
WEEK=$(ev 'echo date( "Y-m-d", current_time( "timestamp" ) + 10 * DAY_IN_SECONDS );')
R="week-$WEEK"
event "ZZ Wk A day before" -1 19:00 -1 22:00
event "ZZ Wk B first day" 0 19:00 0 22:00
event "ZZ Wk C runs into the week" -3 18:00 1 02:00
event "ZZ Wk D no end time" 2 20:00 none ""
event "ZZ Wk E last day late" 6 23:00 7 02:00
event "ZZ Wk F day after" 7 00:00 7 03:00
event "ZZ Wk G ends as week starts" -1 20:00 0 00:00

OUT=$(titles "$R")
ok "week shows only events in its seven days, in order" $([ "$OUT" = "ZZ Wk C runs into the week|ZZ Wk G ends as week starts|ZZ Wk B first day|ZZ Wk D no end time|ZZ Wk E last day late|" ] && echo 1 || echo "$OUT")
ok "event the day before is left out" $(echo "$OUT" | grep -c 'day before' | grep -q '^0$' && echo 1 || echo 0)
ok "event the day after is left out" $(echo "$OUT" | grep -c 'day after' | grep -q '^0$' && echo 1 || echo 0)

PAGE=$(ev "\$_GET['cec_date_range'] = '$R'; echo do_shortcode( '[cec_events]' );")
LABEL=$(ev "echo CEC_Week_Link::label( '$R' );")
ok "filter shows the week as the chosen range" $(echo "$PAGE" | grep -c "<option value=\"$R\" selected=\"selected\">Week of " | grep -q '^1$' && echo 1 || echo 0)
ok "label reads 'Week of <first> – <last>'" $(echo "$LABEL" | grep -cE '^Week of [A-Z][a-z]{2} [0-9]{1,2} – ([A-Z][a-z]{2} )?[0-9]{1,2}$' | grep -q '^1$' && echo 1 || echo "$LABEL")
ok "label for a week inside one month" $([ "$(ev "echo CEC_Week_Link::label( 'week-2027-03-01' );")" = "Week of Mar 1 – 7" ] && echo 1 || echo 0)
ok "label across two months" $([ "$(ev "echo CEC_Week_Link::label( 'week-2026-12-28' );")" = "Week of Dec 28 – Jan 3" ] && echo 1 || echo 0)

# AJAX filter (what the Filter button sends): same set.
AJ=$(ev "\$_POST = array( 'cec_date_range' => '$R', 'view' => 'list' ); echo CEC_Shortcodes::render_events_html( array( 'cec_date_range' => sanitize_key( '$R' ) ), 'list', 50 );" | grep -o 'cec-row-title"><a [^>]*>[^<]*' | sed 's/.*>//' | grep '^ZZ Wk' | tr '\n' '|')
ok "value survives sanitize_key (AJAX filter)" $([ "$(ev "echo sanitize_key( '$R' );")" = "$R" ] && echo 1 || echo 0)
ok "AJAX filter gives the same events" $([ "$AJ" = "$OUT" ] && echo 1 || echo "$AJ")

# Latest First keeps the week's bounds.
DESC=$(titles "$R" "\$_GET['cec_sort'] = 'date_desc';")
ok "Latest First shows the same week, reversed" $([ "$DESC" = "ZZ Wk E last day late|ZZ Wk D no end time|ZZ Wk B first day|ZZ Wk G ends as week starts|ZZ Wk C runs into the week|" ] && echo 1 || echo "$DESC")

# A week that has already ended shows nothing (ended events stay hidden).
PAST=$(ev "\$_GET['cec_date_range'] = 'week-2020-01-06'; echo do_shortcode( '[cec_events]' );")
ok "a past week says no upcoming events" $(echo "$PAST" | grep -c 'No upcoming events' | grep -q '^1$' && echo 1 || echo 0)

# Bad values fall back to All Upcoming.
for bad in week-2026-02-30 week-26-1-1 week-2026-12-28x weekly; do
	B=$(ev "\$_GET['cec_date_range'] = '$bad'; echo do_shortcode( '[cec_events]' );")
	ok "'$bad' falls back to All Upcoming" $(echo "$B" | grep -c '<option value="all_upcoming"  selected' | grep -q '^1$' && echo 1 || echo "$(echo "$B" | grep -o '<option value="all_upcoming"[^>]*>')")
done
ok "a bad value shows events outside the week too" $(titles "week-2026-02-30" | grep -c 'day after' | grep -q '^1$' && echo 1 || echo 0)

# The preset ranges still work as before.
ok "This Week preset unchanged (none of these are this week)" $([ -z "$(titles this_week)" ] && echo 1 || echo 0)
ok "All Upcoming still shows every event" $([ "$(titles all_upcoming | tr '|' '\n' | grep -c .)" = "7" ] && echo 1 || echo 0)

# A real page load with the link, as the QR code opens it.
(php -S 127.0.0.1:8899 -t . >/dev/null 2>&1 &) ; sleep 2
PID=$($W post create --post_type=page --post_status=publish --post_title="ZZ Week List" --post_name=zz-week-list --post_content='[cec_events]' --porcelain 2>/dev/null)
URL="http://localhost:8899/?page_id=$PID&cec_date_range=$R"
HTML=$(curl -s "$URL")
ok "page load by link shows the week" $(echo "$HTML" | grep -c "Week of " | grep -q '^[1-9]' && echo 1 || echo 0)
ok "page load lists the in-week events only" $([ "$(echo "$HTML" | grep -o 'cec-card-title[^>]*>[^<]*<a [^>]*>[^<]*\|cec-card-title"><a [^>]*>[^<]*\|cec-row-title"><a [^>]*>[^<]*' | sed 's/.*>//' | grep -c '^ZZ Wk')" = "5" ] && echo 1 || echo "$(echo "$HTML" | grep -o 'ZZ Wk [A-Z]' | sort -u | tr '\n' ' ')")

pkill -f "php -S 127.0.0.1:8899" 2>/dev/null
cleanup
WARN=$(grep -c "community-events-calendar" wp-content/debug.log 2>/dev/null); WARN=${WARN:-0}
ok "no plugin warnings in debug.log" $([ "$WARN" = "0" ] && echo 1 || echo "$WARN")
echo "RESULT: $PASS passed, $FAIL failed"
