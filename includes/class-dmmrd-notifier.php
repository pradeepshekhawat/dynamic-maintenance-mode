<?php
/**
 * Email notifications.
 *
 * @package DynamicMaintenanceMode
 */

defined( 'ABSPATH' ) || exit;

/**
 * Emails the site owner when maintenance turns on or off, or a fatal error happens.
 */
class DMMRD_Notifier {

	/**
	 * Notify about an on/off change.
	 *
	 * @param bool   $active  Whether maintenance is now active.
	 * @param string $context Why it changed.
	 */
	public static function state_changed( $active, $context = '' ) {
		$settings = DMMRD_Settings::all();
		if ( empty( $settings['notify_enabled'] ) || empty( $settings['notify_on_change'] ) ) {
			return;
		}

		$subject = $active
			? __( 'Maintenance mode is now ON', 'dynamic-maintenance-mode' )
			: __( 'Maintenance mode is now OFF', 'dynamic-maintenance-mode' );

		$lines = array(
			$active
				? __( 'Visitors now see the maintenance page.', 'dynamic-maintenance-mode' )
				: __( 'Your site is live again.', 'dynamic-maintenance-mode' ),
			'',
			/* translators: %s: site URL */
			sprintf( __( 'Site: %s', 'dynamic-maintenance-mode' ), home_url( '/' ) ),
			/* translators: %s: date and time */
			sprintf( __( 'Time: %s', 'dynamic-maintenance-mode' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ),
		);
		if ( $context ) {
			/* translators: %s: reason, e.g. "by schedule" */
			$lines[] = sprintf( __( 'Reason: %s', 'dynamic-maintenance-mode' ), $context );
		}
		$lines[] = '';
		/* translators: %s: settings page URL */
		$lines[] = sprintf( __( 'Settings: %s', 'dynamic-maintenance-mode' ), admin_url( 'admin.php?page=dmmrd-settings' ) );

		self::send( $settings, $subject, implode( "\n", $lines ) );
	}

	/**
	 * Notify about a fatal error. At most one email per hour.
	 *
	 * @param string      $error  Error description.
	 * @param string|bool $action What visitors were shown: off (WordPress's error screen), page (the maintenance
	 *                            page for that visit) or lock (emergency maintenance turned on). true/false are
	 *                            accepted for lock/off.
	 */
	public static function fatal_error( $error, $action ) {
		if ( is_bool( $action ) ) {
			$action = $action ? 'lock' : 'off';
		}
		$auto_enabled = 'lock' === $action;

		$settings = DMMRD_Settings::all();
		if ( empty( $settings['notify_enabled'] ) || empty( $settings['notify_on_error'] ) ) {
			return;
		}
		if ( get_transient( 'dmmrd_error_mail_sent' ) ) {
			return;
		}
		set_transient( 'dmmrd_error_mail_sent', 1, HOUR_IN_SECONDS );

		$subject = $auto_enabled
			? __( 'Fatal error: emergency maintenance turned on', 'dynamic-maintenance-mode' )
			: __( 'Fatal error on your site', 'dynamic-maintenance-mode' );

		$lines = array(
			__( 'A fatal PHP error happened on your site:', 'dynamic-maintenance-mode' ),
			'',
			$error,
			'',
		);
		if ( $auto_enabled ) {
			$lines[] = __( 'Visitors now see the maintenance page. Fix the error, then turn emergency maintenance off:', 'dynamic-maintenance-mode' );
			$lines[] = admin_url( 'admin.php?page=dmmrd-settings' );
			$lines[] = '';
		} elseif ( 'page' === $action ) {
			$lines[] = __( 'Visitors who hit this error were shown the maintenance page instead of an error screen. The rest of the site stays online.', 'dynamic-maintenance-mode' );
			$lines[] = '';
		}
		$lines[] = __( 'Further errors in the next hour will not be emailed; they are listed in the activity log.', 'dynamic-maintenance-mode' );

		self::send( $settings, $subject, implode( "\n", $lines ) );
	}

	/**
	 * Recipients: the configured addresses, or the site admin email.
	 *
	 * @param array $settings Settings.
	 * @return string[]
	 */
	public static function recipients( array $settings ) {
		$emails = array_filter( array_map( 'trim', explode( ',', (string) $settings['notify_emails'] ) ) );
		return $emails ? $emails : array( get_option( 'admin_email' ) );
	}

	/**
	 * Send an email with the site name in the subject.
	 *
	 * @param array  $settings Settings.
	 * @param string $subject  Subject.
	 * @param string $body     Plain text body.
	 */
	private static function send( array $settings, $subject, $body ) {
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		wp_mail( self::recipients( $settings ), sprintf( '[%s] %s', $site, $subject ), $body );
	}
}
