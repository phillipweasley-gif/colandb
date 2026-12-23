#!/usr/bin/env bash
# Bar guide search and answer-engine data (Community Events Calendar 1.63.0):
# ItemList / LocalBusiness JSON-LD, [cec_guide_faq] with FAQPage data, and
# listed venues' pages (title, description, header, JSON-LD).
# Usage: WPTEST=<folder from tests/setup.sh> bash tests/guide-seo-e2e.sh
S=${WPTEST:?set WPTEST to the folder created by tests/setup.sh}
REPO=$(cd "$(dirname "$0")/.." && pwd)
cd $S/wordpress
W="php $S/wp-cli.phar --allow-root"
rm -rf wp-content/plugins/community-events-calendar && cp -r $REPO/community-events-calendar wp-content/plugins/
$W plugin activate community-events-calendar >/dev/null 2>&1
rm -f wp-content/debug.log
OUT=$(timeout 300 $W eval-file $REPO/tests/guide-seo-e2e.php 2>&1)
echo "$OUT" | grep -v '^GSIDS' | sed -e 's/^1 /PASS /' -e 's/^0 /FAIL /'
PASS=$(echo "$OUT" | grep -c '^1 '); FAIL=$(echo "$OUT" | grep -c '^0 ')
echo "$OUT" | grep -vE '^[01] |^== |^GSIDS' | head -20
read -r A H <<<"$(echo "$OUT" | grep '^GSIDS' | cut -d' ' -f2-)"
ok(){ if [ "$2" = "1" ]; then echo "PASS $1"; PASS=$((PASS+1)); else echo "FAIL $1"; FAIL=$((FAIL+1)); fi; }

echo "== Venue pages over HTTP"
pkill -f "php -S 127.0.0.1:8899" 2>/dev/null; (php -S 127.0.0.1:8899 -t . >/dev/null 2>&1 &); sleep 1.5
curl -sL "http://127.0.0.1:8899/?cec_venue=gs-saloon" -o /tmp/gs-v.html
curl -sL "http://127.0.0.1:8899/?cec_venue=gs-unlisted" -o /tmp/gs-u.html
ok "title tag" $(grep -q '<title>GS Saloon – LGBTQ+ bar in Columbus, OH: events &#038; nights' /tmp/gs-v.html && echo 1 || echo 0)
ok "meta description" $(grep -q '<meta name="description" content="Leather night Thursdays. 10 High St, Columbus, OH. Next: GS Bear Night' /tmp/gs-v.html && echo 1 || echo 0)
ok "LocalBusiness JSON-LD in the head" $(python3 -c "
import re,json,sys
s=open('/tmp/gs-v.html').read(); head=s[:s.find('</head>')]
d=[json.loads(x) for x in re.findall(r'<script type=\"application/ld\+json\">(.*?)</script>',head,re.S)]
print(1 if any(x.get('@type')=='BarOrPub' and x.get('name')=='GS Saloon' and x.get('event') for x in d) else 0)")
ok "guide header shown, guide CSS in the head" $(grep -q 'class="cec-venue-head"' /tmp/gs-v.html && python3 -c "s=open('/tmp/gs-v.html').read();print(1 if 'guide.css' in s[:s.find('</head>')] else 0)" | grep -q 1 && echo 1 || echo 0)
ok "unlisted venue page unchanged (no header, no data, no new title)" $(! grep -q 'cec-venue-head\|BarOrPub\|events &#038; nights' /tmp/gs-u.html && grep -q 'GS Unlisted' /tmp/gs-u.html && echo 1 || echo 0)
pkill -f "php -S 127.0.0.1:8899" 2>/dev/null

$W eval 'foreach ( get_posts( array( "post_type" => "cec_event", "post_status" => "any", "posts_per_page" => -1, "s" => "GS " ) ) as $p ) { wp_delete_post( $p->ID, true ); } foreach ( get_terms( array( "taxonomy" => "cec_venue", "hide_empty" => false, "search" => "GS " ) ) as $t ) { wp_delete_term( $t->term_id, "cec_venue" ); }' >/dev/null 2>&1
# The test site's block theme has no header.php, which WordPress notes on any term page; that isn't ours.
ok "no PHP warnings" $(! grep -v 'Theme without' wp-content/debug.log 2>/dev/null | grep -q . && echo 1 || (grep -v 'Theme without' wp-content/debug.log | tail -5; echo 0))
echo "RESULT: $PASS passed, $FAIL failed"
[ $FAIL = 0 ]
