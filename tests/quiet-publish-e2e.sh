#!/usr/bin/env bash
# Publish quietly: an event marked "don't email subscribers" goes live with no
# "New event" email (Community Events Calendar 1.61.0).
# Usage: WPTEST=<folder from tests/setup.sh> bash tests/quiet-publish-e2e.sh
S=${WPTEST:?set WPTEST to the folder created by tests/setup.sh}
REPO=$(cd "$(dirname "$0")/.." && pwd)
cd $S/wordpress
W="php $S/wp-cli.phar --allow-root"
rm -rf wp-content/plugins/community-events-calendar && cp -r $REPO/community-events-calendar wp-content/plugins/
$W plugin activate community-events-calendar >/dev/null 2>&1
rm -f wp-content/debug.log
OUT=$(timeout 300 $W eval-file $REPO/tests/quiet-publish-e2e.php 2>&1)
echo "$OUT" | sed -e 's/^1 /PASS /' -e 's/^0 /FAIL /'
PASS=$(echo "$OUT" | grep -c '^1 '); FAIL=$(echo "$OUT" | grep -c '^0 ')
if [ -s wp-content/debug.log ]; then tail -5 wp-content/debug.log; echo "FAIL PHP warnings"; FAIL=$((FAIL+1)); else echo "PASS no PHP warnings"; PASS=$((PASS+1)); fi
echo "RESULT: $PASS passed, $FAIL failed"
[ $FAIL = 0 ]
