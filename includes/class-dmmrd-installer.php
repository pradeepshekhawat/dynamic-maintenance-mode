<?php
/**
 * Install and upgrade routines.
 *
 * @package DynamicMaintenanceMode
 */

defined( 'ABSPATH' ) || exit;

/**
 * Creates the table and moves 2.x settings to the 3.x format.
 */
class DMMRD_Installer {

	const VERSION_OPTION = 'dmmrd_db_version';

	/**
	 * Options used by version 2.x.
	 *
	 * @var string[]
	 */
	const LEGACY_OPTIONS = array(
		'dmmrd_enable_mode',
		'dmmrd_mode_scope',
		'dmmrd_custom_page_id',
		'dmmrd_maintenance_type',
		'dmmrd_target_type',
		'dmmrd_url_keyword',
		'dmmrd_start_time',
		'dmmrd_end_time',
		'dmmrd_advanced_mode',
		'dmmrd_custom_message',
		'dmmrd_custom_image',
		'dmmrd_repeat_type',
		'dmmrd_repeat_days',
		'dmmrd_schedule_enable',
		'dmmrd_daily_start',
		'dmmrd_daily_end',
		'dmmrd_repeat_enable',
		'dmmrd_enable_custom_msg',
		'dmmrd_enable_custom_page',
		'dmmrd_custom_display_page',
		'dmmrd_auto_maintenance_on_error',
		'dmmrd_recurring_last_state',
	);

	/**
	 * Activation hook.
	 */
	public static function activate() {
		self::maybe_upgrade();
		DMMRD_Dropins::sync(); // Put back the error-page drop-ins removed on deactivation.
	}

	/**
	 * Run install or upgrade steps once per version.
	 */
	public static function maybe_upgrade() {
		$installed = get_option( self::VERSION_OPTION, '' );
		if ( $installed && version_compare( $installed, DMMRD_VERSION, '>=' ) ) {
			return;
		}

		DMMRD_Subscribers::install();

		if ( false === get_option( DMMRD_Settings::OPTION, false ) ) {
			$legacy = self::legacy_settings();
			DMMRD_Settings::save( DMMRD_Settings::sanitize( $legacy ) );
			if ( $legacy ) {
				self::migrate_legacy_logs();
				foreach ( self::LEGACY_OPTIONS as $option ) {
					delete_option( $option );
				}
				DMMRD_Logger::add( __( 'Settings upgraded from version 2.x', 'dynamic-maintenance-mode' ), 'info' );
			}
		}

		// 3.0.x stored the on-error behaviour as `auto_on_error`; save it under its new key.
		$saved = get_option( DMMRD_Settings::OPTION, array() );
		if ( is_array( $saved ) && array_key_exists( 'auto_on_error', $saved ) ) {
			DMMRD_Settings::save( DMMRD_Settings::upgrade_legacy( $saved ) );
		}

		DMMRD_Access::token();
		update_option( self::VERSION_OPTION, DMMRD_VERSION, true );

		// The page copy in the drop-ins links to this version's stylesheet.
		DMMRD_Dropins::sync();
	}

