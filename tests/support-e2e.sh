#!/usr/bin/env bash
# Mental health support page and the city pages' "Need support?" box
# (Community Events Calendar 1.66.0).
# Usage: WPTEST=<folder from tests/setup.sh> bash tests/support-e2e.sh
#        (Playwright for the browser part, NODE_PATH as in README)
S=${WPTEST:?set WPTEST to the folder created by tests/setup.sh}
REPO=$(cd "$(dirname "$0")/.." && pwd)
cd $S/wordpress
W="php $S/wp-cli.phar --allow-root"
rm -rf wp-content/plugins/community-events-calendar && cp -r $REPO/community-events-calendar wp-content/plugins/
$W plugin activate community-events-calendar >/dev/null 2>&1
rm -f wp-content/debug.log
OUT=$(timeout 300 $W eval-file $REPO/tests/support-e2e.php 2>&1)
echo "$OUT" | grep -v '^MHPAGE' | sed -e 's/^1 /PASS /' -e 's/^0 /FAIL /'
PASS=$(echo "$OUT" | grep -c '^1 '); FAIL=$(echo "$OUT" | grep -c '^0 ')
read PAGE CITY RES OTHER FRONT <<< "$(echo "$OUT" | grep '^MHPAGE' | cut -d' ' -f2-)"
ok(){ if [ "$2" = "1" ]; then echo "PASS $1"; PASS=$((PASS+1)); else echo "FAIL $1"; FAIL=$((FAIL+1)); fi; }

echo "== Over HTTP and in Chromium"
HOME_URL=$($W option get home)
PORT=$(echo "$HOME_URL" | sed -E 's#.*:([0-9]+).*#\1#')
pkill -f "php -S localhost:$PORT" 2>/dev/null; (PHP_CLI_SERVER_WORKERS=4 php -S localhost:$PORT -t . >/dev/null 2>&1 &); sleep 1.5
H=$(curl -s "$HOME_URL/?page_id=$PAGE")
ok "page loads with support.css" $(echo "$H" | grep -q 'assets/css/support.css' && echo 1 || echo 0)
C=$(curl -s "$HOME_URL/?page_id=$CITY")
ok "city page loads with the box and support.css" $(echo "$C" | grep -q 'cec-support-box' && echo "$C" | grep -q 'assets/css/support.css' && echo 1 || echo 0)
one(){ echo "$1" | grep -o 'class="cec-support-box"' | wc -l; }
R=$(curl -s "$HOME_URL/?page_id=$RES"); ok "Resources page: box once, after its content" $([ "$(one "$R")" = 1 ] && echo "$R" | tr -d '\n' | grep -q 'MH resources list.*cec-support-box' && echo 1 || echo 0)
ok "Resources box links to the mental health page" $(echo "$R" | grep -q '/mental-health-support/"' && echo 1 || echo 0)
O=$(curl -s "$HOME_URL/?page_id=$OTHER"); ok "page not on the list: no box" $([ "$(one "$O")" = 0 ] && echo "$O" | grep -q 'MH other page' && echo 1 || echo 0)
F=$(curl -s "$HOME_URL/"); ok "homepage: box once" $([ "$(one "$F")" = 1 ] && echo "$F" | grep -q 'MH home page' && echo 1 || echo 0)
ok "city page: still one box" $([ "$(one "$C")" = 1 ] && echo 1 || echo 0)
ok "mental health page: no box" $([ "$(one "$H")" = 0 ] && echo 1 || echo 0)
$W eval 'update_option("cec_settings", array_merge((array) get_option("cec_settings", array()), array("support_box_pages" => "")));' >/dev/null 2>&1
R2=$(curl -s "$HOME_URL/?page_id=$RES"); ok "setting emptied: Resources has no box" $([ "$(one "$R2")" = 0 ] && echo 1 || echo 0)
$W eval 'update_option("cec_settings", array_merge((array) get_option("cec_settings", array()), array("support_box_pages" => "/resources/")));' >/dev/null 2>&1
B=$(node $REPO/tests/support-e2e.js "$HOME_URL/?page_id=$PAGE" "$HOME_URL/?page_id=$CITY" ${SHOTS:-/tmp/support-shots} 2>&1)
echo "$B"
PASS=$((PASS+$(echo "$B" | grep -c '^PASS '))); FAIL=$((FAIL+$(echo "$B" | grep -c '^FAIL ')))
pkill -f "php -S localhost:$PORT" 2>/dev/null
MH_CLEAN=1 $W eval-file $REPO/tests/support-e2e.php >/dev/null 2>&1
ok "no PHP warnings" $([ ! -s wp-content/debug.log ] && echo 1 || (tail -5 wp-content/debug.log; echo 0))
echo "RESULT: $PASS passed, $FAIL failed"
[ $FAIL = 0 ]
