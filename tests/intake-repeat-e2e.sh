#!/usr/bin/env bash
# Repeating events through the intake REST routes (CEC 1.58.0):
# cec_recurrence_rule / _until / _ordinals / _weekdays on /cec/v1/intake/events.
# Over real HTTP with an application password; email goes to wp-content/mail.log.
# Usage: WPTEST=<folder from tests/setup.sh> bash tests/intake-repeat-e2e.sh
# Needs jq.
WPT=${WPTEST:?set WPTEST to the folder created by tests/setup.sh}
REPO=$(cd "$(dirname "$0")/.." && pwd)
cd $WPT/wordpress
W="php $WPT/wp-cli.phar --allow-root"
PASS=0; FAIL=0
ok(){ if [ "$2" = "1" ]; then echo "PASS $1"; PASS=$((PASS+1)); else echo "FAIL $1"; FAIL=$((FAIL+1)); fi; }
yes1(){ [ "$1" = "true" ] && echo 1 || echo 0; }
mails(){ if [ -f wp-content/mail.log ]; then grep -c 'New event' wp-content/mail.log; else echo 0; fi; }

rm -rf wp-content/plugins/community-events-calendar && cp -r $REPO/community-events-calendar wp-content/plugins/
$W plugin activate community-events-calendar >/dev/null 2>&1
printf '<?php add_filter( "wp_is_application_passwords_available", "__return_true" );\n' > wp-content/mu-plugins/intake-repeat-test-app-passwords.php
$W user delete rp-admin --yes >/dev/null 2>&1
$W user create rp-admin rp-admin@example.invalid --role=administrator >/dev/null
ADMIN=$(printf 'rp-admin:%s' "$($W user application-password create rp-admin Claude --porcelain)" | base64 -w0)
ORG=$($W term create cec_partner_org "RP Bar" --porcelain 2>/dev/null || $W term list cec_partner_org --name="RP Bar" --field=term_id)
$W eval "global \$wpdb; \$wpdb->query(\"DELETE FROM {\$wpdb->prefix}cec_subscribers WHERE email LIKE 'rp-%'\"); \$wpdb->insert(\$wpdb->prefix.'cec_subscribers',array('email'=>'rp-fan@example.com','target'=>'all','confirmed'=>1,'token'=>'rptoken','created_at'=>current_time('mysql')));" >/dev/null
rm -f wp-content/debug.log

pkill -f "php -S 127.0.0.1:8898" 2>/dev/null; (PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8898 -t . >/dev/null 2>&1 &); sleep 1.5
B='http://127.0.0.1:8898/?rest_route=/cec/v1/intake'
req(){ curl -s -X "$2" "$B$3" -H "Authorization: Basic $1" -H 'Content-Type: application/json' ${4:+--data "$4"}; }
st(){ curl -s -o /dev/null -w '%{http_code}' -X "$2" "$B$3" -H "Authorization: Basic $1" -H 'Content-Type: application/json' ${4:+--data "$4"}; }
meta(){ $W post meta get "$1" "$2" 2>/dev/null; }
kids(){ $W post list --post_type=cec_event --post_status=any --meta_key=_cec_recurrence_parent_id --meta_value="$1" --format=ids; }
kidstatus(){ for k in $(kids $1); do $W post get $k --field=post_status; done | sort -u | tr '\n' ' '; }

echo "== Weekly series"
M0=$(mails)
r=$(req "$ADMIN" POST /events '{"cec_title":"RP Karaoke Wednesday","cec_start":"2031-01-01T22:00","cec_end":"2031-01-02T00:00","cec_location_mode":"in_person","cec_recurrence_rule":"weekly","cec_recurrence_until":"2031-03-31"}')
ID=$(echo "$r" | jq -r '.id')
ok "created pending" $([ "$($W post get $ID --field=post_status)" = pending ] && echo 1 || echo 0)
ok "rule and end date saved" $([ "$(meta $ID _cec_recurrence_rule)" = weekly ] && [ "$(meta $ID _cec_recurrence_until)" = 2031-03-31 ] && echo 1 || echo 0)
N=$(kids $ID | wc -w)
ok "12 more Wednesdays made (Jan 8 to Mar 26), got $N" $([ "$N" = 12 ] && echo 1 || echo 0)
ok "response shows the rule and 12 dates" $(yes1 $(echo "$r" | jq '.cec_recurrence_rule=="weekly" and .cec_recurrence_until=="2031-03-31" and .occurrence_count==12'))
ok "dates are pending too" $([ "$(kidstatus $ID)" = "pending " ] && echo 1 || echo 0)
LAST=$(for k in $(kids $ID); do meta $k _cec_start; done | sort | tail -1)
ok "last date 2031-03-26T22:00, got $LAST" $([ "$LAST" = 2031-03-26T22:00 ] && echo 1 || echo 0)
FIRSTKID=$(for k in $(kids $ID); do echo "$(meta $k _cec_start) $(meta $k _cec_end)"; done | sort | head -1)
ok "end past midnight kept on each date ($FIRSTKID)" $([ "$FIRSTKID" = "2031-01-08T22:00 2031-01-09T00:00" ] && echo 1 || echo 0)
ok "no email while pending" $([ "$(mails)" = "$M0" ] && echo 1 || echo 0)

