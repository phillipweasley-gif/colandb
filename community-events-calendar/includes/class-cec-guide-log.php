<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The bar guide's own error log (1.60.0), shown in wp-admin under
 * Events → Bar Guide (CEC_Guide_Admin). Photo copies, refused values and,
 * later, review look-ups write here. Keeps the newest 300 lines.
 */
class CEC_Guide_Log {

	const OPTION = 'cec_guide_log';
	const MAX    = 300;

	public static function add( $level, $place, $message ) {
		$log   = get_option( self::OPTION, array() );
		$log   = is_array( $log ) ? $log : array();
		$log[] = array(
			'time'    => current_time( 'mysql' ),
			'level'   => in_array( $level, array( 'info', 'warning', 'error' ), true ) ? $level : 'info',
			'place'   => (string) $place,
			'message' => (string) $message,
		);
		if ( count( $log ) > self::MAX ) {
			$log = array_slice( $log, -self::MAX );
		}
		update_option( self::OPTION, $log, false );
	}

	/** Newest first. */
	public static function rows() {
		$log = get_option( self::OPTION, array() );
		return is_array( $log ) ? array_reverse( $log ) : array();
	}

	public static function clear() {
		update_option( self::OPTION, array(), false );
	}
}
