#!/usr/bin/env bash
# Phone week view, Week / Month switch, centered arrows and clean shared
# links (Community Events Calendar 1.57.0). Server side: the week a page
# opens on, each event listed once (on its start day, or the week's first
# day if it started earlier), AJAX week navigation, bad and mid-week
# dates, the place filter. In real Chromium (Playwright): phones open on
# Week, the month is one tap away and remembered, desktop is unchanged,
# arrows sit in the middle of their buttons, and utm_/fbclid tags leave
# the address bar while real settings stay.
# Creates and deletes its own "ZZ PW" events and page.
# Usage: WPTEST=<folder from tests/setup.sh> bash tests/phone-week-e2e.sh
S=${WPTEST:?set WPTEST to the folder created by tests/setup.sh}
REPO=$(cd "$(dirname "$0")/.." && pwd)
cd $S/wordpress
W="php $S/wp-cli.phar --allow-root"
H=http://localhost:8899
T=$S/pweek; rm -rf $T; mkdir -p $T
PASS=0; FAIL=0
ok()   { if [ "$2" = "1" ]; then echo "PASS $1"; PASS=$((PASS+1)); else echo "FAIL $1 (got: $2)"; FAIL=$((FAIL+1)); fi; }
ev()   { $W eval "$1" 2>&1; }
cleanup(){ ev 'foreach ( get_posts( array( "post_type" => array( "cec_event", "page" ), "post_status" => "any", "posts_per_page" => -1, "fields" => "ids", "s" => "ZZ PW" ) ) as $i ) { wp_delete_post( $i, true ); } CEC_Locations::flush_all();' >/dev/null; }
# event <title> <start Y-m-dTH:i> <end Y-m-dTH:i> <city>
event(){
	local id; id=$($W post create --post_type=cec_event --post_status=publish --post_title="$1" --porcelain 2>/dev/null)
	ev "update_post_meta($id,'_cec_start','$2'); update_post_meta($id,'_cec_end','$3'); update_post_meta($id,'_cec_location_mode','in_person'); update_post_meta($id,'_cec_venue_custom_address','1 Main St, $4, OH'); update_post_meta($id,'_cec_venue_custom_city','$4'); update_post_meta($id,'_cec_venue_custom_region','Ohio'); update_post_meta($id,'_cec_venue_custom_country','United States'); CEC_Locations::flush_all();" >/dev/null
	echo $id
}

rm -rf wp-content/plugins/community-events-calendar && cp -r $REPO/community-events-calendar wp-content/plugins/
$W plugin activate community-events-calendar >/dev/null 2>&1
cleanup

# Dates around the site's today, by the "First Day of Week" setting.
read TODAY WS LAST PREV NEXT < <(ev '$t = date_i18n("Y-m-d"); $s = CEC_Phone_Week::week_start($t); echo $t, " ", $s, " ", date("Y-m-d", strtotime("$s +6 days")), " ", date("Y-m-d", strtotime("$s -7 days")), " ", date("Y-m-d", strtotime("$s +7 days"));')
D() { date -d "$1" +%Y-%m-%d; }
event "ZZ PW Tonight" "${TODAY}T19:00" "${TODAY}T21:00" Columbus >/dev/null
event "ZZ PW Long Weekend" "$(D "$WS -2 days")T18:00" "$(D "$WS +1 day")T14:00" Columbus >/dev/null
event "ZZ PW Last Day" "${LAST}T20:00" "${LAST}T23:00" Cleveland >/dev/null
event "ZZ PW Next Week" "$(D "$NEXT +1 day")T19:00" "$(D "$NEXT +1 day")T21:00" Columbus >/dev/null
PAGE=$($W post create --post_type=page --post_status=publish --post_title="ZZ PW Calendar" --post_content="[cec_calendar]" --porcelain 2>/dev/null)

ok "week_start of a mid-week day is the week's first day" $(ev "echo CEC_Phone_Week::week_start('$(D "$WS +3 days")') === '$WS' ? 1 : 0;")
ok "week_start follows First Day of Week = Monday" $(ev "\$o = get_option('cec_settings'); \$o['first_weekday'] = 1; update_option('cec_settings', \$o); \$r = CEC_Phone_Week::week_start('2026-12-27'); \$o['first_weekday'] = 0; update_option('cec_settings', \$o); echo '2026-12-21' === \$r ? 1 : 0;")
ok "range label inside one month" $(ev "echo CEC_Phone_Week::range_label('$(date +%Y)-03-01') === 'Mar 1 – 7' ? 1 : 0;")
ok "range label across months" $(ev "echo CEC_Phone_Week::range_label('$(date +%Y)-03-29') === 'Mar 29 – Apr 4' ? 1 : 0;")
ok "range label with years for another year" $(ev "echo CEC_Phone_Week::range_label('2030-12-29') === 'Dec 29, 2030 – Jan 4, 2031' ? 1 : 0;")
ok "clean_date refuses bad dates" $(ev "echo ( '' === CEC_Phone_Week::clean_date('2026-02-30') && '' === CEC_Phone_Week::clean_date('next') && '2026-02-28' === CEC_Phone_Week::clean_date('2026-02-28') ) ? 1 : 0;")

