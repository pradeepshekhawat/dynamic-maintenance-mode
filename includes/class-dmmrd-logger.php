<?php
/**
 * Activity log.
 *
 * @package DynamicMaintenanceMode
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stores the most recent activity entries in a non-autoloaded option.
 */
class DMMRD_Logger {

	const OPTION = 'dmmrd_logs';
	const MAX    = 100;

	/**
	 * Add a log entry.
	 *
	 * @param string $message Message.
	 * @param string $level   info, success, warning or error.
	 */
	public static function add( $message, $level = 'info' ) {
		$user = '';
		if ( did_action( 'init' ) && function_exists( 'is_user_logged_in' ) && is_user_logged_in() ) {
			$user = wp_get_current_user()->user_login;
		}

		$logs = self::all();
		array_unshift(
			$logs,
			array(
				'time'    => current_time( 'mysql' ),
				'level'   => in_array( $level, array( 'info', 'success', 'warning', 'error' ), true ) ? $level : 'info',
				'message' => sanitize_text_field( (string) $message ),
				'user'    => $user,
			)
		);

		self::store( array_slice( $logs, 0, self::MAX ) );
	}

	/**
	 * All entries, newest first.
	 *
	 * @return array
	 */
	public static function all() {
		$logs = get_option( self::OPTION, array() );
		return is_array( $logs ) ? $logs : array();
	}

	/**
	 * Remove all entries.
	 */
	public static function clear() {
		self::store( array() );
	}

	/**
	 * Write entries without autoloading them on every request.
	 *
	 * @param array $logs Entries.
	 */
	public static function store( array $logs ) {
		if ( false === get_option( self::OPTION, false ) ) {
			add_option( self::OPTION, $logs, '', false );
		} else {
			update_option( self::OPTION, $logs, false );
		}
	}
}
