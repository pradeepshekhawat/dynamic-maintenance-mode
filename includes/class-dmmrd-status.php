<?php
/**
 * Maintenance state and scheduling.
 *
 * @package DynamicMaintenanceMode
 */

defined( 'ABSPATH' ) || exit;

/**
 * Works out whether maintenance is active right now and records on/off transitions.
 *
 * All dates use the site timezone (Settings > General).
 */
class DMMRD_Status {

	const STATE_OPTION     = 'dmmrd_last_state';
	const EMERGENCY_OPTION = 'dmmrd_emergency';

	/**
	 * Current time in the site timezone.
	 *
	 * @return DateTimeImmutable
	 */
	public static function now() {
		return new DateTimeImmutable( 'now', wp_timezone() );
	}

	/**
	 * Emergency maintenance details, or null.
	 *
	 * @return array|null
	 */
	public static function emergency() {
		$emergency = get_option( self::EMERGENCY_OPTION );
		return ( is_array( $emergency ) && ! empty( $emergency['time'] ) ) ? $emergency : null;
	}

	/**
	 * Whether emergency maintenance (turned on after a fatal error) is active.
	 *
	 * @return bool
	 */
	public static function is_emergency() {
		return null !== self::emergency();
	}

	/**
	 * Turn emergency maintenance on.
	 *
	 * @param string $error Error description.
	 */
	public static function start_emergency( $error ) {
		update_option(
			self::EMERGENCY_OPTION,
			array(
				'time'  => time(),
				'error' => (string) $error,
			),
			true
		);
	}

	/**
	 * Turn emergency maintenance off.
	 */
	public static function clear_emergency() {
		delete_option( self::EMERGENCY_OPTION );
	}

	/**
	 * Whether maintenance mode is active right now.
	 *
	 * @param array|null $settings Settings (defaults to saved settings).
	 * @return bool
	 */
	public static function is_active( $settings = null ) {
		if ( self::is_emergency() ) {
			return true;
		}

		$settings = $settings ? $settings : DMMRD_Settings::all();
		if ( empty( $settings['enabled'] ) ) {
			return false;
		}

		return self::schedule_allows( $settings, self::now() );
	}

	/**
	 * Whether the configured schedule covers a moment.
	 *
	 * @param array             $settings Settings.
	 * @param DateTimeImmutable $now      Moment to check.
	 * @return bool
	 */
	public static function schedule_allows( array $settings, DateTimeImmutable $now ) {
		switch ( $settings['activation'] ) {
			case 'window':
				$start = self::parse_datetime( $settings['window_start'] );
				$end   = self::parse_datetime( $settings['window_end'] );
				if ( $start && $now < $start ) {
					return false;
				}
				if ( $end && $now >= $end ) {
					return false;
				}
				return true;

			case 'recurring':
				return null !== self::recurring_window_containing( $settings, $now );

			default:
				return true;
		}
	}

	/**
	 * Parse a `Y-m-d\TH:i` value in the site timezone.
	 *
	 * @param string $value Value from a datetime-local field.
	 * @return DateTimeImmutable|null
	 */
	public static function parse_datetime( $value ) {
		if ( ! $value ) {
			return null;
		}
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', (string) $value, wp_timezone() );
		return $date ? $date : null;
	}

	/**
	 * The recurring window that contains a moment, if any.
	 *
	 * Windows may cross midnight (for example 22:00 to 02:00); such a window belongs to the day it starts on.
	 *
	 * @param array             $settings Settings.
	 * @param DateTimeImmutable $now      Moment.
	 * @return DateTimeImmutable[]|null Start and end.
	 */
	public static function recurring_window_containing( array $settings, DateTimeImmutable $now ) {
		foreach ( array( $now->modify( '-1 day' ), $now ) as $day ) {
			$window = self::recurring_window_for_day( $settings, $day );
			if ( $window && $now >= $window[0] && $now < $window[1] ) {
				return $window;
			}
		}
		return null;
	}

	/**
	 * The recurring window that starts on a given day, if that day is selected.
	 *
	 * @param array             $settings Settings.
	 * @param DateTimeImmutable $day      Any moment on the day.
	 * @return DateTimeImmutable[]|null Start and end.
	 */
	public static function recurring_window_for_day( array $settings, DateTimeImmutable $day ) {
		$days = (array) $settings['recurring_days'];
		if ( ! $days || ! $settings['recurring_start'] || ! $settings['recurring_end'] ) {
			return null;
		}
		if ( ! in_array( strtolower( $day->format( 'D' ) ), $days, true ) ) {
			return null;
		}

		list( $start_h, $start_m ) = array_map( 'intval', explode( ':', $settings['recurring_start'] ) );
		list( $end_h, $end_m )     = array_map( 'intval', explode( ':', $settings['recurring_end'] ) );

		$start = $day->setTime( $start_h, $start_m );
		$end   = $day->setTime( $end_h, $end_m );
		if ( $end <= $start ) {
			$end = $end->modify( '+1 day' );
		}

		return array( $start, $end );
	}