echo "== Organization set later reaches every date"
curl -s -o /dev/null -X POST "http://127.0.0.1:8898/?rest_route=/wp/v2/cec_event/$ID" -H "Authorization: Basic $ADMIN" -H 'Content-Type: application/json' --data "{\"cec_partner_org\":[$ORG]}"
r=$(req "$ADMIN" POST /events/$ID '{"cec_excerpt":"Every Wednesday."}')
MISSING=0; for k in $(kids $ID); do $W post term list $k cec_partner_org --field=term_id | grep -qx "$ORG" || MISSING=$((MISSING+1)); done
ok "edit without a rule syncs the organization to all 12 dates" $([ "$MISSING" = 0 ] && echo 1 || echo 0)
ok "excerpt synced to the dates" $([ "$($W post get $(kids $ID | awk '{print $1}') --field=post_excerpt)" = "Every Wednesday." ] && echo 1 || echo 0)
ok "still 12 dates after the edit" $([ "$(kids $ID | wc -w)" = 12 ] && echo 1 || echo 0)

echo "== Publishing the series emails once"
curl -s -o /dev/null -X POST "http://127.0.0.1:8898/?rest_route=/wp/v2/cec_event/$ID" -H "Authorization: Basic $ADMIN" -H 'Content-Type: application/json' --data '{"status":"publish"}'
ok "root published" $([ "$($W post get $ID --field=post_status)" = publish ] && echo 1 || echo 0)
ok "every date published with it" $([ "$(kidstatus $ID)" = "publish " ] && echo 1 || echo 0)
ok "exactly one 'New event' email for 13 dates, got $(( $(mails) - M0 ))" $([ "$(( $(mails) - M0 ))" = 1 ] && echo 1 || echo 0)

echo "== Monthly series"
r=$(req "$ADMIN" POST /events '{"cec_title":"RP Third Friday","cec_start":"2031-01-17T21:00","cec_recurrence_rule":"monthly_weekday","cec_recurrence_until":"2031-06-30","cec_recurrence_ordinals":[3],"cec_recurrence_weekdays":[5]}')
MID=$(echo "$r" | jq -r '.id')
D=$(for k in $(kids $MID); do meta $k _cec_start; done | sort | tr '\n' ' ')
ok "3rd Fridays Feb to Jun ($D)" $([ "$D" = "2031-02-21T21:00 2031-03-21T21:00 2031-04-18T21:00 2031-05-16T21:00 2031-06-20T21:00 " ] && echo 1 || echo 0)
ok "response lists ordinals and weekdays" $(yes1 $(echo "$r" | jq '.cec_recurrence_ordinals==[3] and .cec_recurrence_weekdays==[5]'))
r=$(req "$ADMIN" POST /events/$MID '{"cec_recurrence_rule":"none"}')
ok "rule none removes the future dates" $([ "$(kids $MID | wc -w)" = 0 ] && [ "$(echo "$r" | jq -r .cec_recurrence_rule)" = none ] && echo 1 || echo 0)

echo "== Refused"
ok "unknown rule -> 400" $([ "$(st "$ADMIN" POST /events '{"cec_title":"x","cec_start":"2031-01-01T20:00","cec_recurrence_rule":"daily","cec_recurrence_until":"2031-02-01"}')" = 400 ] && echo 1 || echo 0)
ok "rule without until -> 400" $([ "$(st "$ADMIN" POST /events '{"cec_title":"x","cec_start":"2031-01-01T20:00","cec_recurrence_rule":"weekly"}')" = 400 ] && echo 1 || echo 0)
ok "bad until -> 400" $([ "$(st "$ADMIN" POST /events '{"cec_title":"x","cec_start":"2031-01-01T20:00","cec_recurrence_rule":"weekly","cec_recurrence_until":"March"}')" = 400 ] && echo 1 || echo 0)
ok "weekday 7 -> 400" $([ "$(st "$ADMIN" POST /events '{"cec_title":"x","cec_start":"2031-01-01T20:00","cec_recurrence_rule":"monthly_weekday","cec_recurrence_until":"2031-05-01","cec_recurrence_weekdays":[7]}')" = 400 ] && echo 1 || echo 0)
ok "ordinals with weekly -> 400" $([ "$(st "$ADMIN" POST /events '{"cec_title":"x","cec_start":"2031-01-01T20:00","cec_recurrence_rule":"weekly","cec_recurrence_until":"2031-05-01","cec_recurrence_ordinals":[1]}')" = 400 ] && echo 1 || echo 0)
ok "until without a rule -> 400" $([ "$(st "$ADMIN" POST /events '{"cec_title":"x","cec_start":"2031-01-01T20:00","cec_recurrence_until":"2031-05-01"}')" = 400 ] && echo 1 || echo 0)
ok "published series can't be changed through intake" $([ "$(st "$ADMIN" POST /events/$ID '{"cec_recurrence_rule":"none"}')" = 400 ] && [ "$(kids $ID | wc -w)" = 12 ] && echo 1 || echo 0)
r=$(req "$ADMIN" POST /events '{"cec_title":"RP One-off","cec_start":"2031-01-03T20:00"}')
ok "one-off event unchanged: rule none, no dates" $(yes1 $(echo "$r" | jq '.cec_recurrence_rule=="none" and .occurrence_count==0'))
ONE=$(echo "$r" | jq -r .id)
ok "no PHP warnings" $([ ! -s wp-content/debug.log ] && echo 1 || (cat wp-content/debug.log; echo 0))

pkill -f "php -S 127.0.0.1:8898" 2>/dev/null
for p in $ID $MID $ONE; do for k in $(kids $p); do $W post delete $k --force >/dev/null 2>&1; done; $W post delete $p --force >/dev/null 2>&1; done
$W term delete cec_partner_org $ORG >/dev/null 2>&1
$W eval "global \$wpdb; \$wpdb->query(\"DELETE FROM {\$wpdb->prefix}cec_subscribers WHERE email LIKE 'rp-%'\");" >/dev/null
rm -f wp-content/mu-plugins/intake-repeat-test-app-passwords.php
echo "== $PASS passed, $FAIL failed"
[ $FAIL = 0 ]
