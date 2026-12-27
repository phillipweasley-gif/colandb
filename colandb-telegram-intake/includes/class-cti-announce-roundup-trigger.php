<?php
/**
 * Starts the weekly roundup on time although WP-Cron is off on
 * colandb.com (0.7.0). At the end of any request to the site, a single
 * autoloaded number says when a roundup is next due; once that time has
 * passed, the site calls itself without waiting for the answer
 * (/colandb-intake/v1/roundup, its own key), and that call posts. The
 * site gets visits, Telegram webhook calls and editors' REST calls all
 * day, so a roundup goes out within minutes of its time. WP-Cron stays as
 * the backup.
 */
defined( 'ABSPATH' ) || exit;

final class CTI_Announce_Roundup_Trigger {

	const ROUTE     = '/roundup';
	const TRANSIENT = 'cti_roundup_kicked';

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'shutdown', array( __CLASS__, 'maybe_kick' ) );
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

	/** Derived from the webhook secret, never stored; differs from the other keys. */
	private static function key() {
		return hash_hmac( 'sha256', 'cti-roundup', CTI_Config::webhook_secret() );
	}

	public static function check_key( $request ) {
		$given = (string) $request->get_header( 'X-CTI-Roundup-Key' );
		return strlen( CTI_Config::webhook_secret() ) >= 32 && '' !== $given && hash_equals( self::key(), $given )
			? true
			: new WP_Error( 'cti_forbidden', 'Forbidden.', array( 'status' => 401 ) );
	}

	/** Cheap on every request: one autoloaded option, compared with the time. */
	public static function maybe_kick() {
		if ( wp_installing() || ! apply_filters( 'cti_roundup_on_request', true ) ) {
			return;
		}
		$next = get_option( CTI_Announce_Roundup::NEXT, false );
		if ( false === $next ) {
			$next = CTI_Announce_Roundup::reschedule();
		}
		if ( time() < (int) $next || get_transient( self::TRANSIENT ) ) {
			return;
		}
		if ( ! CTI_Announce_Roundup::due() ) {
			CTI_Announce_Roundup::reschedule();
			return;
		}
		CTI_Config::ensure_webhook_secret();
		set_transient( self::TRANSIENT, 1, 10 * MINUTE_IN_SECONDS );
		wp_remote_post(
			rest_url( CTI_Receiver::NAMESPACE_ . self::ROUTE ),
			array(
				'blocking'  => false,
				'timeout'   => 1,
				'headers'   => array( 'X-CTI-Roundup-Key' => self::key() ),
				'sslverify' => apply_filters( 'https_local_ssl_verify', false ),
			)
		);
	}

	public static function run_now() {
		ignore_user_abort( true );
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 600 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		nocache_headers();
		$posted = CTI_Announce_Roundup::run();
		delete_transient( self::TRANSIENT );
		return rest_ensure_response( array( 'ok' => true, 'posted' => $posted ) );
	}
}
