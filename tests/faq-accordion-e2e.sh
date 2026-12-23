#!/usr/bin/env bash
# Tap-to-open questions everywhere (Community Events Calendar 1.65.0): event
# pages' "Frequently asked questions" sections, organization and titleholder
# pages, [cec_orgs_faq], and the shared faq.css the bar guide now loads.
# Usage: WPTEST=<folder from tests/setup.sh> bash tests/faq-accordion-e2e.sh
#        (Playwright for the browser part, NODE_PATH as in README)
S=${WPTEST:?set WPTEST to the folder created by tests/setup.sh}
REPO=$(cd "$(dirname "$0")/.." && pwd)
cd $S/wordpress
W="php $S/wp-cli.phar --allow-root"
rm -rf wp-content/plugins/community-events-calendar && cp -r $REPO/community-events-calendar wp-content/plugins/
$W plugin activate community-events-calendar >/dev/null 2>&1
rm -f wp-content/debug.log
OUT=$(timeout 300 $W eval-file $REPO/tests/faq-accordion-e2e.php 2>&1)
echo "$OUT" | grep -v '^FAIDS' | sed -e 's/^1 /PASS /' -e 's/^0 /FAIL /'
PASS=$(echo "$OUT" | grep -c '^1 '); FAIL=$(echo "$OUT" | grep -c '^0 ')
echo "$OUT" | grep -vE '^[01] |^== |^FAIDS' | head -20
read -r E1 E2 TERM PAGE GUIDE <<<"$(echo "$OUT" | grep '^FAIDS' | cut -d' ' -f2-)"
ok(){ if [ "$2" = "1" ]; then echo "PASS $1"; PASS=$((PASS+1)); else echo "FAIL $1"; FAIL=$((FAIL+1)); fi; }

echo "== Over HTTP"
HOME_URL=$($W option get home)
PORT=$(echo "$HOME_URL" | sed -E 's#.*:([0-9]+).*#\1#')
pkill -f "php -S localhost:$PORT" 2>/dev/null; (PHP_CLI_SERVER_WORKERS=4 php -S localhost:$PORT -t . >/dev/null 2>&1 &); sleep 1.5
EURL=$($W eval "echo get_permalink( $E1 );")
GURL=$($W eval "echo get_term_link( (int) $TERM, 'cec_partner_org' );")
curl -s "$EURL" > /tmp/fa-e1.html
curl -s "$($W eval "echo get_permalink( $E2 );")" > /tmp/fa-e2.html
curl -s "$GURL" > /tmp/fa-g.html
curl -sL "$HOME_URL/?page_id=$PAGE" > /tmp/fa-o.html
curl -sL "$HOME_URL/?page_id=$GUIDE" > /tmp/fa-b.html
ok "event page: 3 question rows, faq.css in the head" $([ "$(grep -o '<details class="cec-faq-item">' /tmp/fa-e1.html | wc -l)" = 3 ] && python3 -c "s=open('/tmp/fa-e1.html').read();print(1 if 'assets/css/faq.css' in s[:s.find('</head>')] else 0)" | grep -q 1 && echo 1 || echo 0)
ok "event page: Official links stays a plain section" $(grep -q '</div>' /tmp/fa-e1.html && python3 -c "
s=open('/tmp/fa-e1.html').read(); i=s.find('<h2>Official links'); print(1 if i>0 and s.rfind('</details>',0,i)>0 and 'cec-faq-item' not in s[i:] else 0)")
ok "event without questions: unchanged, no faq.css" $(! grep -q 'cec-faq-item\|assets/css/faq.css' /tmp/fa-e2.html && grep -q 'Boots.' /tmp/fa-e2.html && echo 1 || echo 0)
ok "REST API still gives the plain text" $(curl -s "$HOME_URL/?rest_route=/wp/v2/cec_event/$E1" | python3 -c "import json,sys;c=json.load(sys.stdin)['content']['rendered'];print(1 if '<h3>When is FA Fest 2027?</h3>' in c and 'cec-faq-item' not in c else 0)" 2>/dev/null || echo 0)
ok "group page: rows and faq.css" $(grep -q '<details class="cec-faq-item"><summary><h3 class="cec-faq-q">Is there a dress code?</h3>' /tmp/fa-g.html && grep -q 'assets/css/faq.css' /tmp/fa-g.html && echo 1 || echo 0)
ok "Organizations page: rows and faq.css" $(grep -q '<details class="cec-faq-item">' /tmp/fa-o.html && grep -q 'assets/css/faq.css' /tmp/fa-o.html && echo 1 || echo 0)
ok "bar guide questions: still rows, guide.css and faq.css both load" $(grep -q '<details class="cec-faq-item"><summary><h3 class="cec-faq-q">' /tmp/fa-b.html && grep -q 'assets/css/faq.css' /tmp/fa-b.html && grep -q 'assets/css/guide.css' /tmp/fa-b.html && echo 1 || echo 0)

echo "== In Chromium"
BOUT=$(node $REPO/tests/faq-accordion-e2e.js "$EURL" "$GURL" "$HOME_URL/?page_id=$PAGE" /tmp/fa-shots 2>&1)
echo "$BOUT"
PASS=$((PASS+$(echo "$BOUT" | grep -c '^PASS'))); FAIL=$((FAIL+$(echo "$BOUT" | grep -c '^FAIL')))
pkill -f "php -S localhost:$PORT" 2>/dev/null

$W eval 'foreach ( get_posts( array( "post_type" => array( "cec_event", "page" ), "post_status" => "any", "posts_per_page" => -1, "s" => "FA " ) ) as $p ) { wp_delete_post( $p->ID, true ); } $t = get_term_by( "name", "FA Group", "cec_partner_org" ); if ( $t ) { wp_delete_term( $t->term_id, "cec_partner_org" ); }' >/dev/null 2>&1
ok "no PHP warnings" $(! grep -v 'Theme without' wp-content/debug.log 2>/dev/null | grep -q . && echo 1 || (grep -v 'Theme without' wp-content/debug.log | tail -5; echo 0))
echo "RESULT: $PASS passed, $FAIL failed"
[ $FAIL = 0 ]
