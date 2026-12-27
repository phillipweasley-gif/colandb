#!/usr/bin/env bash
# Posting newly published events to Telegram (colandb-telegram-intake 0.5.0 +
# Community Events Calendar 1.68.0), against the fake Telegram in
# tests/mock-intake.php: feeds and their place rules (Columbus only; Ohio
# without Columbus), settings save, queueing on publish only (not pending,
# online, or each date of a series; quiet publishes still posted; the
# per-event "Don't post to Telegram" box and REST field), the wait and one post for
# events published together, escaping, posted only once, checks just before
# posting, failures and retries, the admin email, "Post again", turning a
# feed off, long lists split, the admin tab, and the on-publish call the
# site makes to itself over real HTTP with WP-Cron off.
# Usage: WPTEST=<folder from tests/setup.sh> bash tests/telegram-announce-e2e.sh
S=${WPTEST:?set WPTEST to the folder created by tests/setup.sh}
REPO=$(cd "$(dirname "$0")/.." && pwd)
cd $S/wordpress
T=$S/announce; rm -rf $T; mkdir -p $T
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
cat > wp-content/mu-plugins/cti-announce-test.php <<'PHP'
<?php
// The test runs the queue itself, except in the over-HTTP check at the end.
add_filter( 'cti_announce_on_publish', function () { return (bool) get_option( 'cti_test_announce_http' ); } );
add_filter( 'cti_process_on_arrival', '__return_false' );
add_filter( 'cti_announce_gap', '__return_zero' );
if ( ! defined( 'DISABLE_WP_CRON' ) ) { define( 'DISABLE_WP_CRON', true ); }
PHP
ev 'CTI_Install::maybe_upgrade(); global $wpdb; $wpdb->query("DELETE FROM ".CTI_Install::table("announcements")); $wpdb->query("DELETE FROM ".CTI_Install::table("log")); delete_option(CTI_Announce_Config::OPTION); delete_option("cti_test_announce_http"); $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \"cti_lock_%\" OR option_name LIKE \"_transient_cti_alert_%\" OR option_name LIKE \"_transient_cti_announce_%\"");' >/dev/null
for t in $(ev 'echo implode(" ", get_posts(array("post_type"=>"cec_event","post_status"=>"any","numberposts"=>-1,"fields"=>"ids","s"=>"TA ")));'); do ev "wp_delete_post($t,true);" >/dev/null; done

pkill -f "php -S 127.0.0.1:8898" 2>/dev/null; pkill -f "php -S 127.0.0.1:8899" 2>/dev/null; sleep 0.5
(php -S 127.0.0.1:8898 $REPO/tests/mock-intake.php >/dev/null 2>&1 &)
(PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8899 -t . >/dev/null 2>&1 &); sleep 1.5
rm -f wp-content/debug.log

OUT=$(timeout 300 $W eval-file $REPO/tests/telegram-announce-e2e.php 2>&1)
echo "$OUT" | grep -v '^[01] ' | grep -v '^== ' | head -20
echo "$OUT" | sed -e 's/^1 /PASS /' -e 's/^0 /FAIL /' | grep -e '^PASS' -e '^FAIL' -e '^=='
PASS=$((PASS + $(echo "$OUT" | grep -c '^1 '))); FAIL=$((FAIL + $(echo "$OUT" | grep -c '^0 ')))

echo "== On publish, the site posts by itself (WP-Cron off, real HTTP)"
r=$(curl -s -o /dev/null -w '%{http_code}' -X POST "$H/?rest_route=/colandb-intake/v1/announce")
ok "the announce address refuses calls without the key (401)" $([ "$r" = 401 ] && echo 1 || echo 0)
r=$(curl -s -o /dev/null -w '%{http_code}' -X POST -H 'X-CTI-Announce-Key: wrong' "$H/?rest_route=/colandb-intake/v1/announce")
ok "and with a wrong key (401)" $([ "$r" = 401 ] && echo 1 || echo 0)
ev 'update_option("cti_test_announce_http",1); $a=CTI_Announce_Config::all(); $a["wait"]=3; $a["feeds"][0]["on"]=true; CTI_Announce_Config::save($a); delete_transient(CTI_Announce_Runner::TRANSIENT);' >/dev/null
N0=$(grep -cE '^send(Message|Photo)' $T/telegram.log)
HID=$(ev 'wp_set_current_user(1); $id=CEC_Intake_API::create_event(array("cec_title"=>"TA Live Path Columbus","cec_start"=>gmdate("Y-m-d",strtotime("+12 days"))."T19:00","cec_location_mode"=>"in_person","cec_venue_custom_address"=>"1 High St","cec_venue_custom_city"=>"Columbus","cec_venue_custom_region"=>"Ohio","author_id"=>1)); echo $id;' | tail -1)
# Publish through the REST API, as the weekly event search does.
ev "wp_set_current_user(1); \$r=new WP_REST_Request('POST','/wp/v2/cec_event/$HID'); \$r->set_param('status','publish'); rest_do_request(\$r);" >/dev/null
ok "published over REST: queued for Columbus" $([ "$(ev "echo CTI_Announce_Queue::row('columbus',$HID)['status'];")" = queued ] && echo 1 || echo 0)
for i in $(seq 1 30); do sleep 1; [ "$(ev "echo CTI_Announce_Queue::row('columbus',$HID)['status'];")" = sent ] && break; done
ok "posted on its own a few seconds later (status Posted, one message)" $([ "$(ev "echo CTI_Announce_Queue::row('columbus',$HID)['status'];")" = sent ] && [ $(( $(grep -cE '^send(Message|Photo)' $T/telegram.log) - N0 )) = 1 ] && tail -1 $T/telegram.log | grep -q 'TA Live Path Columbus' && echo 1 || echo 0)

# Tidy up.
for t in $(cat $T/made.txt 2>/dev/null) $HID; do ev "foreach (get_posts(array('post_type'=>'cec_event','post_status'=>'any','numberposts'=>-1,'fields'=>'ids','meta_key'=>'_cec_recurrence_parent_id','meta_value'=>$t)) as \$k) wp_delete_post(\$k,true); wp_delete_post($t,true);" >/dev/null; done
ev 'global $wpdb; $wpdb->query("DELETE FROM ".CTI_Install::table("announcements")); delete_option(CTI_Announce_Config::OPTION); delete_option("cti_test_announce_http");' >/dev/null
rm -f wp-content/mu-plugins/cti-announce-test.php
pkill -f "php -S 127.0.0.1:8898" 2>/dev/null
if [ -s wp-content/debug.log ] && grep -qi 'cti-announce\|class-cec-went-live\|class-cec-public-api' wp-content/debug.log; then grep -i 'cti-announce\|went-live\|public-api' wp-content/debug.log | tail -5; ok "no PHP warnings" 0; else ok "no PHP warnings" 1; fi
echo "RESULT: $PASS passed, $FAIL failed"
[ $FAIL = 0 ]
