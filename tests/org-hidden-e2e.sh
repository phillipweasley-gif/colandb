#!/usr/bin/env bash
# Hidden organizations (Community Events Calendar 1.54.0): a hidden
# organization's page and feed are "not found", it is left out of the
# homepage grid, the Submit an Event dropdown, an event page's chips, the
# email-updates choices and "next event" links, wp-admin still shows it,
# unticking Hidden brings it back, and nothing is deleted.
# Creates and deletes its own "ZZ Hid" organizations, event and pages.
# Usage: WPTEST=<folder from tests/setup.sh> bash tests/org-hidden-e2e.sh
S=${WPTEST:?set WPTEST to the folder created by tests/setup.sh}
REPO=$(cd "$(dirname "$0")/.." && pwd)
cd $S/wordpress
W="php $S/wp-cli.phar --allow-root"
H=http://localhost:8899
T=$S/orghid; rm -rf $T; mkdir -p $T
PASS=0; FAIL=0
ok()   { if [ "$2" = "1" ]; then echo "PASS $1"; PASS=$((PASS+1)); else echo "FAIL $1 (got: $2)"; FAIL=$((FAIL+1)); fi; }
ev()   { $W eval "$1" 2>&1; }
get()  { curl -s -L -o $T/$1.html -w '%{http_code}' "${@:3}" "$2"; }
has()  { grep -q -- "$2" $T/$1.html && echo 1 || echo 0; }
hasnt(){ grep -q -- "$2" $T/$1.html && echo 0 || echo 1; }
cleanup(){
	ev 'foreach ( get_posts( array( "post_type" => array( "cec_event", "page" ), "post_status" => "any", "posts_per_page" => -1, "fields" => "ids", "s" => "ZZ Hid" ) ) as $i ) { wp_delete_post( $i, true ); }
	foreach ( array( "zz-hid-secret-org", "zz-hid-open-org" ) as $s ) { $t = get_term_by( "slug", $s, "cec_partner_org" ); if ( $t ) { wp_delete_term( $t->term_id, "cec_partner_org" ); } }' >/dev/null
}

rm -rf wp-content/plugins/community-events-calendar && cp -r $REPO/community-events-calendar wp-content/plugins/
$W plugin activate community-events-calendar >/dev/null 2>&1
$W rewrite structure '/%postname%/' >/dev/null 2>&1; $W rewrite flush >/dev/null 2>&1
cleanup

