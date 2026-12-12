<?php
/**
 * Email signups collected on the maintenance page.
 *
 * @package DynamicMaintenanceMode
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stores signups in a custom table and handles the signup form, export and privacy requests.
 */
class DMMRD_Subscribers {

	const NONCE      = 'dmmrd_subscribe';
	const RATE_LIMIT = 5;

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'wp_ajax_dmmrd_subscribe', array( __CLASS__, 'handle_signup' ) );
		add_action( 'wp_ajax_nopriv_dmmrd_subscribe', array( __CLASS__, 'handle_signup' ) );
		add_action( 'admin_post_dmmrd_subscribe', array( __CLASS__, 'handle_signup' ) );
		add_action( 'admin_post_nopriv_dmmrd_subscribe', array( __CLASS__, 'handle_signup' ) );

		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
		add_action( 'admin_init', array( __CLASS__, 'privacy_policy_content' ) );
	}

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'dmmrd_subscribers';
	}

	/**
	 * Create or update the table.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				email varchar(190) NOT NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY email (email)
			) {$charset};"
		);
	}

	/**
	 * Handle a signup from the maintenance page (AJAX or plain form post).
	 */
	public static function handle_signup() {
		$settings = DMMRD_Settings::all();

		if ( empty( $settings['signup_enabled'] ) ) {
			self::respond( false, __( 'Signups are closed.', 'dynamic-maintenance-mode' ) );
		}

		$nonce = isset( $_POST['dmmrd_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['dmmrd_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE ) ) {
			self::respond( false, __( 'Your session expired. Please reload the page and try again.', 'dynamic-maintenance-mode' ) );
		}

		// Honeypot: real visitors never see this field. Pretend success so bots learn nothing.
		if ( ! empty( $_POST['dmmrd_website'] ) ) {
			self::respond( true, self::success_message( $settings ) );
		}

		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		if ( ! $email || ! is_email( $email ) ) {
			self::respond( false, __( 'Please enter a valid email address.', 'dynamic-maintenance-mode' ) );
		}

		if ( '' !== $settings['signup_consent'] && empty( $_POST['dmmrd_consent'] ) ) {
			self::respond( false, __( 'Please tick the consent box.', 'dynamic-maintenance-mode' ) );
		}

		$rate_key = 'dmmrd_rl_' . md5( DMMRD_Access::client_ip( ! empty( $settings['trust_proxy'] ) ) . wp_salt( 'nonce' ) );
		$attempts = (int) get_transient( $rate_key );
		if ( $attempts >= self::RATE_LIMIT ) {
			self::respond( false, __( 'Too many attempts. Please try again later.', 'dynamic-maintenance-mode' ) );
		}
		set_transient( $rate_key, $attempts + 1, 15 * MINUTE_IN_SECONDS );

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table write; INSERT IGNORE keeps addresses unique.
		$inserted = $wpdb->query(
			$wpdb->prepare(
				'INSERT IGNORE INTO %i (email, created_at) VALUES (%s, %s)',
				self::table(),
				strtolower( $email ),
				current_time( 'mysql', true )
			)
		);

		if ( false === $inserted ) {
			self::respond( false, __( 'Something went wrong. Please try again.', 'dynamic-maintenance-mode' ) );
		}

		if ( $inserted ) {
			/**
			 * Fires after a new email signup is stored.
			 *
			 * @param string $email Email address.
			 */
			do_action( 'dmmrd_subscriber_added', $email );
		}

		self::respond( true, self::success_message( $settings ) );
	}

	/**
	 * Success message.
	 *
	 * @param array $settings Settings.
	 * @return string
	 */
	private static function success_message( array $settings ) {
		return '' !== $settings['signup_success']
			? $settings['signup_success']
			: __( 'Thanks! We will let you know when we are back.', 'dynamic-maintenance-mode' );
	}

	/**
	 * Send the result as JSON (AJAX) or redirect back to the page (no JavaScript).
	 *
	 * @param bool   $ok      Success.
	 * @param string $message Message.
	 */
	private static function respond( $ok, $message ) {
		if ( wp_doing_ajax() ) {
			if ( $ok ) {
				wp_send_json_success( array( 'message' => $message ) );
			}
			wp_send_json_error( array( 'message' => $message ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only used as a redirect target, validated below.
		$back = isset( $_POST['redirect_to'] ) ? esc_url_raw( wp_unslash( $_POST['redirect_to'] ) ) : '';
		$back = wp_validate_redirect( $back, home_url( '/' ) );
		wp_safe_redirect( add_query_arg( 'dmmrd_signup', $ok ? 'ok' : 'error', $back ) );
		exit;
	}

	/**
	 * Number of subscribers.
	 *
	 * @return int
	 */
	public static function count() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table, admin only.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', self::table() ) );
	}

	/**
	 * One page of subscribers, newest first.
	 *
	 * @param int $page     Page number, from 1.
	 * @param int $per_page Rows per page.
	 * @return array
	 */
	public static function get_page( $page = 1, $per_page = 50 ) {
		global $wpdb;
		$offset = max( 0, ( (int) $page - 1 ) * (int) $per_page );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table, admin only.
		return $wpdb->get_results(
			$wpdb->prepare( 'SELECT id, email, created_at FROM %i ORDER BY id DESC LIMIT %d OFFSET %d', self::table(), (int) $per_page, $offset ),
			ARRAY_A
		);
	}

	/**
	 * Delete one subscriber.
	 *
	 * @param int $id Row ID.
	 */
	public static function delete( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		$wpdb->delete( self::table(), array( 'id' => (int) $id ), array( '%d' ) );
	}

	/**
	 * Delete every subscriber.
	 */
	public static function delete_all() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Custom table.
		$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', self::table() ) );
	}

	/**
	 * Stream all subscribers as a CSV download.
	 */
	public static function export_csv() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table, admin only.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT email, created_at FROM %i ORDER BY id ASC', self::table() ), ARRAY_A );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="maintenance-subscribers-' . gmdate( 'Y-m-d' ) . '.csv"' );

		echo self::csv_line( array( 'email', 'subscribed_at_utc' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV, escaped by csv_line().
		foreach ( (array) $rows as $row ) {
			echo self::csv_line( array( $row['email'], $row['created_at'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV, escaped by csv_line().
		}
		exit;
	}

	/**
	 * One CSV line, quoted, with spreadsheet formula injection neutralized.
	 *
	 * @param array $cells Cells.
	 * @return string
	 */
	private static function csv_line( array $cells ) {
		$out = array();
		foreach ( $cells as $cell ) {
			$cell = (string) $cell;
			if ( '' !== $cell && in_array( $cell[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
				$cell = "'" . $cell;
			}
			$out[] = '"' . str_replace( '"', '""', $cell ) . '"';
		}
		return implode( ',', $out ) . "\r\n";
	}

	/**
	 * Register the personal data exporter.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public static function register_exporter( $exporters ) {
		$exporters['dynamic-maintenance-mode'] = array(
			'exporter_friendly_name' => __( 'Maintenance page signups', 'dynamic-maintenance-mode' ),
			'callback'               => array( __CLASS__, 'privacy_export' ),
		);
		return $exporters;
	}

	/**
	 * Register the personal data eraser.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public static function register_eraser( $erasers ) {
		$erasers['dynamic-maintenance-mode'] = array(
			'eraser_friendly_name' => __( 'Maintenance page signups', 'dynamic-maintenance-mode' ),
			'callback'             => array( __CLASS__, 'privacy_erase' ),
		);
		return $erasers;
	}

	/**
	 * Find a signup by email.
	 *
	 * @param string $email Email.
	 * @return array|null
	 */
	private static function find( $email ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		return $wpdb->get_row( $wpdb->prepare( 'SELECT id, email, created_at FROM %i WHERE email = %s', self::table(), strtolower( $email ) ), ARRAY_A );
	}

	/**
	 * Personal data export callback.
	 *
	 * @param string $email Email.
	 * @return array
	 */
	public static function privacy_export( $email ) {
		$row  = self::find( $email );
		$data = array();
		if ( $row ) {
			$data[] = array(
				'group_id'    => 'dmmrd-subscribers',
				'group_label' => __( 'Maintenance page signups', 'dynamic-maintenance-mode' ),
				'item_id'     => 'dmmrd-subscriber-' . $row['id'],
				'data'        => array(
					array(
						'name'  => __( 'Email', 'dynamic-maintenance-mode' ),
						'value' => $row['email'],
					),
					array(
						'name'  => __( 'Signed up (UTC)', 'dynamic-maintenance-mode' ),
						'value' => $row['created_at'],
					),
				),
			);
		}
		return array(
			'data' => $data,
			'done' => true,
		);
	}

	/**
	 * Personal data eraser callback.
	 *
	 * @param string $email Email.
	 * @return array
	 */
	public static function privacy_erase( $email ) {
		$row = self::find( $email );
		if ( $row ) {
			self::delete( $row['id'] );
		}
		return array(
			'items_removed'  => (bool) $row,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/**
	 * Suggested privacy policy text.
	 */
	public static function privacy_policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content(
			__( 'Dynamic Maintenance Mode', 'dynamic-maintenance-mode' ),
			wp_kses_post(
				'<p>' . __( 'If you sign up on our maintenance page to be told when the site is back, we store your email address and the time you signed up. We use it only to contact you about the site reopening, and you can ask us to export or erase it at any time.', 'dynamic-maintenance-mode' ) . '</p>'
			)
		);
	}
}
