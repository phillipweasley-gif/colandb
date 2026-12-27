<?php
/**
 * Runs the Telegram posting soon after events are published (0.5.0),
 * without waiting for WP-Cron, which is off on colandb.com. Same approach
 * as processing posts on arrival (0.3.2): the site calls itself without
 * waiting for the answer, and that call waits out the batching wait, then
 * posts. Only one waits at a time; WP-Cron stays as the backup.
 */
defined( 'ABSPATH' ) || exit;

final class CTI_Announce_Runner {

	const ROUTE     = '/announce';
	const TRANSIENT = 'cti_announce_waiting';

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes() {
		register_rest_route(
			CTI_Receiver::NAMESPACE_,
			self::ROUTE,
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'run_now' ),
				'permission_callback' => array( __CLASS__, 'check_key' ),
			)
		);
	}

	/** Derived from the webhook secret, never stored; different from /run's key. */
	private static function key() {
		return hash_hmac( 'sha256', 'cti-announce', CTI_Config::webhook_secret() );
	}

	public static function check_key( $request ) {
		$given = (string) $request->get_header( 'X-CTI-Announce-Key' );
		return strlen( CTI_Config::webhook_secret() ) >= 32 && '' !== $given && hash_equals( self::key(), $given )
			? true
			: new WP_Error( 'cti_forbidden', 'Forbidden.', array( 'status' => 401 ) );
	}

	public static function kick() {
		if ( ! apply_filters( 'cti_announce_on_publish', true ) || get_transient( self::TRANSIENT ) ) {
			return;
		}
		CTI_Config::ensure_webhook_secret();
		set_transient( self::TRANSIENT, 1, 20 * MINUTE_IN_SECONDS );
		wp_remote_post(
			rest_url( CTI_Receiver::NAMESPACE_ . self::ROUTE ),
			array(
				'blocking'  => false,
				'timeout'   => 1,
				'headers'   => array( 'X-CTI-Announce-Key' => self::key() ),
				'sslverify' => apply_filters( 'https_local_ssl_verify', false ),
			)
		);
	}

	public static function run_now() {
		ignore_user_abort( true );
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 1200 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		nocache_headers();
		$posted = 0;
		$until  = time() + CTI_Announce_Sender::MAX_HOLD + 60;
		while ( time() < $until ) {
			$due = CTI_Announce_Sender::next_due_in();
			if ( $due < 0 || $due > 600 ) {
				break; // Nothing waiting, or only a later retry (WP-Cron or the next publish picks it up).
			}
			if ( $due > 0 ) {
				sleep( min( $due + 1, 120 ) );
				continue;
			}
			$posted += CTI_Announce_Sender::run();
			if ( 0 === CTI_Announce_Sender::next_due_in() ) {
				break; // Locked by another run, or failing now: don't spin.
			}
		}
		delete_transient( self::TRANSIENT );
		return rest_ensure_response( array( 'ok' => true, 'posted' => $posted ) );
	}
}
