<?php
/**
 * Protection against fatal errors.
 *
 * @package DynamicMaintenanceMode
 */

defined( 'ABSPATH' ) || exit;

/**
 * Hooks into WordPress's own fatal error handler (WP_Fatal_Error_Handler).
 *
 * Only real fatal errors are handled. Warnings, notices and deprecation messages are ignored, so a harmless
 * notice can never take the site offline. On a fatal error the plugin can log it, email the owner and show
 * visitors the maintenance page instead of the "critical error" screen, either for that visit only
 * (error_page = page) or for the whole site until an administrator turns it off (error_page = lock).
 */
class DMMRD_Error_Guard {

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_filter( 'wp_php_error_message', array( __CLASS__, 'handle' ), 10, 2 );

		/*
		 * Most theme errors happen after part of the page has already been sent. Once output has gone out,
		 * WordPress cannot show any error page, and visitors are left with half a page. Buffering front-end
		 * output keeps it unsent, so on a fatal error it can be thrown away and replaced by the maintenance
		 * page. Without an error the buffer is sent as normal when the request ends.
		 */
		if ( self::should_buffer() ) {
			ob_start();
		}
	}

	/**
	 * Whether to buffer this request's output.
	 *
	 * @return bool
	 */
	private static function should_buffer() {
		if ( 'off' === DMMRD_Settings::get( 'error_page' ) ) {
			return false;
		}
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return false;
		}
		/**
		 * Filters whether front-end output is buffered so that a fatal error part way through a page can be
		 * replaced by the maintenance page.
		 *
		 * @param bool $buffer Whether to buffer.
		 */
		return (bool) apply_filters( 'dmmrd_buffer_output', true );
	}

	/**
	 * Handle a fatal error.
	 *
	 * @param string $message HTML message WordPress is about to show.
	 * @param array  $error   Error from error_get_last().
	 * @return string
	 */
	public static function handle( $message, $error ) {
		static $handled = false;
		if ( $handled ) {
			return $message;
		}
		$handled = true;

		try {
			$settings    = DMMRD_Settings::all();
			$description = self::describe( (array) $error );
			$mode        = $settings['error_page'];
			$show        = 'off' !== $mode && DMMRD_Frontend::is_frontend_request();
			$lock        = $show && 'lock' === $mode;

			if ( ! empty( $settings['log_errors'] ) ) {
				/* translators: %s: error message, file and line */
				DMMRD_Logger::add( sprintf( __( 'Fatal error: %s', 'dynamic-maintenance-mode' ), $description ), 'error' );
			}

			if ( $lock && ! DMMRD_Status::is_emergency() ) {
				DMMRD_Status::start_emergency( $description );
				// Record the new state directly so the next request does not log and email a second time.
				update_option( DMMRD_Status::STATE_OPTION, 'on', true );
				DMMRD_Logger::add( __( 'Emergency maintenance turned on after a fatal error', 'dynamic-maintenance-mode' ), 'warning' );
				DMMRD_Notifier::fatal_error( $description, 'lock' );
			} elseif ( ! $lock ) {
				DMMRD_Notifier::fatal_error( $description, $show ? 'page' : 'off' );
			}

			// Users who may bypass maintenance still see WordPress's error screen, so they know what to fix.
			if ( $show && ! ( did_action( 'init' ) && DMMRD_Access::can_bypass( $settings ) ) ) {
				// Throw away whatever part of the broken page was already produced.
				while ( ob_get_level() > 0 ) {
					ob_end_clean();
				}
				DMMRD_Frontend::render(
					$settings,
					array(
						'emergency' => true,
						// The error may be gone on the next visit, so ask crawlers to come back soon.
						'retry'     => $lock ? null : 5 * MINUTE_IN_SECONDS,
					)
				);
			}
		} catch ( Throwable $e ) {
			// Never make a fatal error worse; fall back to WordPress's default screen.
			unset( $e );
		}

		return $message;
	}

	/**
	 * Short description: first line of the message, file relative to the WordPress root, and line.
	 *
	 * @param array $error Error from error_get_last().
	 * @return string
	 */
	public static function describe( array $error ) {
		$root = wp_normalize_path( ABSPATH );

		// PHP repeats the absolute path inside "Uncaught" messages; keep server paths out of logs and emails.
		$text = isset( $error['message'] ) ? strtok( (string) $error['message'], "\n" ) : 'Unknown error';
		$text = str_replace( array( $root, ABSPATH, str_replace( '/', '\\', $root ) ), '', $text );
		$text = preg_replace( '/ in \S+:\d+$/', '', $text ); // The location is appended below in a cleaner form.
		if ( strlen( $text ) > 300 ) {
			$text = substr( $text, 0, 300 ) . '...';
		}

		$file = isset( $error['file'] ) ? wp_normalize_path( (string) $error['file'] ) : '';
		if ( 0 === strpos( $file, $root ) ) {
			$file = substr( $file, strlen( $root ) );
		}

		$line = isset( $error['line'] ) ? (int) $error['line'] : 0;

		return sprintf( '%s in %s on line %d', $text, $file, $line );
	}
}
