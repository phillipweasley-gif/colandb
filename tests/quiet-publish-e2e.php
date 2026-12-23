<?php
// Run by quiet-publish-e2e.sh through `wp eval-file`. One "<0|1> <label>" line per check.
// Publish quietly: no subscriber email (CEC 1.61.0).
wp_set_current_user( 1 );
$check = function ( $label, $pass ) { echo ( $pass ? 1 : 0 ) . " $label\n"; };
$log   = ABSPATH . 'wp-content/mail.log';
$mails = function () use ( $log ) { return file_exists( $log ) ? substr_count( file_get_contents( $log ), 'New event: QP ' ) : 0; };
global $wpdb;
$wpdb->query( "DELETE FROM {$wpdb->prefix}cec_subscribers WHERE email LIKE 'qp-%'" );
$wpdb->insert( $wpdb->prefix . 'cec_subscribers', array( 'email' => 'qp-fan@example.com', 'target' => 'all', 'confirmed' => 1, 'token' => 'qptok', 'created_at' => current_time( 'mysql' ) ) );
$start = gmdate( 'Y-m-d', strtotime( '+10 days' ) ) . 'T20:00';
$mk = function ( $title, $extra = array() ) use ( $start ) {
	return CEC_Intake_API::create_event( array_merge( array( 'cec_title' => $title, 'cec_start' => $start, 'cec_location_mode' => 'online', 'author_id' => 1 ), $extra ) );
};

$a = $mk( 'QP Normal' );
$m = $mails(); wp_update_post( array( 'ID' => $a, 'post_status' => 'publish' ) );
$check( 'a normal event still emails subscribers', $mails() === $m + 1 );
$check( 'intake shows cec_announce true by default', true === CEC_Intake_API::event_fields( $a )['cec_announce'] );

$b = $mk( 'QP Quiet', array( 'cec_announce' => false ) );
$check( 'intake shows cec_announce false', false === CEC_Intake_API::event_fields( $b )['cec_announce'] );
$m = $mails(); wp_update_post( array( 'ID' => $b, 'post_status' => 'publish' ) );
$check( 'quiet event publishes', 'publish' === get_post_status( $b ) );
$check( 'quiet event sends no email', $mails() === $m );

$c = $mk( 'QP Weekly Quiet', array( 'cec_announce' => false, 'cec_recurrence_rule' => 'weekly', 'cec_recurrence_until' => gmdate( 'Y-m-d', strtotime( '+60 days' ) ) ) );
$m = $mails(); wp_update_post( array( 'ID' => $c, 'post_status' => 'publish' ) );
$kids = get_posts( array( 'post_type' => 'cec_event', 'post_status' => 'any', 'posts_per_page' => -1, 'meta_key' => '_cec_recurrence_parent_id', 'meta_value' => $c, 'fields' => 'ids' ) );
$check( 'quiet series: every date published, no email', $kids && 'publish' === get_post_status( $kids[0] ) && $mails() === $m );

$d = $mk( 'QP Changed Mind', array( 'cec_announce' => false ) );
CEC_Intake_API::update_event( $d, array( 'cec_announce' => true ) );
$m = $mails(); wp_update_post( array( 'ID' => $d, 'post_status' => 'publish' ) );
$check( 'turning it back on sends the email', $mails() === $m + 1 );

// The wp-admin box, ticked and published in the same click (status changes before save_post).
$e = $mk( 'QP Admin Box' );
$_POST = array( 'post_ID' => $e, 'cec_quiet_publish_nonce' => wp_create_nonce( 'cec_quiet_publish' . $e ), 'cec_no_announce' => '1' );
$m = $mails(); wp_update_post( array( 'ID' => $e, 'post_status' => 'publish' ) );
$check( 'admin box ticked on the publishing click: no email', $mails() === $m );
$check( 'admin box saved', '1' === get_post_meta( $e, '_cec_no_announce', true ) );
$f = $mk( 'QP Admin Box Bad Nonce' );
$_POST = array( 'post_ID' => $f, 'cec_quiet_publish_nonce' => 'nope', 'cec_no_announce' => '1' );
$m = $mails(); wp_update_post( array( 'ID' => $f, 'post_status' => 'publish' ) );
$check( 'forged box ignored: email sent', $mails() === $m + 1 && '' === get_post_meta( $f, '_cec_no_announce', true ) );
$_POST = array();
ob_start(); CEC_Quiet_Publish::render_box( get_post( $e ) ); $box = ob_get_clean();
$check( 'box shows ticked', false !== strpos( $box, "checked='checked'" ) && false !== strpos( $box, 'email subscribers when this is published' ) );

foreach ( array( $a, $b, $c, $d, $e, $f ) as $p ) { foreach ( get_posts( array( 'post_type' => 'cec_event', 'post_status' => 'any', 'posts_per_page' => -1, 'meta_key' => '_cec_recurrence_parent_id', 'meta_value' => $p, 'fields' => 'ids' ) ) as $k ) { wp_delete_post( $k, true ); } wp_delete_post( $p, true ); }
$wpdb->query( "DELETE FROM {$wpdb->prefix}cec_subscribers WHERE email LIKE 'qp-%'" );
