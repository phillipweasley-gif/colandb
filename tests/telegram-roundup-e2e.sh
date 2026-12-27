#!/usr/bin/env bash
# The weekly Telegram roundup (colandb-telegram-intake 0.7.0 + Community
# Events Calendar 1.70.0), against the fake Telegram in tests/mock-intake.php:
# settings (day, time, per-feed tick and link, feeds saved before 0.7.0),
# when it is due (the week's time, 12 hours late at most, once a week,
# clock changes), the calendar's list of a week's events, the post itself
# (by day, time, linked title, place, the calendar link; what is left out),
# Telegram failures and retries with the admin email, splitting a busy week,
# the sample button, the admin tab, and the on-time start over real HTTP
# with WP-Cron off.
# Usage: WPTEST=<folder from tests/setup.sh> bash tests/telegram-roundup-e2e.sh
S=${WPTEST:?set WPTEST to the folder created by tests/setup.sh}
REPO=$(cd "$(dirname "$0")/.." && pwd)
cd $S/wordpress
T=$S/roundup; rm -rf $T; mkdir -p $T
export COLANDB_TG_BOT_TOKEN='123456:TESTTOKENaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa'
export COLANDB_TG_WEBHOOK_SECRET='test_secret_0123456789abcdefghijklmnopqrstuv'
export COLANDB_TG_API_BASE='http://127.0.0.1:8898'
export MOCK_DIR=$T
W="php $S/wp-cli.phar --allow-root"
H=http://localhost:8899
PASS=0; FAIL=0
ok() { if [ "$2" = "1" ]; then echo "PASS $1"; PASS=$((PASS+1)); else echo "FAIL $1"; FAIL=$((FAIL+1)); fi; }
ev() { $W eval "$1" 2>&1; }

rm -rf wp-content/plugins/community-events-calendar wp-content/plugins/colandb-telegram-intake
cp -r $REPO/community-events-calendar $REPO/colandb-telegram-intake wp-content/plugins/
$W plugin activate community-events-calendar colandb-telegram-intake >/dev/null 2>&1
mkdir -p wp-content/mu-plugins
cat > wp-content/mu-plugins/cti-roundup-test.php <<'PHP'
<?php
// The test runs things itself, except in the over-HTTP check at the end.
add_filter( 'cti_announce_on_publish', '__return_false' );
// Only web requests start it here (in real life wp-cli runs would too).
add_filter( 'cti_roundup_on_request', function () { return (bool) get_option( 'cti_test_roundup_http' ) && ! ( defined( 'WP_CLI' ) && WP_CLI ); } );
add_filter( 'cti_process_on_arrival', '__return_false' );
add_filter( 'cti_announce_gap', '__return_zero' );
if ( ! defined( 'DISABLE_WP_CRON' ) ) { define( 'DISABLE_WP_CRON', true ); }
PHP
ev 'CTI_Install::maybe_upgrade(); global $wpdb; $wpdb->query("DELETE FROM ".CTI_Install::table("announcements")); $wpdb->query("DELETE FROM ".CTI_Install::table("log")); delete_option(CTI_Announce_Config::OPTION); delete_option("cti_test_roundup_http"); delete_option("cti_roundup_state"); delete_option("cti_roundup_next"); $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \"cti_lock_%\" OR option_name LIKE \"_transient_cti_alert_%\" OR option_name LIKE \"_transient_cti_roundup_%\"");' >/dev/null
for t in $(ev 'echo implode(" ", get_posts(array("post_type"=>"cec_event","post_status"=>"any","numberposts"=>-1,"fields"=>"ids","s"=>"TR ")));'); do ev "wp_delete_post($t,true);" >/dev/null; done

pkill -f "php -S 127.0.0.1:8898" 2>/dev/null; pkill -f "php -S 127.0.0.1:8899" 2>/dev/null; sleep 0.5
(php -S 127.0.0.1:8898 $REPO/tests/mock-intake.php >/dev/null 2>&1 &)
(PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8899 -t . >/dev/null 2>&1 &); sleep 1.5
rm -f wp-content/debug.log

OUT=$(timeout 300 $W eval-file $REPO/tests/telegram-roundup-e2e.php 2>&1)
echo "$OUT" | grep -v '^[01] ' | grep -v '^== ' | head -20
echo "$OUT" | sed -e 's/^1 /PASS /' -e 's/^0 /FAIL /' | grep -e '^PASS' -e '^FAIL' -e '^=='
PASS=$((PASS + $(echo "$OUT" | grep -c '^1 '))); FAIL=$((FAIL + $(echo "$OUT" | grep -c '^0 ')))

echo "== On time by itself (WP-Cron off, real HTTP)"
r=$(curl -s -o /dev/null -w '%{http_code}' -X POST "$H/?rest_route=/colandb-intake/v1/roundup")
ok "the roundup address refuses calls without the key (401)" $([ "$r" = 401 ] && echo 1 || echo 0)
r=$(curl -s -o /dev/null -w '%{http_code}' -X POST -H 'X-CTI-Roundup-Key: wrong' "$H/?rest_route=/colandb-intake/v1/roundup")
ok "and with a wrong key (401)" $([ "$r" = 401 ] && echo 1 || echo 0)
# A new week: forget this week's roundups, so it is due again.
ev 'update_option("cti_test_roundup_http",1); delete_option("cti_roundup_state"); delete_transient(CTI_Announce_Roundup_Trigger::TRANSIENT); CTI_Announce_Roundup::reschedule();' >/dev/null
N0=$(grep -c '^sendMessage' $T/telegram.log)
curl -s -o /dev/null "$H/"
for i in $(seq 1 20); do sleep 1; [ "$(ev 'echo CTI_Announce_Roundup::state()["columbus"]["status"] ?? "";')" = sent ] && break; done
ok "a visit to the site after the time starts it; posted on its own" $([ "$(ev 'echo CTI_Announce_Roundup::state()["columbus"]["status"] ?? "";')" = sent ] && [ $(grep -c '^sendMessage' $T/telegram.log) -gt $N0 ] && grep '^sendMessage' $T/telegram.log | tail -3 | grep -q 'Columbus events this week' && echo 1 || echo 0)
N1=$(grep -c '^sendMessage' $T/telegram.log)
curl -s -o /dev/null "$H/"; sleep 3
ok "later visits don't post it again" $([ $(grep -c '^sendMessage' $T/telegram.log) = $N1 ] && echo 1 || echo 0)

# Tidy up.
for t in $(cat $T/made.txt 2>/dev/null); do ev "foreach (get_posts(array('post_type'=>'cec_event','post_status'=>'any','numberposts'=>-1,'fields'=>'ids','meta_key'=>'_cec_recurrence_parent_id','meta_value'=>$t)) as \$k) wp_delete_post(\$k,true); wp_delete_post($t,true);" >/dev/null; done
ev 'global $wpdb; $wpdb->query("DELETE FROM ".CTI_Install::table("announcements")); delete_option(CTI_Announce_Config::OPTION); delete_option("cti_test_roundup_http"); delete_option("cti_roundup_state"); delete_option("cti_roundup_next");' >/dev/null
rm -f wp-content/mu-plugins/cti-roundup-test.php
pkill -f "php -S 127.0.0.1:8898" 2>/dev/null
if [ -s wp-content/debug.log ] && grep -qi 'cti-announce\|class-cec-public-api' wp-content/debug.log; then grep -i 'cti-announce\|went-live\|public-api' wp-content/debug.log | tail -5; ok "no PHP warnings" 0; else ok "no PHP warnings" 1; fi
echo "RESULT: $PASS passed, $FAIL failed"
[ $FAIL = 0 ]
