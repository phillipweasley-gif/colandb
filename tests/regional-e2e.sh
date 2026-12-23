#!/usr/bin/env bash
# Calendar feeds, the bar and venue guide, city pages, and the venue intake
# route (Community Events Calendar 1.59.0).
# Usage: WPTEST=<folder from tests/setup.sh> bash tests/regional-e2e.sh   (needs jq)
S=${WPTEST:?set WPTEST to the folder created by tests/setup.sh}
REPO=$(cd "$(dirname "$0")/.." && pwd)
cd $S/wordpress
W="php $S/wp-cli.phar --allow-root"
rm -rf wp-content/plugins/community-events-calendar && cp -r $REPO/community-events-calendar wp-content/plugins/
$W plugin activate community-events-calendar >/dev/null 2>&1
rm -f wp-content/debug.log
OUT=$(timeout 300 $W eval-file $REPO/tests/regional-e2e.php 2>&1)
echo "$OUT" | sed -e 's/^1 /PASS /' -e 's/^0 /FAIL /'
PASS=$(echo "$OUT" | grep -c '^1 '); FAIL=$(echo "$OUT" | grep -c '^0 ')
echo "$OUT" | grep -vE '^[01] |^== ' | head -20

echo "== Venue intake route"
printf '<?php add_filter( "wp_is_application_passwords_available", "__return_true" );\n' > wp-content/mu-plugins/regional-test-app-passwords.php
$W user delete rg-admin --yes >/dev/null 2>&1; $W user delete rg-sub --yes >/dev/null 2>&1
$W user create rg-admin rg-admin@example.invalid --role=administrator >/dev/null
$W user create rg-sub rg-sub@example.invalid --role=subscriber >/dev/null
ADMIN=$(printf 'rg-admin:%s' "$($W user application-password create rg-admin Claude --porcelain)" | base64 -w0)
SUB=$(printf 'rg-sub:%s' "$($W user application-password create rg-sub Claude --porcelain)" | base64 -w0)
V=$($W term create cec_venue "RG Route Bar" --porcelain)
pkill -f "php -S 127.0.0.1:8899" 2>/dev/null; (PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8899 -t . >/dev/null 2>&1 &); sleep 1.5
B='http://127.0.0.1:8899/?rest_route=/cec/v1/intake'
req(){ curl -s -X "$2" "$B$3" -H "Authorization: Basic $1" -H 'Content-Type: application/json' ${4:+--data "$4"}; }
st(){ curl -s -o /dev/null -w '%{http_code}' -X "$2" "$B$3" -H "Authorization: Basic $1" -H 'Content-Type: application/json' ${4:+--data "$4"}; }
ok(){ if [ "$2" = "1" ]; then echo "PASS $1"; PASS=$((PASS+1)); else echo "FAIL $1"; FAIL=$((FAIL+1)); fi; }
ok "subscriber can't update a venue" $([ "$(st "$SUB" POST /venues/$V '{"city":"X"}')" = 403 ] && echo 1 || echo 0)
r=$(req "$ADMIN" POST /venues/$V '{"address":"271 Maiden Ln","city":"Akron","region":"OH","country":"United States","map_url":"https://maps.google.com/?q=271+Maiden","listed":true,"kind":"bar","summary":"New bar.","facebook":"https://www.facebook.com/rg"}')
ok "admin sets place and guide fields" $([ "$(echo "$r" | jq -r '.city + "|" + .address + "|" + (.listed|tostring) + "|" + .kind + "|" + .links.facebook')" = "Akron|271 Maiden Ln|true|bar|https://www.facebook.com/rg" ] && echo 1 || echo 0)
ok "GET returns the same" $([ "$(req "$ADMIN" GET /venues/$V | jq -r .summary)" = "New bar." ] && echo 1 || echo 0)
ok "only what is sent changes" $([ "$(req "$ADMIN" POST /venues/$V '{"summary":"Changed."}' | jq -r '.city + "|" + .summary')" = "Akron|Changed." ] && echo 1 || echo 0)
ok "bad link -> 400" $([ "$(st "$ADMIN" POST /venues/$V '{"website":"ftp://x"}')" = 400 ] && echo 1 || echo 0)
ok "bad kind -> 400" $([ "$(st "$ADMIN" POST /venues/$V '{"kind":"castle"}')" = 400 ] && echo 1 || echo 0)
ok "missing venue -> 404" $([ "$(st "$ADMIN" GET /venues/999999)" = 404 ] && echo 1 || echo 0)
ok "rename works" $([ "$(req "$ADMIN" POST /venues/$V '{"name":"RG Route Bar Two"}' | jq -r .name)" = "RG Route Bar Two" ] && echo 1 || echo 0)
pkill -f "php -S 127.0.0.1:8899" 2>/dev/null
$W term delete cec_venue $V >/dev/null 2>&1; $W user delete rg-admin --yes >/dev/null 2>&1; $W user delete rg-sub --yes >/dev/null 2>&1
rm -f wp-content/mu-plugins/regional-test-app-passwords.php
ok "no PHP warnings" $([ ! -s wp-content/debug.log ] && echo 1 || (cat wp-content/debug.log | tail -5; echo 0))
echo "RESULT: $PASS passed, $FAIL failed"
[ $FAIL = 0 ]