	/**
	 * Read 2.x options and map them to 3.x settings. Returns an empty array on a fresh install.
	 *
	 * @return array
	 */
	private static function legacy_settings() {
		$found = false;
		foreach ( self::LEGACY_OPTIONS as $option ) {
			if ( false !== get_option( $option, false ) ) {
				$found = true;
				break;
			}
		}
		if ( ! $found ) {
			return array();
		}

		$on = function ( $option, $default = '0' ) {
			return '1' === (string) get_option( $option, $default );
		};

		$settings = array();

		// 2.x let a recurring schedule switch maintenance on even with the master switch off.
		$repeat_type = (string) get_option( 'dmmrd_repeat_type', '' );
		$repeat_on   = $on( 'dmmrd_repeat_enable' ) && '' !== $repeat_type;

		$settings['enabled']  = ( $on( 'dmmrd_enable_mode' ) || $repeat_on ) ? 1 : 0;
		$scope                = (string) get_option( 'dmmrd_mode_scope', 'all' );
		$settings['audience'] = 'loggedout' === $scope ? 'guests' : ( 'loggedin' === $scope ? 'loggedin' : 'all' );

		// In 2.x nobody could bypass maintenance; keep that for "Everyone" so behaviour does not change silently,
		// except administrators, who could always reach wp-admin anyway.
		$settings['bypass_roles'] = array( 'administrator' );

		$target = (string) get_option( 'dmmrd_target_type', 'site' );
		if ( 'page' === $target ) {
			$settings['target']       = 'pages';
			$settings['target_pages'] = array( absint( get_option( 'dmmrd_custom_page_id' ) ) );
		} elseif ( 'url' === $target ) {
			$settings['target']      = 'urls';
			$settings['target_urls'] = (string) get_option( 'dmmrd_url_keyword', '' );
		}

		$display_page = absint( get_option( 'dmmrd_custom_display_page' ) );
		if ( $on( 'dmmrd_enable_custom_page' ) && $display_page ) {
			$settings['content_source'] = 'page';
			$settings['display_page']   = $display_page;
		}

		if ( $on( 'dmmrd_enable_custom_msg' ) ) {
			$settings['message'] = (string) get_option( 'dmmrd_custom_message', '' );
			$settings['image']   = (string) get_option( 'dmmrd_custom_image', '' );
		}

		if ( $repeat_on ) {
			$day_sets = array(
				'daily'   => array( 'sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat' ),
				'weekend' => array( 'sat', 'sun' ),
			);

			$settings['activation']      = 'recurring';
			$settings['recurring_days']  = isset( $day_sets[ $repeat_type ] ) ? $day_sets[ $repeat_type ] : (array) get_option( 'dmmrd_repeat_days', array() );
			$settings['recurring_start'] = (string) get_option( 'dmmrd_daily_start', '' );
			$settings['recurring_end']   = (string) get_option( 'dmmrd_daily_end', '' );
		} elseif ( 'schedule' === get_option( 'dmmrd_maintenance_type' ) ) {
			// 2.x stored these times in India Standard Time regardless of the site timezone.
			$settings['activation']   = 'window';
			$settings['window_start'] = self::convert_from_ist( (string) get_option( 'dmmrd_start_time', '' ) );
			$settings['window_end']   = self::convert_from_ist( (string) get_option( 'dmmrd_end_time', '' ) );
		}

		$settings['log_errors']    = $on( 'dmmrd_advanced_mode', '1' ) ? 1 : 0;
		$settings['error_page'] = $on( 'dmmrd_auto_maintenance_on_error' ) ? 'lock' : 'off';

		return $settings;
	}

	/**
	 * Convert a 2.x date (India Standard Time) to the site timezone.
	 *
	 * @param string $value `Y-m-d\TH:i`.
	 * @return string
	 */
	private static function convert_from_ist( $value ) {
		$date = DateTime::createFromFormat( 'Y-m-d\TH:i', $value, new DateTimeZone( 'Asia/Kolkata' ) );
		if ( ! $date ) {
			return '';
		}
		$date->setTimezone( wp_timezone() );
		return $date->format( 'Y-m-d\TH:i' );
	}

	/**
	 * Convert 2.x log entries and stop autoloading them.
	 */
	private static function migrate_legacy_logs() {
		$old = get_option( DMMRD_Logger::OPTION, array() );
		$new = array();

		foreach ( (array) $old as $entry ) {
			if ( ! is_array( $entry ) || isset( $entry['level'] ) ) {
				continue;
			}
			$message = isset( $entry['message'] ) ? (string) $entry['message'] : '';
			$start   = isset( $entry['start'] ) ? (string) $entry['start'] : 'N/A';
			$end     = isset( $entry['end'] ) ? (string) $entry['end'] : 'N/A';
			if ( 'N/A' !== $start || 'N/A' !== $end ) {
				$message .= ' (' . $start . ' - ' . $end . ')';
			}
			$new[] = array(
				'time'    => isset( $entry['time'] ) ? (string) $entry['time'] : '',
				'level'   => ( false !== stripos( $message, 'error' ) || false !== stripos( $message, 'exception' ) ) ? 'error' : 'info',
				'message' => sanitize_text_field( $message ),
				'user'    => '',
			);
		}

		delete_option( DMMRD_Logger::OPTION );
		DMMRD_Logger::store( array_slice( $new, 0, DMMRD_Logger::MAX ) );
	}
}