	/**
	 * When the current maintenance period ends, if known.
	 *
	 * @param array|null $settings Settings.
	 * @return DateTimeImmutable|null
	 */
	public static function active_until( $settings = null ) {
		$settings = $settings ? $settings : DMMRD_Settings::all();
		$now      = self::now();

		if ( 'window' === $settings['activation'] ) {
			$end = self::parse_datetime( $settings['window_end'] );
			return ( $end && $end > $now ) ? $end : null;
		}

		if ( 'recurring' === $settings['activation'] ) {
			$window = self::recurring_window_containing( $settings, $now );
			return $window ? $window[1] : null;
		}

		return null;
	}

	/**
	 * When maintenance will next start, for a schedule that is set up but not active yet.
	 *
	 * @param array|null $settings Settings.
	 * @return DateTimeImmutable|null
	 */
	public static function next_start( $settings = null ) {
		$settings = $settings ? $settings : DMMRD_Settings::all();
		$now      = self::now();

		if ( 'window' === $settings['activation'] ) {
			$start = self::parse_datetime( $settings['window_start'] );
			return ( $start && $start > $now ) ? $start : null;
		}

		if ( 'recurring' === $settings['activation'] ) {
			for ( $i = 0; $i <= 7; $i++ ) {
				$window = self::recurring_window_for_day( $settings, $now->modify( '+' . $i . ' day' ) );
				if ( $window && $window[0] > $now ) {
					return $window[0];
				}
			}
		}

		return null;
	}

	/**
	 * The moment the countdown counts down to: the end of the scheduled period, or the manual target.
	 *
	 * @param array $settings Settings.
	 * @return DateTimeImmutable|null
	 */
	public static function countdown_target( array $settings ) {
		$until = self::is_emergency() ? null : self::active_until( $settings );
		if ( $until ) {
			return $until;
		}

		$manual = self::parse_datetime( $settings['countdown_target'] );
		return ( $manual && $manual > self::now() ) ? $manual : null;
	}

	/**
	 * Current state for display: off, scheduled, on or emergency.
	 *
	 * @return string
	 */
	public static function state() {
		if ( self::is_emergency() ) {
			return 'emergency';
		}
		$settings = DMMRD_Settings::all();
		if ( self::is_active( $settings ) ) {
			return 'on';
		}
		return empty( $settings['enabled'] ) ? 'off' : 'scheduled';
	}

	/**
	 * Detect on/off transitions and log, notify and purge caches once per change.
	 *
	 * Runs on every request at `init` (cheap: two autoloaded options) and right after settings change.
	 *
	 * @param string $context Why the state may have changed, for the log.
	 */
	public static function sync( $context = '' ) {
		$active    = self::is_active();
		$new_state = $active ? 'on' : 'off';
		$old_state = get_option( self::STATE_OPTION, '' );

		if ( $old_state === $new_state ) {
			return;
		}

		update_option( self::STATE_OPTION, $new_state, true );

		// First run after install: nothing changed from the visitor's point of view.
		if ( '' === $old_state && ! $active ) {
			return;
		}

		if ( '' === $context ) {
			$activation = DMMRD_Settings::get( 'activation' );
			$context    = ( 'always' !== $activation ) ? __( 'by schedule', 'dynamic-maintenance-mode' ) : '';
		}

		$message = $active
			? __( 'Maintenance mode turned on', 'dynamic-maintenance-mode' )
			: __( 'Maintenance mode turned off', 'dynamic-maintenance-mode' );
		if ( $context ) {
			$message .= ' (' . $context . ')';
		}

		DMMRD_Logger::add( $message, $active ? 'warning' : 'success' );
		DMMRD_Notifier::state_changed( $active, $context );
		self::purge_caches();

		/**
		 * Fires when maintenance mode turns on or off.
		 *
		 * @param bool   $active  Whether maintenance is now active.
		 * @param string $context Why it changed.
		 */
		do_action( 'dmmrd_state_changed', $active, $context );
	}

	/**
	 * Purge common page caches so visitors see the change straight away.
	 */
	public static function purge_caches() {
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache(); // WP Super Cache.
		}
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain(); // WP Rocket.
		}
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all(); // W3 Total Cache.
		}
		if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
			sg_cachepress_purge_cache(); // SiteGround Optimizer.
		}
		if ( has_action( 'litespeed_purge_all' ) ) {
			do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache API hook.
		}

		/**
		 * Fires after built-in cache purging, for other caching layers.
		 */
		do_action( 'dmmrd_purge_caches' );
	}

	/**
	 * Format a date for display in the site's date and time format.
	 *
	 * @param DateTimeImmutable|null $date Date.
	 * @return string
	 */
	public static function format( $date ) {
		if ( ! $date ) {
			return '';
		}
		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $date->getTimestamp() );
	}
}