pkill -f "php -S 127.0.0.1:8899" 2>/dev/null; sleep 0.5
(PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8899 -t . >/dev/null 2>&1 &); sleep 1.5
curl -s "$H/?page_id=$PAGE" -o $T/page.html
NONCE=$(grep -o '"nonce":"[a-z0-9]*"' $T/page.html | head -1 | cut -d'"' -f4)
week(){ curl -s "$H/wp-admin/admin-ajax.php" --data-urlencode action=cec_calendar_week --data-urlencode nonce=$NONCE "$@"; }
php -r '$h=file_get_contents($argv[1]); echo substr_count($h,"data-phone-view=\"week\""), " ", substr_count($h,"class=\"cec-cal-viewbtn\""), " ", substr_count($h,"<li class=\"cec-cal-wday"), "\n";' $T/page.html > $T/counts.txt
read PV VB WD < $T/counts.txt
ok "page opens on the phone week view (wrapper says week)" $([ "$PV" = 1 ] && echo 1 || echo $PV)
ok "page has the Week and Month buttons" $([ "$VB" = 2 ] && echo 1 || echo $VB)
ok "page lists the 7 days of this week" $([ "$WD" = 7 ] && echo 1 || echo $WD)
ok "this week's page shows tonight's event" $(grep -c 'ZZ PW Tonight' $T/page.html | grep -q '^[1-9]' && echo 1 || echo 0)
ok "next week's event is not in this week" $(grep -q 'cec-cal-weekview.*' $T/page.html && php -r '$h=file_get_contents($argv[1]); $w=substr($h, strpos($h,"cec-cal-weekview"), strpos($h,"cec-cal-month\"")-strpos($h,"cec-cal-weekview")); echo false===strpos($w,"ZZ PW Next Week") ? 1 : 0;' $T/page.html)
php -r '$h=file_get_contents($argv[1]); $w=substr($h, strpos($h,"cec-cal-weekview"), strpos($h,"cec-cal-month\"")-strpos($h,"cec-cal-weekview")); echo substr_count($w,"ZZ PW Long Weekend"), "\n";' $T/page.html > $T/lw.txt
ok "a weekend that started earlier is listed once, not on every day" $([ "$(cat $T/lw.txt)" = 1 ] && echo 1 || cat $T/lw.txt)
php -r '$h=file_get_contents($argv[1]); preg_match("/data-date=\"".$argv[2]."\".*?<\/li>/s",$h,$m); echo (false!==strpos($m[0],"ZZ PW Long Weekend") && false!==strpos($m[0],"day 3 of 4")) ? 1 : 0;' $T/page.html $WS > $T/first.txt
ok "it sits on the week's first day as 'day 3 of 4'" $(cat $T/first.txt)

week --data-urlencode week=$NEXT > $T/next.json
ok "AJAX next week lists next week's event" $(grep -q 'ZZ PW Next Week' $T/next.json && ! grep -q 'ZZ PW Tonight' $T/next.json && echo 1 || echo 0)
ok "AJAX answers with the week it showed" $(grep -q "\"week\":\"$NEXT\"" $T/next.json && echo 1 || echo 0)
ok "AJAX next week offers 'This week'" $(grep -q 'class=\\"cec-cal-wtoday\\" data-week=\\"'$WS'\\">' $T/next.json && echo 1 || echo 0)
week --data-urlencode week=$(D "$NEXT +3 days") > $T/mid.json
ok "a mid-week date opens its whole week" $(grep -q "\"week\":\"$NEXT\"" $T/mid.json && echo 1 || echo 0)
week --data-urlencode week=2026-13-45 > $T/bad.json
ok "a bad date falls back to this week" $(grep -q "\"week\":\"$WS\"" $T/bad.json && grep -q 'ZZ PW Tonight' $T/bad.json && echo 1 || echo 0)
week --data-urlencode week="$WS" --data-urlencode cec_city=Cleveland > $T/cle.json
ok "the place filter narrows the week (Cleveland only)" $(grep -q 'ZZ PW Last Day' $T/cle.json && ! grep -q 'ZZ PW Tonight' $T/cle.json && echo 1 || echo 0)
week --data-urlencode week=2001-01-07 > $T/prev.json
ok "an empty week says so" $(grep -q 'No events this week' $T/prev.json && echo 1 || echo 0)
ok "a wrong nonce is refused" $(curl -s "$H/wp-admin/admin-ajax.php" -d action=cec_calendar_week -d nonce=bad -d week=$WS | grep -q '^-1$' && echo 1 || echo 0)
ok "clean-url.js loads in the page head" $(php -r '$h=file_get_contents($argv[1]); $p=strpos($h,"clean-url.js"); echo ($p!==false && $p < strpos($h,"</head>")) ? 1 : 0;' $T/page.html)

# --- Real browser ---
NODE_PATH=${NODE_PATH:-/opt/node-tools/node_modules} node $REPO/tests/phone-week-e2e.js "$H/?page_id=$PAGE" "$T" "$WS" "$TODAY" "$NEXT" > $T/browser.txt 2>&1
cat $T/browser.txt
PASS=$((PASS+$(grep -c '^PASS' $T/browser.txt))); FAIL=$((FAIL+$(grep -c '^FAIL' $T/browser.txt)))
grep -q '^PASS\|^FAIL' $T/browser.txt || { echo "FAIL browser run"; FAIL=$((FAIL+1)); }

pkill -f "php -S 127.0.0.1:8899" 2>/dev/null
cleanup
echo; echo "debug.log (plugin-related):"; grep -i 'cec\|events-calendar' wp-content/debug.log 2>/dev/null | grep -v 'Upgrad\|upgraded' | tail -5
echo "RESULT: $PASS passed, $FAIL failed"
[ $FAIL -eq 0 ]
