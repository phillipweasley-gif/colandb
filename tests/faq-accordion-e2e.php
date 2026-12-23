<?php
/**
 * Tap-to-open questions everywhere (Community Events Calendar 1.65.0).
 * Run by tests/faq-accordion-e2e.sh through `wp eval-file`.
 */
$check = function ( $label, $pass ) {
	echo ( $pass ? '1 ' : '0 ' ) . $label . "\n";
};
$rows = function ( $html ) {
	return substr_count( $html, '<details class="cec-faq-item"><summary><h3' );
};

// Clean old runs.
foreach ( get_posts( array( 'post_type' => array( 'cec_event', 'page' ), 'post_status' => 'any', 'posts_per_page' => -1, 's' => 'FA ' ) ) as $p ) {
	wp_delete_post( $p->ID, true );
}
$old = get_term_by( 'name', 'FA Group', 'cec_partner_org' );
if ( $old ) {
	wp_delete_term( $old->term_id, 'cec_partner_org' );
}

echo "== Event text to accordion rows\n";
$faq = "<p>Intro about the weekend.</p>\n<h2>Event details</h2>\n<ul><li><strong>Dates:</strong> July 29</li></ul>\n<h2>Frequently asked questions</h2>\n<p>Lead line before the questions.</p>\n<h3>When is FA Fest 2027?</h3>\n<p>Thursday, July 29 to Sunday, August 1, 2027.</p>\n<h3 id=\"tickets\">How much are FA Fest tickets?</h3>\n<p>Attendee registration is \$259.</p>\n<ul><li>VIP \$1,250</li></ul>\n<h3>What&#8217;s the refund policy?</h3>\n<p>Full refund within <a href=\"https://example.org/terms\">24 hours</a>.</p>\n<h2>Official links</h2>\n<p><a href=\"https://example.org\">Registration</a></p>\n<p><em>COL&amp;B is not the organizer.</em></p>\n";
$out = CEC_Event_Faq::accordion( $faq );
$check( 'three questions become three closed rows', 3 === $rows( $out ) && false === strpos( $out, '<details class="cec-faq-item" open' ) );
$check( 'the section heading and lead line stay above the rows', false !== strpos( $out, "<h2>Frequently asked questions</h2>\n<p>Lead line before the questions.</p>\n<div class=\"cec-faq-list cec-event-faq\">" ) );
$check( 'question text kept, entities too', false !== strpos( $out, '<h3 class="cec-faq-q">What&#8217;s the refund policy?</h3>' ) );
$check( 'a heading id is kept for #links', false !== strpos( $out, '<h3 id="tickets" class="cec-faq-q">How much are FA Fest tickets?</h3>' ) );
$check( 'a multi-part answer stays whole (paragraph and list)', false !== strpos( $out, '<div class="cec-faq-a"><p>Attendee registration is $259.</p>' . "\n" . '<ul><li>VIP $1,250</li></ul></div>' ) );
$check( 'links in answers kept', false !== strpos( $out, '<a href="https://example.org/terms">24 hours</a>.</p></div></details>' ) );
$check( 'sections before and after untouched', 0 === strpos( $out, "<p>Intro about the weekend.</p>\n<h2>Event details</h2>\n<ul>" ) && false !== strpos( $out, "</div>\n<h2>Official links</h2>\n<p><a href=\"https://example.org\">Registration</a></p>" ) );
$words = function ( $h ) {
	return preg_replace( '/\s+/', ' ', trim( wp_strip_all_tags( preg_replace( '/</', ' <', $h ) ) ) );
};
$check( 'no text lost (same words before and after)', $words( $faq ) === $words( $out ) );
$check( 'text without a questions heading unchanged', "<h2>About</h2><h3>Who?</h3><p>Us.</p>" === CEC_Event_Faq::accordion( "<h2>About</h2><h3>Who?</h3><p>Us.</p>" ) );
$check( '"FAQ" and "Common questions" headings count too', 1 === $rows( CEC_Event_Faq::accordion( '<h2>FAQ</h2><h3>Q?</h3><p>A.</p>' ) ) && 1 === $rows( CEC_Event_Faq::accordion( '<h2 class="x"><strong>Common questions</strong></h2><h3>Q?</h3><p>A.</p>' ) ) );
$already = '<h2>FAQ</h2><details><summary>Q?</summary><p>A.</p></details>';
$check( 'a section that already folds is left alone', $already === CEC_Event_Faq::accordion( $already ) );
$check( 'a heading with no answer is not made a row', 1 === $rows( CEC_Event_Faq::accordion( "<h2>FAQ</h2><h3>Real?</h3><p>Yes.</p>\n<h3>Empty</h3>\n" ) ) );
$check( 'last section on the page (no h2 after) works', 2 === $rows( CEC_Event_Faq::accordion( "<h2>Frequently Asked Questions</h2><h3>A?</h3><p>1</p><h3>B?</h3><p>2</p>" ) ) );