# Two listed organizations, one event linked to both, pages with the grid and the submit form.
read HID VIS < <(ev '$a = wp_insert_term( "ZZ Hid Secret Org", "cec_partner_org", array( "slug" => "zz-hid-secret-org", "description" => "Secret org profile text." ) ); $b = wp_insert_term( "ZZ Hid Open Org", "cec_partner_org", array( "slug" => "zz-hid-open-org" ) );
foreach ( array( $a["term_id"], $b["term_id"] ) as $i => $id ) { CEC_Orgs::save_profile( $id, array( "kind" => "organization", "listed" => "1", "order" => $i + 1, "highlights" => array( "Peer Education" ), "city" => "Columbus", "state" => "OH", "socials" => array( "telegram" => "https://t.me/zzhid" . $i ) ) ); }
echo $a["term_id"] . " " . $b["term_id"];')
EV=$(ev "\$id = wp_insert_post( array( 'post_type' => 'cec_event', 'post_status' => 'publish', 'post_title' => 'ZZ Hid Shared Event', 'post_content' => 'Shared event.' ) ); update_post_meta( \$id, '_cec_start', wp_date( 'Y-m-d\\T19:00', time() + 5 * DAY_IN_SECONDS ) ); update_post_meta( \$id, '_cec_end', wp_date( 'Y-m-d\\T21:00', time() + 5 * DAY_IN_SECONDS ) ); wp_set_object_terms( \$id, array( $HID, $VIS ), 'cec_partner_org' ); echo \$id;")
GRID=$($W post create --post_type=page --post_status=publish --post_title="ZZ Hid Grid" --post_content='[cec_partner_orgs]' --porcelain 2>/dev/null)
FORM=$($W post create --post_type=page --post_status=publish --post_title="ZZ Hid Form" --post_content='[cec_submit_event]' --porcelain 2>/dev/null)
SUBS=$($W post create --post_type=page --post_status=publish --post_title="ZZ Hid Subscribe" --post_content='[cec_subscribe]' --porcelain 2>/dev/null)
EVURL=$(ev "echo get_permalink( $EV );")

pkill -f "php -S 127.0.0.1:8899" 2>/dev/null; sleep 0.5
(PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8899 -t . >/dev/null 2>&1 &); sleep 1.5

# The Submit an Event form needs an account; logged in as admin, on the public site.
rm -f $T/a.jar; curl -s -c $T/a.jar -b $T/a.jar -o /dev/null "$H/wp-login.php"; curl -s -c $T/a.jar -b $T/a.jar -o /dev/null -d "log=admin&pwd=admin&wp-submit=Log+In&testcookie=1" "$H/wp-login.php"

# --- Before hiding ---
ok "before: the organization's page loads" $([ "$(get org0 "$H/partner/zz-hid-secret-org/")" = "200" ] && [ "$(has org0 'Secret org profile text')" = "1" ] && echo 1 || echo 0)
get grid0 "$H/?page_id=$GRID" >/dev/null
ok "before: homepage grid lists it" $(has grid0 'ZZ Hid Secret Org')
get form0 "$H/?page_id=$FORM" -b $T/a.jar >/dev/null
ok "before: Submit an Event dropdown lists it" $(has form0 'ZZ Hid Secret Org')
get ev0 "$EVURL" >/dev/null
ok "before: the event page shows its chip" $(has ev0 'ZZ Hid Secret Org')

# --- Hide it ---
ev "CEC_Org_Visibility::set_hidden( $HID, true );" >/dev/null
ok "hidden flag saved" $(ev "echo CEC_Org_Visibility::is_hidden( $HID ) ? 1 : 0;")
ok "page answers 404" $([ "$(get org1 "$H/partner/zz-hid-secret-org/")" = "404" ] && echo 1 || echo 0)
ok "404 page has none of its profile" $([ "$(hasnt org1 'Secret org profile text')$(hasnt org1 'ZZ Hid Secret Org')" = "11" ] && echo 1 || echo 0)
ok "its feed answers 404" $([ "$(get feed1 "$H/partner/zz-hid-secret-org/feed/")" = "404" ] && echo 1 || echo 0)
get grid1 "$H/?page_id=$GRID" >/dev/null
ok "homepage grid leaves it out, keeps the other" $([ "$(hasnt grid1 'ZZ Hid Secret Org')$(has grid1 'ZZ Hid Open Org')" = "11" ] && echo 1 || echo 0)
get form1 "$H/?page_id=$FORM" -b $T/a.jar >/dev/null
ok "Submit an Event dropdown leaves it out for a logged-in admin too, keeps the other" $([ "$(hasnt form1 'ZZ Hid Secret Org')$(has form1 'ZZ Hid Open Org')" = "11" ] && echo 1 || echo 0)
get subs1 "$H/?page_id=$SUBS" >/dev/null
ok "email-updates choices leave it out, keep the other" $([ "$(hasnt subs1 'ZZ Hid Secret Org')$(has subs1 'ZZ Hid Open Org')" = "11" ] && echo 1 || echo 0)
get ev1 "$EVURL" >/dev/null
ok "event page drops its chip, keeps the other" $([ "$(hasnt ev1 'ZZ Hid Secret Org')$(has ev1 'ZZ Hid Open Org')" = "11" ] && echo 1 || echo 0)
NEXT=$(curl -s -o /dev/null -w '%{redirect_url}' "$H/wp-admin/admin-post.php?action=cec_next_event&org=zz-hid-secret-org")
ok "next-event link goes to the homepage, not its page" $([ "$NEXT" = "$H/" ] && echo 1 || echo "$NEXT")
curl -s "$H/wp-json/wp/v2/cec_partner_org?per_page=100" -o $T/rest1.html
ok "public REST list leaves it out" $([ "$(hasnt rest1 'zz-hid-secret-org')$(has rest1 'zz-hid-open-org')" = "11" ] && echo 1 || echo 0)
ok "Yoast sitemap exclusion includes it" $(ev "echo in_array( $HID, apply_filters( 'wpseo_exclude_from_sitemap_by_term_ids', array() ), true ) ? 1 : 0;")

# --- Nothing deleted, and wp-admin still shows it ---
ok "term, profile and event link kept" $(ev "\$t = get_term( $HID, 'cec_partner_org' ); echo ( \$t && ! is_wp_error( \$t ) && 'Secret org profile text.' === \$t->description && '1' === get_term_meta( $HID, 'cec_listed', true ) && has_term( $HID, 'cec_partner_org', $EV ) ) ? 1 : 0;")
get adm1 "$H/wp-admin/edit-tags.php?taxonomy=cec_partner_org&post_type=cec_event" -b $T/a.jar >/dev/null
ok "wp-admin list still shows it, with a Hidden column" $([ "$(has adm1 'ZZ Hid Secret Org')$(has adm1 'column-cec_hidden')" = "11" ] && echo 1 || echo 0)
get edit1 "$H/wp-admin/term.php?taxonomy=cec_partner_org&tag_ID=$HID&post_type=cec_event" -b $T/a.jar >/dev/null
ok "edit screen shows Hidden ticked" $(php -r 'echo preg_match("~name=\"cec_org_hidden\" value=\"1\"\s+checked~", file_get_contents($argv[1])) ? 1 : 0;' $T/edit1.html)

# --- Untick Hidden through the edit screen's own save ---
ev "wp_set_current_user( 1 ); \$_POST = array( 'cec_org_hidden_nonce' => wp_create_nonce( 'cec_org_hidden_$HID' ) ); do_action( 'edited_cec_partner_org', $HID, 0 );" >/dev/null
ok "unticking clears Hidden" $(ev "echo CEC_Org_Visibility::is_hidden( $HID ) ? 0 : 1;")
ok "page loads again" $([ "$(get org2 "$H/partner/zz-hid-secret-org/")" = "200" ] && [ "$(has org2 'Secret org profile text')" = "1" ] && echo 1 || echo 0)
get grid2 "$H/?page_id=$GRID" >/dev/null
ok "homepage grid lists it again" $(has grid2 'ZZ Hid Secret Org')
ev "wp_set_current_user( 0 ); \$_POST = array( 'cec_org_hidden_nonce' => 'bad', 'cec_org_hidden' => '1' ); do_action( 'edited_cec_partner_org', $HID, 0 );" >/dev/null
ok "a save without a valid nonce changes nothing" $(ev "echo CEC_Org_Visibility::is_hidden( $HID ) ? 0 : 1;")

pkill -f "php -S 127.0.0.1:8899" 2>/dev/null
cleanup
echo; echo "debug.log (plugin-related):"; grep -i 'cec\|events-calendar' wp-content/debug.log 2>/dev/null | grep -v 'Upgrad\|upgraded' | tail -5
echo "RESULT: $PASS passed, $FAIL failed"
[ $FAIL -eq 0 ]