$ev = function ( $title, $content ) {
	$id = wp_insert_post( array( 'post_type' => 'cec_event', 'post_status' => 'publish', 'post_title' => $title, 'post_content' => $content ) );
	update_post_meta( $id, 'cec_start', gmdate( 'Y-m-d\T19:00', time() + 20 * DAY_IN_SECONDS ) );
	update_post_meta( $id, 'cec_end', gmdate( 'Y-m-d\T22:00', time() + 20 * DAY_IN_SECONDS ) );
	return $id;
};
$e1 = $ev( 'FA Fest 2027', $faq );
$e2 = $ev( 'FA Plain Night', '<p>Just a night out.</p><h3>Bring</h3><p>Boots.</p>' );
$check( 'saved event text is not changed', $faq === get_post_field( 'post_content', $e1 ) );

echo "== Group pages and the Organizations page\n";
$t = wp_insert_term( 'FA Group', 'cec_partner_org', array( 'description' => 'A leather social club.' ) );
CEC_Orgs::save_profile( $t['term_id'], array( 'kind' => 'organization', 'listed' => '1', 'city' => 'Columbus', 'state' => 'OH' ) );
update_term_meta( $t['term_id'], 'cec_region', 'Columbus, OH' );
CEC_Org_Faq::save_custom( $t['term_id'], array( array( 'q' => 'Is there a dress code?', 'a' => 'Leather encouraged, not required.' ) ) );
wp_set_object_terms( $e1, array( $t['term_id'] ), 'cec_partner_org' );
$term  = get_term( $t['term_id'] );
$items = CEC_Org_Faq::items( $term );
$sec   = CEC_Org_Faq::section_html( $term );
$check( 'group page: every question is a closed row', count( $items ) >= 3 && count( $items ) === $rows( $sec ) && false === strpos( $sec, ' open' ) );
$check( 'group page: heading and answers kept', false !== strpos( $sec, '<h2>Questions about FA Group</h2>' ) && false !== strpos( $sec, 'Leather encouraged, not required.' ) && false !== strpos( $sec, '<h3 class="cec-faq-q">Is there a dress code?</h3>' ) );
$check( 'group page: FAQPage data still matches', count( CEC_Org_Faq::schema( $items )['mainEntity'] ) === $rows( $sec ) );
$sc = do_shortcode( '[cec_orgs_faq]' );
preg_match( '#<script type="application/ld\+json">(.*?)</script>#s', $sc, $m );
$ld = json_decode( $m[1] ?? '', true );
$check( 'Organizations page: every question is a row, FAQPage data matches', $rows( $sc ) >= 3 && is_array( $ld ) && count( $ld['mainEntity'] ) === $rows( $sc ) );
$check( 'accordion styles queued', in_array( 'cec-faq', wp_styles()->queue, true ) );

echo "== Bar guide still shares the look\n";
CEC_Venue_Guide::enqueue();
$check( 'guide.css loads faq.css first', in_array( 'cec-faq', wp_styles()->registered['cec-guide']->deps, true ) );
$check( 'faq.css has the row styles, guide.css no longer does', false !== strpos( file_get_contents( CEC_DIR . 'assets/css/faq.css' ), '.cec-faq-item > summary::after' ) && false === strpos( file_get_contents( CEC_DIR . 'assets/css/guide.css' ), '.cec-faq-item > summary' ) );

$page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'FA Orgs page', 'post_content' => '[cec_orgs_faq]' ) );
$guide = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'FA Guide page', 'post_content' => '[cec_guide_faq]' ) );
echo 'FAIDS ' . $e1 . ' ' . $e2 . ' ' . $t['term_id'] . ' ' . $page . ' ' . $guide . "\n";
