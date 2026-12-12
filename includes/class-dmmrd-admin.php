<?php
/**
 * Settings screen and admin actions.
 *
 * @package DynamicMaintenanceMode
 */

defined( 'ABSPATH' ) || exit;

/**
 * The Maintenance Mode admin page.
 */
class DMMRD_Admin {

	const SLUG  = 'dmmrd-settings';
	const NONCE = 'dmmrd_save_settings';

	/**
	 * Settings of the form being rendered, used to decide which dependent rows start hidden.
	 *
	 * @var array
	 */
	private static $form_settings = array();

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'emergency_notice' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( DMMRD_FILE ), array( __CLASS__, 'action_links' ) );

		$actions = array(
			'dmmrd_save_settings'       => 'handle_save',
			'dmmrd_preview'             => 'handle_preview',
			'dmmrd_clear_logs'          => 'handle_clear_logs',
			'dmmrd_export_settings'     => 'handle_export',
			'dmmrd_import_settings'     => 'handle_import',
			'dmmrd_reset_settings'      => 'handle_reset',
			'dmmrd_regenerate_token'    => 'handle_regenerate_token',
			'dmmrd_export_subscribers'  => 'handle_export_subscribers',
			'dmmrd_delete_subscriber'   => 'handle_delete_subscriber',
			'dmmrd_delete_subscribers'  => 'handle_delete_subscribers',
		);
		foreach ( $actions as $action => $method ) {
			add_action( 'admin_post_' . $action, array( __CLASS__, $method ) );
		}
	}

	/**
	 * Tabs of the settings page.
	 *
	 * @return array
	 */
	public static function tabs() {
		return array(
			'general'     => __( 'General', 'dynamic-maintenance-mode' ),
			'schedule'    => __( 'Schedule', 'dynamic-maintenance-mode' ),
			'access'      => __( 'Access', 'dynamic-maintenance-mode' ),
			'design'      => __( 'Design', 'dynamic-maintenance-mode' ),
			'engagement'  => __( 'Signup & Social', 'dynamic-maintenance-mode' ),
			'seo'         => __( 'SEO', 'dynamic-maintenance-mode' ),
			'alerts'      => __( 'Alerts & Errors', 'dynamic-maintenance-mode' ),
			'subscribers' => __( 'Subscribers', 'dynamic-maintenance-mode' ),
			'logs'        => __( 'Activity Log', 'dynamic-maintenance-mode' ),
			'tools'       => __( 'Tools', 'dynamic-maintenance-mode' ),
		);
	}

	/**
	 * Add the menu page.
	 */
	public static function menu() {
		add_menu_page(
			__( 'Maintenance Mode', 'dynamic-maintenance-mode' ),
			__( 'Maintenance Mode', 'dynamic-maintenance-mode' ),
			'manage_options',
			self::SLUG,
			array( __CLASS__, 'render_page' ),
			'dashicons-hammer',
			90
		);
	}

	/**
	 * Settings link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'dynamic-maintenance-mode' ) . '</a>' );
		return $links;
	}

	/**
	 * Settings page URL.
	 *
	 * @param string $tab  Tab.
	 * @param array  $args Extra query args.
	 * @return string
	 */
	public static function url( $tab = '', array $args = array() ) {
		$query = array( 'page' => self::SLUG );
		if ( $tab ) {
			$query['tab'] = $tab;
		}
		return add_query_arg( array_merge( $query, $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Current tab.
	 *
	 * @return string
	 */
	private static function current_tab() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Navigation only.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general';
		return isset( self::tabs()[ $tab ] ) ? $tab : 'general';
	}

	/**
	 * Load scripts and styles on the settings page.
	 *
	 * @param string $hook Screen hook.
	 */
	public static function assets( $hook ) {
		if ( 'toplevel_page_' . self::SLUG !== $hook ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_style( 'dmmrd-admin', DMMRD_URL . 'assets/css/admin.css', array(), DMMRD_VERSION );
		wp_enqueue_script( 'dmmrd-admin', DMMRD_URL . 'assets/js/admin.js', array( 'jquery', 'wp-color-picker' ), DMMRD_VERSION, true );
		wp_localize_script(
			'dmmrd-admin',
			'dmmrdAdmin',
			array(
				'i18n' => array(
					'selectImage' => __( 'Select image', 'dynamic-maintenance-mode' ),
					'useImage'    => __( 'Use this image', 'dynamic-maintenance-mode' ),
					'copied'      => __( 'Copied!', 'dynamic-maintenance-mode' ),
					'unsaved'     => __( 'Unsaved changes', 'dynamic-maintenance-mode' ),
				),
			)
		);
	}

	/**
	 * Stop unless the user may manage the plugin and the nonce is valid.
	 *
	 * @param string $nonce_action Nonce action.
	 */
	private static function guard( $nonce_action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'dynamic-maintenance-mode' ), 403 );
		}
		check_admin_referer( $nonce_action );
	}

	/**
	 * Redirect back to the settings page with a notice code.
	 *
	 * @param string $tab    Tab.
	 * @param string $notice Notice code.
	 */
	private static function back( $tab, $notice ) {
		wp_safe_redirect( self::url( $tab, array( 'dmmrd_notice' => $notice ) ) );
		exit;
	}

	/**
	 * Name of the current user, for log entries.
	 *
	 * @return string
	 */
	private static function user_name() {
		return wp_get_current_user()->display_name;
	}

	/**
	 * Settings submitted from a tab form, sanitized, not saved.
	 *
	 * @return array
	 */
	private static function submitted_settings() {
		// Nonce checked by guard() in the calling handler.
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$tab   = isset( $_POST['dmmrd_tab'] ) ? sanitize_key( wp_unslash( $_POST['dmmrd_tab'] ) ) : '';
		$input = isset( $_POST['dmmrd'] ) && is_array( $_POST['dmmrd'] ) ? wp_unslash( $_POST['dmmrd'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Every value is sanitized by DMMRD_Settings::sanitize().
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$fields = DMMRD_Settings::fields();
		$valid  = array_unique( wp_list_pluck( $fields, 'tab' ) );
		if ( ! in_array( $tab, $valid, true ) ) {
			wp_die( esc_html__( 'Unknown settings section.', 'dynamic-maintenance-mode' ), 400 );
		}

		return array( $tab, DMMRD_Settings::sanitize( $input, $tab ) );
	}

	/**
	 * Save one tab of settings.
	 */
	public static function handle_save() {
		self::guard( self::NONCE );
		list( $tab, $settings ) = self::submitted_settings();

		DMMRD_Settings::save( $settings );
		/* translators: %s: user display name */
		DMMRD_Status::sync( sprintf( __( 'settings saved by %s', 'dynamic-maintenance-mode' ), self::user_name() ) );

		self::back( $tab, 'saved' );
	}

	/**
	 * Preview unsaved settings in a new tab.
	 */
	public static function handle_preview() {
		self::guard( self::NONCE );
		list( $tab, $settings ) = self::submitted_settings();
		DMMRD_Frontend::render(
			$settings,
			array(
				'preview'   => true,
				'emergency' => 'alerts' === $tab, // The Alerts & Errors tab previews the error page.
			)
		);
	}

	/**
	 * Clear the activity log.
	 */
	public static function handle_clear_logs() {
		self::guard( 'dmmrd_clear_logs' );
		DMMRD_Logger::clear();
		self::back( 'logs', 'logs_cleared' );
	}

	/**
	 * Download settings as JSON.
	 */
	public static function handle_export() {
		self::guard( 'dmmrd_export_settings' );

		$data = array(
			'plugin'   => 'dynamic-maintenance-mode',
			'version'  => DMMRD_VERSION,
			'exported' => gmdate( 'c' ),
			'site'     => home_url( '/' ),
			'settings' => DMMRD_Settings::export(),
		);

		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="maintenance-mode-settings-' . gmdate( 'Y-m-d' ) . '.json"' );
		echo wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		exit;
	}

	/**
	 * Import settings from an uploaded JSON file.
	 */
	public static function handle_import() {
		self::guard( 'dmmrd_import_settings' );

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing -- Nonce checked by guard(); file upload array, only tmp_name, error and size are read and checked below.
		$file = isset( $_FILES['dmmrd_import'] ) && is_array( $_FILES['dmmrd_import'] ) ? $_FILES['dmmrd_import'] : null;

		if ( ! $file || UPLOAD_ERR_OK !== (int) $file['error'] || ! is_uploaded_file( $file['tmp_name'] ) ) {
			self::back( 'tools', 'import_missing' );
		}
		if ( (int) $file['size'] > 512 * KB_IN_BYTES ) {
			self::back( 'tools', 'import_invalid' );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local uploaded temp file.
		$json = (string) file_get_contents( $file['tmp_name'] );
		// Editors such as Notepad may add a UTF-8 byte order mark, which json_decode() rejects.
		if ( 0 === strpos( $json, "\xEF\xBB\xBF" ) ) {
			$json = substr( $json, 3 );
		}
		$data = json_decode( $json, true );

		if ( ! is_array( $data ) || ( $data['plugin'] ?? '' ) !== 'dynamic-maintenance-mode' || ! isset( $data['settings'] ) || ! is_array( $data['settings'] ) ) {
			self::back( 'tools', 'import_invalid' );
		}

		DMMRD_Settings::save( DMMRD_Settings::sanitize( $data['settings'] ) );
		/* translators: %s: user display name */
		DMMRD_Logger::add( sprintf( __( 'Settings imported by %s', 'dynamic-maintenance-mode' ), self::user_name() ), 'info' );
		/* translators: %s: user display name */
		DMMRD_Status::sync( sprintf( __( 'settings imported by %s', 'dynamic-maintenance-mode' ), self::user_name() ) );

		self::back( 'tools', 'imported' );
	}

	/**
	 * Reset all settings to defaults.
	 */
	public static function handle_reset() {
		self::guard( 'dmmrd_reset_settings' );
		DMMRD_Settings::save( DMMRD_Settings::defaults() );
		/* translators: %s: user display name */
		DMMRD_Logger::add( sprintf( __( 'Settings reset to defaults by %s', 'dynamic-maintenance-mode' ), self::user_name() ), 'warning' );
		/* translators: %s: user display name */
		DMMRD_Status::sync( sprintf( __( 'settings reset by %s', 'dynamic-maintenance-mode' ), self::user_name() ) );
		self::back( 'tools', 'reset' );
	}

	/**
	 * Create a new preview link, invalidating the old one.
	 */
	public static function handle_regenerate_token() {
		self::guard( 'dmmrd_regenerate_token' );
		DMMRD_Access::regenerate_token();
		/* translators: %s: user display name */
		DMMRD_Logger::add( sprintf( __( 'Preview link regenerated by %s', 'dynamic-maintenance-mode' ), self::user_name() ), 'info' );
		self::back( 'access', 'token' );
	}

	/**
	 * Download subscribers as CSV.
	 */
	public static function handle_export_subscribers() {
		self::guard( 'dmmrd_export_subscribers' );
		DMMRD_Subscribers::export_csv();
	}

	/**
	 * Delete one subscriber.
	 */
	public static function handle_delete_subscriber() {
		self::guard( 'dmmrd_delete_subscriber' );
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce checked by guard().
		if ( $id ) {
			DMMRD_Subscribers::delete( $id );
		}
		self::back( 'subscribers', 'subscriber_deleted' );
	}

	/**
	 * Delete all subscribers.
	 */
	public static function handle_delete_subscribers() {
		self::guard( 'dmmrd_delete_subscribers' );
		DMMRD_Subscribers::delete_all();
		/* translators: %s: user display name */
		DMMRD_Logger::add( sprintf( __( 'All subscribers deleted by %s', 'dynamic-maintenance-mode' ), self::user_name() ), 'warning' );
		self::back( 'subscribers', 'subscribers_deleted' );
	}

	/**
	 * Warn on every admin screen while emergency maintenance is on.
	 */
	public static function emergency_notice() {
		$emergency = DMMRD_Status::emergency();
		if ( ! $emergency || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="notice notice-error">
			<p>
				<strong><?php esc_html_e( 'Emergency maintenance is on.', 'dynamic-maintenance-mode' ); ?></strong>
				<?php
				printf(
					/* translators: %s: date and time */
					esc_html__( 'A fatal error on %s switched the site to maintenance mode. Visitors see the maintenance page until you turn it off.', 'dynamic-maintenance-mode' ),
					esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $emergency['time'] ) )
				);
				?>
			</p>
			<p><code><?php echo esc_html( $emergency['error'] ); ?></code></p>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( DMMRD_Admin_Bar::toggle_url( 'off' ) ); ?>"><?php esc_html_e( 'I fixed it, turn emergency maintenance off', 'dynamic-maintenance-mode' ); ?></a>
				<a class="button" href="<?php echo esc_url( add_query_arg( 'dmmrd_show', '1', home_url( '/' ) ) ); ?>" target="_blank"><?php esc_html_e( 'View maintenance page', 'dynamic-maintenance-mode' ); ?></a>
			</p>
		</div>
		<?php
	}

	/* ---------------------------------------------------------------------
	 * Page rendering
	 * ------------------------------------------------------------------ */

	/**
	 * Render the settings page.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$tab   = self::current_tab();
		$icons = array(
			'general'     => 'dashicons-admin-generic',
			'schedule'    => 'dashicons-calendar-alt',
			'access'      => 'dashicons-lock',
			'design'      => 'dashicons-art',
			'engagement'  => 'dashicons-email-alt',
			'seo'         => 'dashicons-search',
			'alerts'      => 'dashicons-bell',
			'subscribers' => 'dashicons-groups',
			'logs'        => 'dashicons-list-view',
			'tools'       => 'dashicons-admin-tools',
		);
		?>
		<div class="dmmrd-admin">
			<div class="dmmrd-header">
				<div class="dmmrd-header-bar">
					<div class="dmmrd-brand">
						<span class="dmmrd-brand-icon" aria-hidden="true"><span class="dashicons dashicons-hammer"></span></span>
						<h1><?php esc_html_e( 'Maintenance Mode', 'dynamic-maintenance-mode' ); ?></h1>
						<span class="dmmrd-version"><?php echo esc_html( 'v' . DMMRD_VERSION ); ?></span>
					</div>
					<div class="dmmrd-header-actions">
						<a class="button" href="<?php echo esc_url( add_query_arg( 'dmmrd_show', '1', home_url( '/' ) ) ); ?>" target="_blank">
							<span class="dashicons dashicons-external" aria-hidden="true"></span>
							<?php esc_html_e( 'View maintenance page', 'dynamic-maintenance-mode' ); ?>
						</a>
					</div>
				</div>
				<nav class="dmmrd-nav" aria-label="<?php esc_attr_e( 'Settings sections', 'dynamic-maintenance-mode' ); ?>">
					<?php foreach ( self::tabs() as $key => $label ) : ?>
						<a href="<?php echo esc_url( self::url( $key ) ); ?>" class="dmmrd-nav-item<?php echo $key === $tab ? ' is-active' : ''; ?>"<?php echo $key === $tab ? ' aria-current="page"' : ''; ?>>
							<span class="dashicons <?php echo esc_attr( $icons[ $key ] ); ?>" aria-hidden="true"></span>
							<?php echo esc_html( $label ); ?>
						</a>
					<?php endforeach; ?>
				</nav>
			</div>

			<div class="wrap dmmrd-body">
				<?php // WordPress moves admin notices to just after this element. ?>
				<hr class="wp-header-end">

				<?php self::render_notice(); ?>
				<?php self::render_status_card(); ?>

				<?php
				switch ( $tab ) {
					case 'subscribers':
						echo '<section class="dmmrd-card dmmrd-card-table">';
						self::render_subscribers();
						echo '</section>';
						break;
					case 'logs':
						echo '<section class="dmmrd-card dmmrd-card-table">';
						self::render_logs();
						echo '</section>';
						break;
					case 'tools':
						self::render_tools();
						break;
					default:
						self::render_settings_form( $tab );
				}
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * Notice after an action.
	 */
	private static function render_notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$code     = isset( $_GET['dmmrd_notice'] ) ? sanitize_key( wp_unslash( $_GET['dmmrd_notice'] ) ) : '';
		$messages = array(
			'saved'               => array( 'success', __( 'Settings saved.', 'dynamic-maintenance-mode' ) ),
			'logs_cleared'        => array( 'success', __( 'Activity log cleared.', 'dynamic-maintenance-mode' ) ),
			'imported'            => array( 'success', __( 'Settings imported.', 'dynamic-maintenance-mode' ) ),
			'import_missing'      => array( 'error', __( 'Please choose a settings file to import.', 'dynamic-maintenance-mode' ) ),
			'import_invalid'      => array( 'error', __( 'That file is not a valid Dynamic Maintenance Mode settings export.', 'dynamic-maintenance-mode' ) ),
			'reset'               => array( 'success', __( 'Settings reset to defaults.', 'dynamic-maintenance-mode' ) ),
			'token'               => array( 'success', __( 'New preview link created. The old link no longer works.', 'dynamic-maintenance-mode' ) ),
			'subscriber_deleted'  => array( 'success', __( 'Subscriber deleted.', 'dynamic-maintenance-mode' ) ),
			'subscribers_deleted' => array( 'success', __( 'All subscribers deleted.', 'dynamic-maintenance-mode' ) ),
		);
		if ( ! isset( $messages[ $code ] ) ) {
			return;
		}
		printf(
			'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $messages[ $code ][0] ),
			esc_html( $messages[ $code ][1] )
		);
	}

	/**
	 * Current state, with quick actions.
	 */
	private static function render_status_card() {
		$settings = DMMRD_Settings::all();
		$state    = DMMRD_Status::state();

		$titles = array(
			'on'        => __( 'Your site is in maintenance mode', 'dynamic-maintenance-mode' ),
			'scheduled' => __( 'Maintenance is scheduled', 'dynamic-maintenance-mode' ),
			'off'       => __( 'Your site is live', 'dynamic-maintenance-mode' ),
			'emergency' => __( 'Emergency maintenance is on', 'dynamic-maintenance-mode' ),
		);
		$badges = array(
			'on'        => __( 'On', 'dynamic-maintenance-mode' ),
			'scheduled' => __( 'Scheduled', 'dynamic-maintenance-mode' ),
			'off'       => __( 'Off', 'dynamic-maintenance-mode' ),
			'emergency' => __( 'Emergency', 'dynamic-maintenance-mode' ),
		);
		$icons  = array(
			'on'        => 'dashicons-hammer',
			'scheduled' => 'dashicons-clock',
			'off'       => 'dashicons-yes-alt',
			'emergency' => 'dashicons-warning',
		);

		$detail = '';
		if ( 'on' === $state ) {
			$until  = DMMRD_Status::active_until( $settings );
			$detail = $until
				/* translators: %s: date and time */
				? sprintf( __( 'Visitors see the maintenance page until %s.', 'dynamic-maintenance-mode' ), DMMRD_Status::format( $until ) )
				: __( 'Visitors see the maintenance page until you turn it off.', 'dynamic-maintenance-mode' );
		} elseif ( 'scheduled' === $state ) {
			$next   = DMMRD_Status::next_start( $settings );
			$detail = $next
				/* translators: %s: date and time */
				? sprintf( __( 'Next maintenance period starts %s.', 'dynamic-maintenance-mode' ), DMMRD_Status::format( $next ) )
				: __( 'The schedule has no upcoming maintenance period. Check the Schedule tab.', 'dynamic-maintenance-mode' );
		} elseif ( 'emergency' === $state ) {
			$detail = __( 'Turned on automatically after a fatal error.', 'dynamic-maintenance-mode' );
		} else {
			$detail = __( 'Everyone sees your site as normal.', 'dynamic-maintenance-mode' );
		}
		?>
		<section class="dmmrd-status dmmrd-status-<?php echo esc_attr( $state ); ?>" aria-label="<?php esc_attr_e( 'Current status', 'dynamic-maintenance-mode' ); ?>">
			<span class="dmmrd-status-icon" aria-hidden="true"><span class="dashicons <?php echo esc_attr( $icons[ $state ] ); ?>"></span></span>
			<div class="dmmrd-status-text">
				<div class="dmmrd-status-title">
					<strong><?php echo esc_html( $titles[ $state ] ); ?></strong>
					<span class="dmmrd-pill dmmrd-pill-<?php echo esc_attr( $state ); ?>"><?php echo esc_html( $badges[ $state ] ); ?></span>
				</div>
				<span class="dmmrd-status-detail"><?php echo esc_html( $detail ); ?></span>
			</div>
			<div class="dmmrd-status-actions">
				<?php if ( 'off' === $state || 'scheduled' === $state ) : ?>
					<a class="button button-primary" href="<?php echo esc_url( DMMRD_Admin_Bar::toggle_url( 'on' ) ); ?>"><?php esc_html_e( 'Turn on now', 'dynamic-maintenance-mode' ); ?></a>
				<?php endif; ?>
				<?php if ( 'emergency' === $state ) : ?>
					<a class="button button-primary" href="<?php echo esc_url( DMMRD_Admin_Bar::toggle_url( 'off' ) ); ?>"><?php esc_html_e( 'Turn off emergency maintenance', 'dynamic-maintenance-mode' ); ?></a>
				<?php elseif ( 'off' !== $state ) : ?>
					<a class="button" href="<?php echo esc_url( DMMRD_Admin_Bar::toggle_url( 'off' ) ); ?>"><?php esc_html_e( 'Turn off', 'dynamic-maintenance-mode' ); ?></a>
				<?php endif; ?>
			</div>
		</section>
		<?php
	}

	/**
	 * A settings form for one tab.
	 *
	 * @param string $tab Tab.
	 */
	private static function render_settings_form( $tab ) {
		$settings            = DMMRD_Settings::all();
		self::$form_settings = $settings;
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="dmmrd-form">
			<input type="hidden" name="action" value="dmmrd_save_settings">
			<input type="hidden" name="dmmrd_tab" value="<?php echo esc_attr( $tab ); ?>">
			<?php wp_nonce_field( self::NONCE ); ?>

			<?php
			$method = 'tab_' . $tab;
			self::$method( $settings );
			?>

			<div class="dmmrd-savebar">
				<span class="dmmrd-dirty" role="status" aria-live="polite"></span>
				<?php if ( in_array( $tab, array( 'general', 'design', 'engagement', 'seo', 'alerts' ), true ) ) : ?>
					<button type="button" class="button dmmrd-preview-btn">
						<span class="dashicons dashicons-visibility" aria-hidden="true"></span>
						<?php echo esc_html( 'alerts' === $tab ? __( 'Preview error page', 'dynamic-maintenance-mode' ) : __( 'Preview changes', 'dynamic-maintenance-mode' ) ); ?>
					</button>
				<?php endif; ?>
				<?php submit_button( __( 'Save Changes', 'dynamic-maintenance-mode' ), 'primary', 'submit', false ); ?>
			</div>
		</form>
		<?php
	}

	/* ---------------------------------------------------------------------
	 * Field helpers
	 * ------------------------------------------------------------------ */

	/**
	 * Field name attribute.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	private static function name( $key ) {
		return 'dmmrd[' . $key . ']';
	}

	/**
	 * Start a table row. $show is "key=value|value;key2=value" for rows that depend on other fields.
	 *
	 * @param string $label Label.
	 * @param string $for   ID of the field the label is for ('' for groups).
	 * @param string $show  Visibility rule.
	 */
	private static function row_start( $label, $for = '', $show = '' ) {
		$attrs = '';
		if ( $show ) {
			$attrs .= ' data-dmmrd-show="' . esc_attr( $show ) . '"';
			// Hide it in the HTML already, so it does not flash before the script runs.
			if ( ! self::rule_matches( $show ) ) {
				$attrs .= ' style="display: none;"';
			}
		}
		echo '<tr' . $attrs . '><th scope="row">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Attributes escaped above.
		if ( $for ) {
			echo '<label for="' . esc_attr( $for ) . '">' . esc_html( $label ) . '</label>';
		} else {
			echo esc_html( $label );
		}
		echo '</th><td>';
	}

	/**
	 * Whether a visibility rule ("key=value|value;key2=value") holds for the saved settings.
	 * Mirrors the check in admin.js, which takes over once the user changes a field.
	 *
	 * @param string $rule Rule.
	 * @return bool
	 */
	private static function rule_matches( $rule ) {
		foreach ( explode( ';', $rule ) as $condition ) {
			$parts = explode( '=', $condition, 2 );
			if ( 2 !== count( $parts ) || ! array_key_exists( $parts[0], self::$form_settings ) ) {
				continue;
			}
			// On/off settings are stored as 0 or 1, so they compare as "0" or "1" like the form fields.
			$value = self::$form_settings[ $parts[0] ];
			if ( ! is_scalar( $value ) || ! in_array( (string) $value, explode( '|', $parts[1] ), true ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * End a table row with an optional description.
	 *
	 * @param string $description Description.
	 */
	private static function row_end( $description = '' ) {
		if ( $description ) {
			$allowed = array(
				'code'   => array(),
				'strong' => array(),
				'br'     => array(),
				'span'   => array( 'class' => array() ),
				'a'      => array( 'href' => array() ),
			);
			echo '<p class="description">' . wp_kses( $description, $allowed ) . '</p>';
		}
		echo '</td></tr>';
	}

	/**
	 * Section heading and table start.
	 *
	 * @param string $title       Title.
	 * @param string $description Description.
	 */
	private static function section( $title, $description = '' ) {
		echo '<section class="dmmrd-card"><div class="dmmrd-card-header"><h2>' . esc_html( $title ) . '</h2>';
		if ( $description ) {
			echo '<p>' . esc_html( $description ) . '</p>';
		}
		echo '</div><table class="form-table dmmrd-fields" role="presentation">';
	}

	/**
	 * Close a section card.
	 */
	private static function section_end() {
		echo '</table></section>';
	}

	/**
	 * On/off switch. A real checkbox underneath, so it works with the keyboard, screen readers and without JavaScript.
	 *
	 * @param array  $s     Settings.
	 * @param string $key   Key.
	 * @param string $label Label.
	 */
	private static function checkbox( $s, $key, $label ) {
		printf(
			'<label class="dmmrd-toggle" for="dmmrd-%1$s"><input type="checkbox" role="switch" id="dmmrd-%1$s" name="%2$s" value="1" %3$s><span class="dmmrd-toggle-track" aria-hidden="true"></span><span class="dmmrd-toggle-label">%4$s</span></label>',
			esc_attr( $key ),
			esc_attr( self::name( $key ) ),
			checked( ! empty( $s[ $key ] ), true, false ),
			esc_html( $label )
		);
	}

	/**
	 * Radio group with optional descriptions.
	 *
	 * @param array  $s       Settings.
	 * @param string $key     Key.
	 * @param array  $options value => label or value => array( label, description ).
	 */
	private static function radios( $s, $key, array $options ) {
		echo '<fieldset class="dmmrd-choices">';
		foreach ( $options as $value => $option ) {
			$label = is_array( $option ) ? $option[0] : $option;
			$desc  = is_array( $option ) ? $option[1] : '';
			printf(
				'<label class="dmmrd-choice"><input type="radio" name="%1$s" value="%2$s" %3$s><span class="dmmrd-choice-body"><strong>%4$s</strong>%5$s</span></label>',
				esc_attr( self::name( $key ) ),
				esc_attr( $value ),
				checked( (string) $s[ $key ], (string) $value, false ),
				esc_html( $label ),
				$desc ? '<small>' . esc_html( $desc ) . '</small>' : ''
			);
		}
		echo '</fieldset>';
	}

	/**
	 * Select.
	 *
	 * @param array  $s       Settings.
	 * @param string $key     Key.
	 * @param array  $options value => label.
	 */
	private static function select( $s, $key, array $options ) {
		printf( '<select id="dmmrd-%1$s" name="%2$s">', esc_attr( $key ), esc_attr( self::name( $key ) ) );
		foreach ( $options as $value => $label ) {
			printf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( $value ), selected( (string) $s[ $key ], (string) $value, false ), esc_html( $label ) );
		}
		echo '</select>';
	}

	/**
	 * Input field.
	 *
	 * @param array  $s     Settings.
	 * @param string $key   Key.
	 * @param string $type  Input type.
	 * @param array  $attrs Extra attributes.
	 */
	private static function input( $s, $key, $type = 'text', array $attrs = array() ) {
		$attrs = array_merge( array( 'class' => 'regular-text' ), $attrs );
		$extra = '';
		foreach ( $attrs as $attr => $value ) {
			$extra .= ' ' . esc_attr( $attr ) . '="' . esc_attr( $value ) . '"';
		}
		printf(
			'<input type="%1$s" id="dmmrd-%2$s" name="%3$s" value="%4$s"%5$s>',
			esc_attr( $type ),
			esc_attr( $key ),
			esc_attr( self::name( $key ) ),
			esc_attr( (string) $s[ $key ] ),
			$extra // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
		);
	}

	/**
	 * Textarea.
	 *
	 * @param array  $s           Settings.
	 * @param string $key         Key.
	 * @param int    $rows        Rows.
	 * @param string $placeholder Placeholder.
	 * @param string $class       CSS class.
	 */
	private static function textarea( $s, $key, $rows = 4, $placeholder = '', $class = 'large-text' ) {
		printf(
			'<textarea id="dmmrd-%1$s" name="%2$s" rows="%3$d" class="%4$s" placeholder="%5$s">%6$s</textarea>',
			esc_attr( $key ),
			esc_attr( self::name( $key ) ),
			(int) $rows,
			esc_attr( $class ),
			esc_attr( $placeholder ),
			esc_textarea( (string) $s[ $key ] )
		);
	}

	/**
	 * Colour picker.
	 *
	 * @param array  $s   Settings.
	 * @param string $key Key.
	 */
	private static function color( $s, $key ) {
		$default = DMMRD_Settings::fields()[ $key ]['default'];
		printf(
			'<input type="text" id="dmmrd-%1$s" name="%2$s" value="%3$s" class="dmmrd-color" data-default-color="%4$s">',
			esc_attr( $key ),
			esc_attr( self::name( $key ) ),
			esc_attr( $s[ $key ] ),
			esc_attr( $default )
		);
	}

	/**
	 * Image picker using the media library.
	 *
	 * @param array  $s   Settings.
	 * @param string $key Key.
	 */
	private static function media( $s, $key ) {
		$url = (string) $s[ $key ];
		?>
		<div class="dmmrd-media">
			<img src="<?php echo esc_url( $url ); ?>" alt="" class="dmmrd-media-preview" <?php echo $url ? '' : 'hidden'; ?>>
			<input type="url" id="dmmrd-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( self::name( $key ) ); ?>" value="<?php echo esc_attr( $url ); ?>" class="regular-text dmmrd-media-url" placeholder="https://">
			<button type="button" class="button dmmrd-media-select"><?php esc_html_e( 'Choose image', 'dynamic-maintenance-mode' ); ?></button>
			<button type="button" class="button-link dmmrd-media-remove" <?php echo $url ? '' : 'hidden'; ?>><?php esc_html_e( 'Remove', 'dynamic-maintenance-mode' ); ?></button>
		</div>
		<?php
	}

	/* ---------------------------------------------------------------------
	 * Tabs
	 * ------------------------------------------------------------------ */

	/**
	 * General tab.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_general( $s ) {
		self::section( __( 'Maintenance mode', 'dynamic-maintenance-mode' ) );

		self::row_start( __( 'Status', 'dynamic-maintenance-mode' ) );
		self::checkbox( $s, 'enabled', __( 'Enable maintenance mode', 'dynamic-maintenance-mode' ) );
		self::row_end( __( 'When a schedule is set on the Schedule tab, maintenance is only active during the scheduled times.', 'dynamic-maintenance-mode' ) );

		self::row_start( __( 'Who sees the maintenance page', 'dynamic-maintenance-mode' ) );
		self::radios(
			$s,
			'audience',
			array(
				'all'      => array( __( 'Everyone', 'dynamic-maintenance-mode' ), __( 'All visitors, logged in or not.', 'dynamic-maintenance-mode' ) ),
				'guests'   => array( __( 'Logged-out visitors only', 'dynamic-maintenance-mode' ), __( 'Anyone who is logged in sees the live site.', 'dynamic-maintenance-mode' ) ),
				'loggedin' => array( __( 'Logged-in users only', 'dynamic-maintenance-mode' ), __( 'For members areas: the public sees the live site.', 'dynamic-maintenance-mode' ) ),
			)
		);
		self::row_end( __( 'Roles, IP addresses and preview links on the Access tab can always see the live site.', 'dynamic-maintenance-mode' ) );

		self::row_start( __( 'Where it applies', 'dynamic-maintenance-mode' ) );
		self::radios(
			$s,
			'target',
			array(
				'site'  => __( 'Entire website', 'dynamic-maintenance-mode' ),
				'pages' => __( 'Specific pages', 'dynamic-maintenance-mode' ),
				'urls'  => __( 'URLs containing a keyword', 'dynamic-maintenance-mode' ),
			)
		);
		self::row_end();

		self::row_start( __( 'Pages', 'dynamic-maintenance-mode' ), 'dmmrd-target_pages', 'target=pages' );
		$pages = get_pages( array( 'post_status' => 'publish,private,draft' ) );
		echo '<select id="dmmrd-target_pages" name="' . esc_attr( self::name( 'target_pages' ) ) . '[]" multiple size="8" class="dmmrd-multi">';
		foreach ( $pages as $page ) {
			$depth = count( get_post_ancestors( $page ) );
			printf(
				'<option value="%1$d" %2$s>%3$s</option>',
				(int) $page->ID,
				selected( in_array( (int) $page->ID, array_map( 'intval', (array) $s['target_pages'] ), true ), true, false ),
				esc_html( str_repeat( '— ', $depth ) . ( $page->post_title ? $page->post_title : __( '(no title)', 'dynamic-maintenance-mode' ) ) )
			);
		}
		echo '</select>';
		self::row_end( __( 'Hold Ctrl (Cmd on a Mac) to select several pages. The WooCommerce shop page and the posts page work too.', 'dynamic-maintenance-mode' ) );

		self::row_start( __( 'URL keywords', 'dynamic-maintenance-mode' ), 'dmmrd-target_urls', 'target=urls' );
		self::textarea( $s, 'target_urls', 4, "checkout\ncart\n/shop/", 'regular-text' );
		self::row_end( __( 'One per line. A request whose address contains any keyword gets the maintenance page, for example <code>checkout</code> matches <code>/checkout/</code>.', 'dynamic-maintenance-mode' ) );

		self::section_end();

		self::section( __( 'Page content', 'dynamic-maintenance-mode' ) );

		self::row_start( __( 'Content source', 'dynamic-maintenance-mode' ) );
		self::radios(
			$s,
			'content_source',
			array(
				'builtin' => array( __( 'Built-in designer', 'dynamic-maintenance-mode' ), __( 'Heading, message, colours and layout from the Design tab.', 'dynamic-maintenance-mode' ) ),
				'page'    => array( __( 'A WordPress page', 'dynamic-maintenance-mode' ), __( 'Build the content with the block editor or a page builder. Logo, countdown, signup and social links are still added.', 'dynamic-maintenance-mode' ) ),
			)
		);
		self::row_end();

		self::row_start( __( 'Page to show', 'dynamic-maintenance-mode' ), 'dmmrd-display_page', 'content_source=page' );
		wp_dropdown_pages(
			array(
				'name'              => esc_attr( self::name( 'display_page' ) ),
				'id'                => 'dmmrd-display_page',
				'selected'          => (int) $s['display_page'],
				'show_option_none'  => esc_html__( '— Select a page —', 'dynamic-maintenance-mode' ),
				'option_none_value' => '0',
			)
		);
		self::row_end( __( 'The page must be published.', 'dynamic-maintenance-mode' ) );

		self::section_end();
	}

	/**
	 * Schedule tab.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_schedule( $s ) {
		$timezone = wp_timezone_string();

		self::section(
			__( 'When maintenance is active', 'dynamic-maintenance-mode' ),
			__( 'Maintenance mode must also be enabled on the General tab.', 'dynamic-maintenance-mode' )
		);

		self::row_start( __( 'Activation', 'dynamic-maintenance-mode' ) );
		self::radios(
			$s,
			'activation',
			array(
				'always'    => array( __( 'Always', 'dynamic-maintenance-mode' ), __( 'Active whenever maintenance mode is enabled.', 'dynamic-maintenance-mode' ) ),
				'window'    => array( __( 'Between two dates', 'dynamic-maintenance-mode' ), __( 'Starts and ends automatically, once.', 'dynamic-maintenance-mode' ) ),
				'recurring' => array( __( 'Recurring', 'dynamic-maintenance-mode' ), __( 'Every week on chosen days, for example every Sunday from 02:00 to 04:00.', 'dynamic-maintenance-mode' ) ),
			)
		);
		self::row_end(
			sprintf(
				/* translators: 1: timezone name, 2: current date and time, 3: settings URL */
				__( 'Times use the site timezone, <strong>%1$s</strong> (now %2$s). <a href="%3$s">Change timezone</a>.', 'dynamic-maintenance-mode' ),
				esc_html( $timezone ),
				esc_html( DMMRD_Status::format( DMMRD_Status::now() ) ),
				esc_url( admin_url( 'options-general.php' ) )
			)
		);

		self::row_start( __( 'Start', 'dynamic-maintenance-mode' ), 'dmmrd-window_start', 'activation=window' );
		self::input( $s, 'window_start', 'datetime-local', array( 'class' => '' ) );
		self::row_end( __( 'Leave empty to start straight away.', 'dynamic-maintenance-mode' ) );

		self::row_start( __( 'End', 'dynamic-maintenance-mode' ), 'dmmrd-window_end', 'activation=window' );
		self::input( $s, 'window_end', 'datetime-local', array( 'class' => '' ) );
		self::row_end( __( 'Leave empty to stay in maintenance until you turn it off.', 'dynamic-maintenance-mode' ) );

		self::row_start( __( 'Days', 'dynamic-maintenance-mode' ), '', 'activation=recurring' );
		$days = array(
			'mon' => __( 'Mon', 'dynamic-maintenance-mode' ),
			'tue' => __( 'Tue', 'dynamic-maintenance-mode' ),
			'wed' => __( 'Wed', 'dynamic-maintenance-mode' ),
			'thu' => __( 'Thu', 'dynamic-maintenance-mode' ),
			'fri' => __( 'Fri', 'dynamic-maintenance-mode' ),
			'sat' => __( 'Sat', 'dynamic-maintenance-mode' ),
			'sun' => __( 'Sun', 'dynamic-maintenance-mode' ),
		);
		echo '<fieldset class="dmmrd-days">';
		foreach ( $days as $value => $label ) {
			printf(
				'<label><input type="checkbox" name="%1$s[]" value="%2$s" %3$s> %4$s</label>',
				esc_attr( self::name( 'recurring_days' ) ),
				esc_attr( $value ),
				checked( in_array( $value, (array) $s['recurring_days'], true ), true, false ),
				esc_html( $label )
			);
		}
		echo '</fieldset><p class="dmmrd-presets">';
		echo '<button type="button" class="button-link" data-dmmrd-days="mon,tue,wed,thu,fri,sat,sun">' . esc_html__( 'Every day', 'dynamic-maintenance-mode' ) . '</button> · ';
		echo '<button type="button" class="button-link" data-dmmrd-days="mon,tue,wed,thu,fri">' . esc_html__( 'Weekdays', 'dynamic-maintenance-mode' ) . '</button> · ';
		echo '<button type="button" class="button-link" data-dmmrd-days="sat,sun">' . esc_html__( 'Weekends', 'dynamic-maintenance-mode' ) . '</button>';
		echo '</p>';
		self::row_end();

		self::row_start( __( 'Time', 'dynamic-maintenance-mode' ), 'dmmrd-recurring_start', 'activation=recurring' );
		self::input( $s, 'recurring_start', 'time', array( 'class' => '' ) );
		echo ' <span class="dmmrd-to">' . esc_html__( 'to', 'dynamic-maintenance-mode' ) . '</span> ';
		self::input( $s, 'recurring_end', 'time', array( 'class' => '', 'aria-label' => __( 'End time', 'dynamic-maintenance-mode' ) ) );
		self::row_end( __( 'An end time earlier than the start time runs past midnight, for example 22:00 to 02:00.', 'dynamic-maintenance-mode' ) );

		self::section_end();
	}

	/**
	 * Access tab.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_access( $s ) {
		self::section( __( 'Who can see the live site', 'dynamic-maintenance-mode' ) );

		self::row_start( __( 'User roles', 'dynamic-maintenance-mode' ) );
		echo '<fieldset class="dmmrd-columns">';
		foreach ( wp_roles()->get_names() as $role => $name ) {
			printf(
				'<label><input type="checkbox" name="%1$s[]" value="%2$s" %3$s> %4$s</label>',
				esc_attr( self::name( 'bypass_roles' ) ),
				esc_attr( $role ),
				checked( in_array( $role, (array) $s['bypass_roles'], true ), true, false ),
				esc_html( translate_user_role( $name ) )
			);
		}
		echo '</fieldset>';
		self::row_end( __( 'Logged-in users with these roles always see the live site. Keep Administrator ticked so you can check your work.', 'dynamic-maintenance-mode' ) );

		$ip = DMMRD_Access::client_ip( ! empty( $s['trust_proxy'] ) );
		self::row_start( __( 'IP whitelist', 'dynamic-maintenance-mode' ), 'dmmrd-ip_whitelist' );
		self::textarea( $s, 'ip_whitelist', 5, "203.0.113.10\n198.51.100.0/24   # office\n2001:db8::/32", 'regular-text code' );
		if ( $ip ) {
			echo '<p class="dmmrd-inline-help">';
			/* translators: %s: IP address */
			printf( esc_html__( 'Your IP address: %s', 'dynamic-maintenance-mode' ), '<code>' . esc_html( $ip ) . '</code>' );
			echo ' <button type="button" class="button-link" data-dmmrd-add-ip="' . esc_attr( $ip ) . '">' . esc_html__( 'Add it', 'dynamic-maintenance-mode' ) . '</button></p>';
		}
		self::row_end( __( 'One per line: single addresses, CIDR ranges (<code>10.0.0.0/8</code>) or IPv4 wildcards (<code>192.168.1.*</code>). Add a comment after <code>#</code>. Invalid lines are removed when you save.', 'dynamic-maintenance-mode' ) );

		self::row_start( __( 'Proxy', 'dynamic-maintenance-mode' ) );
		self::checkbox( $s, 'trust_proxy', __( 'My site is behind a proxy or CDN (Cloudflare, load balancer)', 'dynamic-maintenance-mode' ) );
		self::row_end( __( 'Reads the visitor IP from proxy headers. Only turn this on if you really use a proxy: otherwise anyone can fake their IP and get past the whitelist.', 'dynamic-maintenance-mode' ) );

		self::section_end();

		self::section( __( 'Secret preview link', 'dynamic-maintenance-mode' ), __( 'Share a link that lets someone, such as a client, see the live site without an account.', 'dynamic-maintenance-mode' ) );

		self::row_start( __( 'Preview link', 'dynamic-maintenance-mode' ) );
		self::checkbox( $s, 'preview_enabled', __( 'Enable the secret preview link', 'dynamic-maintenance-mode' ) );
		self::row_end();

		self::row_start( __( 'Link', 'dynamic-maintenance-mode' ), 'dmmrd-preview-url', 'preview_enabled=1' );
		?>
		<div class="dmmrd-copy-field">
			<input type="text" id="dmmrd-preview-url" class="large-text code" readonly value="<?php echo esc_attr( DMMRD_Access::preview_url() ); ?>">
			<button type="button" class="button" data-dmmrd-copy="#dmmrd-preview-url"><?php esc_html_e( 'Copy', 'dynamic-maintenance-mode' ); ?></button>
			<a class="button-link-delete" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=dmmrd_regenerate_token' ), 'dmmrd_regenerate_token' ) ); ?>" data-dmmrd-confirm="<?php esc_attr_e( 'Create a new link? Anyone using the current link loses access.', 'dynamic-maintenance-mode' ); ?>"><?php esc_html_e( 'Create new link', 'dynamic-maintenance-mode' ); ?></a>
		</div>
		<?php
		self::row_end( __( 'Opening the link stores a cookie in that browser; it then sees the live site until the cookie expires.', 'dynamic-maintenance-mode' ) );

		self::row_start( __( 'Access lasts', 'dynamic-maintenance-mode' ), 'dmmrd-preview_days', 'preview_enabled=1' );
		self::input( $s, 'preview_days', 'number', array( 'class' => 'small-text', 'min' => 1, 'max' => 365 ) );
		echo ' ' . esc_html__( 'days', 'dynamic-maintenance-mode' );
		self::row_end();

		self::section_end();

		self::section( __( 'Admin bar', 'dynamic-maintenance-mode' ) );
		self::row_start( __( 'Status indicator', 'dynamic-maintenance-mode' ) );
		self::checkbox( $s, 'admin_bar', __( 'Show the maintenance status and a quick on/off switch in the admin bar', 'dynamic-maintenance-mode' ) );
		self::row_end();
		self::section_end();
	}

	/**
	 * Design tab.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_design( $s ) {
		if ( 'page' === $s['content_source'] ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html__( 'The content comes from a WordPress page (General tab), so the heading and message below are not used. Logo, colours, countdown, signup and social links still apply.', 'dynamic-maintenance-mode' ) . '</p></div>';
		}

		self::section( __( 'Layout', 'dynamic-maintenance-mode' ) );
		self::row_start( __( 'Layout', 'dynamic-maintenance-mode' ) );
		$layouts = array(
			'centered' => __( 'Centered card', 'dynamic-maintenance-mode' ),
			'split'    => __( 'Split screen', 'dynamic-maintenance-mode' ),
			'minimal'  => __( 'Minimal', 'dynamic-maintenance-mode' ),
		);
		echo '<fieldset class="dmmrd-layouts">';
		foreach ( $layouts as $value => $label ) {
			printf(
				'<label class="dmmrd-layout"><input type="radio" name="%1$s" value="%2$s" %3$s><span class="dmmrd-layout-thumb dmmrd-thumb-%2$s" aria-hidden="true"><i></i><i></i><i></i></span><span class="dmmrd-layout-name">%4$s</span></label>',
				esc_attr( self::name( 'layout' ) ),
				esc_attr( $value ),
				checked( $s['layout'], $value, false ),
				esc_html( $label )
			);
		}
		echo '</fieldset>';
		self::row_end( __( 'Split screen shows the image below on one side.', 'dynamic-maintenance-mode' ) );
		self::section_end();

		self::section( __( 'Content', 'dynamic-maintenance-mode' ) );

		self::row_start( __( 'Logo', 'dynamic-maintenance-mode' ), 'dmmrd-logo' );
		self::media( $s, 'logo' );
		self::row_end();

		self::row_start( __( 'Logo width', 'dynamic-maintenance-mode' ), 'dmmrd-logo_width' );
		self::input( $s, 'logo_width', 'number', array( 'class' => 'small-text', 'min' => 40, 'max' => 600 ) );
		echo ' px';
		self::row_end();

		self::row_start( __( 'Heading', 'dynamic-maintenance-mode' ), 'dmmrd-heading' );
		self::input( $s, 'heading', 'text', array( 'placeholder' => __( 'We will be back soon', 'dynamic-maintenance-mode' ) ) );
		self::row_end();

		self::row_start( __( 'Message', 'dynamic-maintenance-mode' ), 'dmmrd_message' );
		wp_editor(
			(string) $s['message'],
			'dmmrd_message',
			array(
				'textarea_name' => self::name( 'message' ),
				'textarea_rows' => 8,
				'media_buttons' => true,
				'teeny'         => false,
			)
		);
		self::row_end( __( 'Leave empty for a standard message.', 'dynamic-maintenance-mode' ) );

		self::row_start( __( 'Image', 'dynamic-maintenance-mode' ), 'dmmrd-image' );
		self::media( $s, 'image' );
		self::row_end( __( 'Shown above the heading, or on the side in the split screen layout.', 'dynamic-maintenance-mode' ) );

		self::section_end();

		self::section( __( 'Colours and background', 'dynamic-maintenance-mode' ) );

		self::row_start( __( 'Background', 'dynamic-maintenance-mode' ), 'dmmrd-bg_type' );
		self::select(
			$s,
			'bg_type',
			array(
				'color'    => __( 'Solid colour', 'dynamic-maintenance-mode' ),
				'gradient' => __( 'Gradient', 'dynamic-maintenance-mode' ),
				'image'    => __( 'Image', 'dynamic-maintenance-mode' ),
			)
		);
		self::row_end();

		self::row_start( __( 'Background colour', 'dynamic-maintenance-mode' ), 'dmmrd-bg_color' );
		self::color( $s, 'bg_color' );
		self::row_end();

		self::row_start( __( 'Gradient end colour', 'dynamic-maintenance-mode' ), 'dmmrd-bg_color_2', 'bg_type=gradient' );
		self::color( $s, 'bg_color_2' );
		self::row_end();

		self::row_start( __( 'Background image', 'dynamic-maintenance-mode' ), 'dmmrd-bg_image', 'bg_type=image' );
		self::media( $s, 'bg_image' );
		self::row_end();

		self::row_start( __( 'Darken image', 'dynamic-maintenance-mode' ), 'dmmrd-overlay', 'bg_type=image' );
		self::input( $s, 'overlay', 'range', array( 'class' => 'dmmrd-range', 'min' => 0, 'max' => 90, 'step' => 5 ) );
		echo ' <output for="dmmrd-overlay" class="dmmrd-range-value">' . (int) $s['overlay'] . '%</output>';
		self::row_end( __( 'A dark layer over the image keeps text readable.', 'dynamic-maintenance-mode' ) );

		self::row_start( __( 'Card colour', 'dynamic-maintenance-mode' ), 'dmmrd-card_color', 'layout=centered|split' );
		self::color( $s, 'card_color' );
		self::row_end();

		self::row_start( __( 'Heading colour', 'dynamic-maintenance-mode' ), 'dmmrd-heading_color' );
		self::color( $s, 'heading_color' );
		self::row_end();

		self::row_start( __( 'Text colour', 'dynamic-maintenance-mode' ), 'dmmrd-text_color' );
		self::color( $s, 'text_color' );
		self::row_end();

		self::row_start( __( 'Accent colour', 'dynamic-maintenance-mode' ), 'dmmrd-accent_color' );
		self::color( $s, 'accent_color' );
		self::row_end( __( 'Buttons, links, countdown and icons.', 'dynamic-maintenance-mode' ) );

		self::row_start( __( 'Font', 'dynamic-maintenance-mode' ), 'dmmrd-font' );
		self::select(
			$s,
			'font',
			array(
				'system'  => __( 'System (clean sans-serif)', 'dynamic-maintenance-mode' ),
				'serif'   => __( 'Serif', 'dynamic-maintenance-mode' ),
				'rounded' => __( 'Rounded', 'dynamic-maintenance-mode' ),
				'mono'    => __( 'Monospace', 'dynamic-maintenance-mode' ),
			)
		);
		self::row_end( __( 'Uses fonts already on the visitor\'s device, so nothing is loaded from third-party servers.', 'dynamic-maintenance-mode' ) );

		self::section_end();

		self::section( __( 'Countdown', 'dynamic-maintenance-mode' ) );

		self::row_start( __( 'Countdown timer', 'dynamic-maintenance-mode' ) );
		self::checkbox( $s, 'countdown_enabled', __( 'Show a countdown', 'dynamic-maintenance-mode' ) );
		self::row_end( __( 'Counts down to the end of the scheduled maintenance period. Without a scheduled end, it uses the date below.', 'dynamic-maintenance-mode' ) );

		self::row_start( __( 'Label', 'dynamic-maintenance-mode' ), 'dmmrd-countdown_label', 'countdown_enabled=1' );
		self::input( $s, 'countdown_label', 'text', array( 'placeholder' => __( 'We will be back in', 'dynamic-maintenance-mode' ) ) );
		self::row_end();

		self::row_start( __( 'Count down to', 'dynamic-maintenance-mode' ), 'dmmrd-countdown_target', 'countdown_enabled=1' );
		self::input( $s, 'countdown_target', 'datetime-local', array( 'class' => '' ) );
		self::row_end( __( 'Used when maintenance has no scheduled end.', 'dynamic-maintenance-mode' ) );

		self::row_start( __( 'When it reaches zero', 'dynamic-maintenance-mode' ), '', 'countdown_enabled=1' );
		self::checkbox( $s, 'countdown_reload', __( 'Reload the page so visitors land on the live site', 'dynamic-maintenance-mode' ) );
		self::row_end();

		self::section_end();

		self::section( __( 'Custom CSS', 'dynamic-maintenance-mode' ) );
		self::row_start( __( 'CSS', 'dynamic-maintenance-mode' ), 'dmmrd-custom_css' );
		if ( current_user_can( 'unfiltered_html' ) ) {
			self::textarea( $s, 'custom_css', 8, ".dmmrd-heading { letter-spacing: 0; }", 'large-text code' );
			self::row_end( __( 'Added after the plugin styles. Main classes: <code>.dmmrd-card</code>, <code>.dmmrd-heading</code>, <code>.dmmrd-message</code>, <code>.dmmrd-countdown</code>, <code>.dmmrd-signup</code>.', 'dynamic-maintenance-mode' ) );
		} else {
			echo '<p>' . esc_html__( 'Your account is not allowed to edit custom CSS.', 'dynamic-maintenance-mode' ) . '</p>';
			self::row_end();
		}
		self::section_end();
	}

	/**
	 * Signup and social tab.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_engagement( $s ) {
		self::section( __( 'Email signup', 'dynamic-maintenance-mode' ), __( 'Let visitors leave their email address to hear when you are back. Addresses are listed on the Subscribers tab.', 'dynamic-maintenance-mode' ) );

		self::row_start( __( 'Signup form', 'dynamic-maintenance-mode' ) );
		self::checkbox( $s, 'signup_enabled', __( 'Show the email signup form', 'dynamic-maintenance-mode' ) );
		self::row_end();

		self::row_start( __( 'Heading', 'dynamic-maintenance-mode' ), 'dmmrd-signup_heading', 'signup_enabled=1' );
		self::input( $s, 'signup_heading', 'text', array( 'placeholder' => __( 'Get notified when we are back', 'dynamic-maintenance-mode' ) ) );
		self::row_end();

		self::row_start( __( 'Button text', 'dynamic-maintenance-mode' ), 'dmmrd-signup_button', 'signup_enabled=1' );
		self::input( $s, 'signup_button', 'text', array( 'placeholder' => __( 'Notify me', 'dynamic-maintenance-mode' ) ) );
		self::row_end();

		self::row_start( __( 'Thank-you message', 'dynamic-maintenance-mode' ), 'dmmrd-signup_success', 'signup_enabled=1' );
		self::input( $s, 'signup_success', 'text', array( 'placeholder' => __( 'Thanks! We will let you know when we are back.', 'dynamic-maintenance-mode' ) ) );
		self::row_end();

		self::row_start( __( 'Consent checkbox', 'dynamic-maintenance-mode' ), 'dmmrd-signup_consent', 'signup_enabled=1' );
		self::input( $s, 'signup_consent', 'text', array( 'class' => 'large-text', 'placeholder' => __( 'I agree to receive one email when the site is back online.', 'dynamic-maintenance-mode' ) ) );
		self::row_end( __( 'If you enter text here, visitors must tick a checkbox with this text before signing up (useful for GDPR).', 'dynamic-maintenance-mode' ) );

		self::section_end();

		self::section( __( 'Social links', 'dynamic-maintenance-mode' ), __( 'Fill in the profiles you want to show. Empty ones are hidden.', 'dynamic-maintenance-mode' ) );
		$networks = array(
			'social_facebook'  => array( 'Facebook', 'https://facebook.com/…' ),
			'social_x'         => array( 'X (Twitter)', 'https://x.com/…' ),
			'social_instagram' => array( 'Instagram', 'https://instagram.com/…' ),
			'social_linkedin'  => array( 'LinkedIn', 'https://linkedin.com/company/…' ),
			'social_youtube'   => array( 'YouTube', 'https://youtube.com/@…' ),
			'social_pinterest' => array( 'Pinterest', 'https://pinterest.com/…' ),
			'social_whatsapp'  => array( 'WhatsApp', 'https://wa.me/…' ),
			'social_website'   => array( __( 'Other website', 'dynamic-maintenance-mode' ), 'https://' ),
		);
		foreach ( $networks as $key => $network ) {
			self::row_start( $network[0], 'dmmrd-' . $key );
			self::input( $s, $key, 'url', array( 'placeholder' => $network[1] ) );
			self::row_end();
		}
		self::row_start( __( 'Email address', 'dynamic-maintenance-mode' ), 'dmmrd-social_email' );
		self::input( $s, 'social_email', 'email', array( 'placeholder' => 'hello@example.com' ) );
		self::row_end();
		self::section_end();
	}

	/**
	 * SEO tab.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_seo( $s ) {
		self::section( __( 'Search engines', 'dynamic-maintenance-mode' ), __( 'The maintenance page is sent with HTTP status 503 (Service Unavailable) and a Retry-After header, which tells search engines the outage is temporary so your rankings are kept.', 'dynamic-maintenance-mode' ) );

		self::row_start( __( 'Page title', 'dynamic-maintenance-mode' ), 'dmmrd-seo_title' );
		/* translators: %s: site name */
		self::input( $s, 'seo_title', 'text', array( 'class' => 'large-text', 'placeholder' => sprintf( __( '%s is under maintenance', 'dynamic-maintenance-mode' ), get_bloginfo( 'name' ) ) ) );
		self::row_end( __( 'Shown in the browser tab and search results.', 'dynamic-maintenance-mode' ) );

		self::row_start( __( 'Meta description', 'dynamic-maintenance-mode' ), 'dmmrd-seo_description' );
		self::textarea( $s, 'seo_description', 3 );
		self::row_end();

		self::row_start( __( 'Indexing', 'dynamic-maintenance-mode' ) );
		self::checkbox( $s, 'noindex', __( 'Ask search engines not to index the maintenance page (noindex)', 'dynamic-maintenance-mode' ) );
		self::row_end( __( 'Usually not needed: the 503 status already prevents indexing. Useful for a long "coming soon" period on a brand new site.', 'dynamic-maintenance-mode' ) );

		self::row_start( __( 'Retry after', 'dynamic-maintenance-mode' ), 'dmmrd-retry_after' );
		self::input( $s, 'retry_after', 'number', array( 'class' => 'small-text', 'min' => 1, 'max' => 10080 ) );
		echo ' ' . esc_html__( 'minutes', 'dynamic-maintenance-mode' );
		self::row_end( __( 'How long crawlers should wait before trying again. When the schedule or countdown has an end time, that is used instead.', 'dynamic-maintenance-mode' ) );

		self::section_end();
	}

	/**
	 * Alerts and errors tab.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_alerts( $s ) {
		self::section(
			__( 'Show the maintenance page on errors', 'dynamic-maintenance-mode' ),
			__( 'When a PHP or WordPress error breaks a page, show visitors your maintenance page instead of the "There has been a critical error on this website" screen.', 'dynamic-maintenance-mode' )
		);

		self::row_start( __( 'When an error happens', 'dynamic-maintenance-mode' ) );
		self::radios(
			$s,
			'error_page',
			array(
				'off'  => array( __( 'Show the WordPress error', 'dynamic-maintenance-mode' ), __( 'Visitors see the standard "critical error" screen.', 'dynamic-maintenance-mode' ) ),
				'page' => array( __( 'Show the maintenance page', 'dynamic-maintenance-mode' ), __( 'Only on pages that hit the error. The rest of the site stays online, and the page works again as soon as the error is fixed.', 'dynamic-maintenance-mode' ) ),
				'lock' => array( __( 'Show it and lock the site', 'dynamic-maintenance-mode' ), __( 'The whole site goes into emergency maintenance until you turn it off. Use this for shops and sites where a half-broken site is worse than an offline one.', 'dynamic-maintenance-mode' ) ),
			)
		);
		self::row_end( __( 'Only fatal errors, the kind that stop a page from loading, are handled. Warnings and notices do not break the page, so they never trigger this. Users who can bypass maintenance (Access tab) still see the real error so they can fix it.', 'dynamic-maintenance-mode' ) );

		self::row_start( __( 'Early errors', 'dynamic-maintenance-mode' ), '', 'error_page=page|lock' );
		self::checkbox( $s, 'error_dropins', __( 'Also cover errors that happen before this plugin loads, and database connection errors', 'dynamic-maintenance-mode' ) );
		self::row_end( self::dropins_status() );

		self::row_start( __( 'Heading', 'dynamic-maintenance-mode' ), 'dmmrd-error_heading', 'error_page=page|lock' );
		self::input( $s, 'error_heading', 'text', array( 'class' => 'regular-text', 'placeholder' => '' !== $s['heading'] ? $s['heading'] : __( 'We will be back soon', 'dynamic-maintenance-mode' ) ) );
		self::row_end( __( 'Leave empty to use the heading from the Design tab.', 'dynamic-maintenance-mode' ) );

		self::row_start( __( 'Message', 'dynamic-maintenance-mode' ), 'dmmrd-error_message', 'error_page=page|lock' );
		self::textarea( $s, 'error_message', 3, __( 'We are fixing a technical problem and will be back online shortly. Thank you for your patience.', 'dynamic-maintenance-mode' ) );
		self::row_end( __( 'Leave empty to use the message from the Design tab. The page uses your design (layout, colours, logo) but leaves out the countdown, signup form and social links, which may not work while the site has an error.', 'dynamic-maintenance-mode' ) );

		self::section_end();

		self::section( __( 'Email notifications', 'dynamic-maintenance-mode' ) );

		self::row_start( __( 'Notifications', 'dynamic-maintenance-mode' ) );
		self::checkbox( $s, 'notify_enabled', __( 'Send email notifications', 'dynamic-maintenance-mode' ) );
		self::row_end();

		self::row_start( __( 'Send to', 'dynamic-maintenance-mode' ), 'dmmrd-notify_emails', 'notify_enabled=1' );
		self::input( $s, 'notify_emails', 'text', array( 'class' => 'large-text', 'placeholder' => get_option( 'admin_email' ) ) );
		self::row_end( __( 'Separate several addresses with commas. Leave empty to use the site admin email.', 'dynamic-maintenance-mode' ) );

		self::row_start( __( 'Email me when', 'dynamic-maintenance-mode' ), '', 'notify_enabled=1' );
		echo '<fieldset class="dmmrd-stack">';
		self::checkbox( $s, 'notify_on_change', __( 'Maintenance mode turns on or off (including by schedule)', 'dynamic-maintenance-mode' ) );
		self::checkbox( $s, 'notify_on_error', __( 'A fatal error happens (at most one email per hour)', 'dynamic-maintenance-mode' ) );
		echo '</fieldset>';
		self::row_end();

		self::section_end();

		self::section( __( 'Error log', 'dynamic-maintenance-mode' ) );

		self::row_start( __( 'Activity log', 'dynamic-maintenance-mode' ) );
		self::checkbox( $s, 'log_errors', __( 'Record fatal errors in the activity log', 'dynamic-maintenance-mode' ) );
		self::row_end( __( 'The log shows the error message, file and line, so you can see what broke without server access.', 'dynamic-maintenance-mode' ) );

		self::section_end();
	}

	/**
	 * Explanation and current state of the error-page drop-ins (HTML, escaped).
	 *
	 * @return string
	 */
	private static function dropins_status() {
		$text = esc_html__( 'Adds two files that WordPress itself loads on these errors, with a copy of your error page that is refreshed whenever you save. In that early stage, logged-in users see the real error, and other visitors see the page. The files are removed when you turn this off or deactivate the plugin.', 'dynamic-maintenance-mode' );

		if ( is_multisite() ) {
			return $text . '<br><strong>' . esc_html__( 'Not available on multisite, where these files would apply to every site in the network.', 'dynamic-maintenance-mode' ) . '</strong>';
		}

		$lines = array();
		foreach ( DMMRD_Dropins::FILES as $file ) {
			$status = DMMRD_Dropins::status( $file );
			$code   = '<code>wp-content/' . esc_html( $file ) . '</code>';
			if ( 'foreign' === $status ) {
				/* translators: %s: file name */
				$lines[] = '<span class="dmmrd-badge dmmrd-badge-warning">' . esc_html__( 'Skipped', 'dynamic-maintenance-mode' ) . '</span> ' . sprintf( esc_html__( '%s belongs to another plugin, so it was left unchanged.', 'dynamic-maintenance-mode' ), $code );
			} elseif ( 'ours' === $status ) {
				/* translators: %s: file name */
				$lines[] = '<span class="dmmrd-badge dmmrd-badge-success">' . esc_html__( 'Active', 'dynamic-maintenance-mode' ) . '</span> ' . sprintf( esc_html__( '%s is installed.', 'dynamic-maintenance-mode' ), $code );
			} elseif ( DMMRD_Dropins::wanted() ) {
				$lines[] = '<span class="dmmrd-badge dmmrd-badge-error">' . esc_html__( 'Not installed', 'dynamic-maintenance-mode' ) . '</span> ' . (
					'unwritable' === DMMRD_Dropins::last_error()
						/* translators: %s: file name */
						? sprintf( esc_html__( 'Could not create %s: the wp-content folder is not writable.', 'dynamic-maintenance-mode' ), $code )
						/* translators: %s: file name */
						: sprintf( esc_html__( '%s will be created when you save.', 'dynamic-maintenance-mode' ), $code )
				);
			}
		}

		return $text . ( $lines ? '<span class="dmmrd-dropin-status">' . implode( '<br>', $lines ) . '</span>' : '' );
	}

	/**
	 * Subscribers tab.
	 */
	private static function render_subscribers() {
		$total = DMMRD_Subscribers::count();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Pagination only.
		$page     = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$per_page = 50;
		$rows     = DMMRD_Subscribers::get_page( $page, $per_page );
		$pages    = (int) ceil( $total / $per_page );
		?>
		<div class="dmmrd-toolbar">
			<p>
				<?php
				/* translators: %s: number of subscribers */
				echo esc_html( sprintf( _n( '%s subscriber', '%s subscribers', $total, 'dynamic-maintenance-mode' ), number_format_i18n( $total ) ) );
				?>
				<?php if ( ! DMMRD_Settings::get( 'signup_enabled' ) ) : ?>
					— <a href="<?php echo esc_url( self::url( 'engagement' ) ); ?>"><?php esc_html_e( 'The signup form is off. Turn it on.', 'dynamic-maintenance-mode' ); ?></a>
				<?php endif; ?>
			</p>
			<?php if ( $total ) : ?>
				<div class="dmmrd-toolbar-actions">
					<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=dmmrd_export_subscribers' ), 'dmmrd_export_subscribers' ) ); ?>"><?php esc_html_e( 'Export CSV', 'dynamic-maintenance-mode' ); ?></a>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-dmmrd-confirm="<?php esc_attr_e( 'Delete all subscribers? This cannot be undone.', 'dynamic-maintenance-mode' ); ?>">
						<input type="hidden" name="action" value="dmmrd_delete_subscribers">
						<?php wp_nonce_field( 'dmmrd_delete_subscribers' ); ?>
						<button type="submit" class="button button-link-delete"><?php esc_html_e( 'Delete all', 'dynamic-maintenance-mode' ); ?></button>
					</form>
				</div>
			<?php endif; ?>
		</div>

		<table class="widefat striped dmmrd-table">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Email', 'dynamic-maintenance-mode' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Signed up', 'dynamic-maintenance-mode' ); ?></th>
					<th scope="col" class="dmmrd-col-actions"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'dynamic-maintenance-mode' ); ?></span></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( ! $rows ) : ?>
					<tr><td colspan="3"><?php esc_html_e( 'No subscribers yet.', 'dynamic-maintenance-mode' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $rows as $row ) : ?>
					<tr>
						<td><a href="mailto:<?php echo esc_attr( $row['email'] ); ?>"><?php echo esc_html( $row['email'] ); ?></a></td>
						<td><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $row['created_at'] . ' UTC' ) ) ); ?></td>
						<td class="dmmrd-col-actions">
							<a class="button-link-delete" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=dmmrd_delete_subscriber&id=' . (int) $row['id'] ), 'dmmrd_delete_subscriber' ) ); ?>" data-dmmrd-confirm="<?php esc_attr_e( 'Delete this subscriber?', 'dynamic-maintenance-mode' ); ?>"><?php esc_html_e( 'Delete', 'dynamic-maintenance-mode' ); ?></a>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<?php if ( $pages > 1 ) : ?>
			<div class="tablenav"><div class="tablenav-pages">
				<?php
				echo wp_kses_post(
					paginate_links(
						array(
							'base'    => add_query_arg( 'paged', '%#%', self::url( 'subscribers' ) ),
							'format'  => '',
							'current' => $page,
							'total'   => $pages,
						)
					)
				);
				?>
			</div></div>
		<?php endif; ?>
		<?php
	}

	/**
	 * Activity log tab.
	 */
	private static function render_logs() {
		$logs   = DMMRD_Logger::all();
		$levels = array(
			'info'    => __( 'Info', 'dynamic-maintenance-mode' ),
			'success' => __( 'Success', 'dynamic-maintenance-mode' ),
			'warning' => __( 'Warning', 'dynamic-maintenance-mode' ),
			'error'   => __( 'Error', 'dynamic-maintenance-mode' ),
		);
		?>
		<div class="dmmrd-toolbar">
			<p>
				<?php
				/* translators: %d: number of entries kept */
				echo esc_html( sprintf( __( 'The last %d events, newest first.', 'dynamic-maintenance-mode' ), DMMRD_Logger::MAX ) );
				?>
			</p>
			<?php if ( $logs ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-dmmrd-confirm="<?php esc_attr_e( 'Clear the activity log?', 'dynamic-maintenance-mode' ); ?>">
					<input type="hidden" name="action" value="dmmrd_clear_logs">
					<?php wp_nonce_field( 'dmmrd_clear_logs' ); ?>
					<button type="submit" class="button"><?php esc_html_e( 'Clear log', 'dynamic-maintenance-mode' ); ?></button>
				</form>
			<?php endif; ?>
		</div>

		<table class="widefat striped dmmrd-table">
			<thead>
				<tr>
					<th scope="col" class="dmmrd-col-time"><?php esc_html_e( 'Time', 'dynamic-maintenance-mode' ); ?></th>
					<th scope="col" class="dmmrd-col-level"><?php esc_html_e( 'Type', 'dynamic-maintenance-mode' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Event', 'dynamic-maintenance-mode' ); ?></th>
					<th scope="col" class="dmmrd-col-user"><?php esc_html_e( 'User', 'dynamic-maintenance-mode' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( ! $logs ) : ?>
					<tr><td colspan="4"><?php esc_html_e( 'Nothing logged yet.', 'dynamic-maintenance-mode' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $logs as $log ) : ?>
					<?php $level = isset( $levels[ $log['level'] ?? '' ] ) ? $log['level'] : 'info'; ?>
					<tr>
						<td><?php echo esc_html( $log['time'] ?? '' ); ?></td>
						<td><span class="dmmrd-badge dmmrd-badge-<?php echo esc_attr( $level ); ?>"><?php echo esc_html( $levels[ $level ] ); ?></span></td>
						<td><?php echo esc_html( $log['message'] ?? '' ); ?></td>
						<td><?php echo esc_html( ( $log['user'] ?? '' ) ? $log['user'] : '—' ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Tools tab: export, import and reset.
	 */
	private static function render_tools() {
		?>
		<div class="dmmrd-tools">
			<div class="dmmrd-tool">
				<h2><?php esc_html_e( 'Export settings', 'dynamic-maintenance-mode' ); ?></h2>
				<p><?php esc_html_e( 'Download all settings as a JSON file to back them up or copy them to another site. Subscribers, the log and the preview link are not included.', 'dynamic-maintenance-mode' ); ?></p>
				<a class="button button-primary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=dmmrd_export_settings' ), 'dmmrd_export_settings' ) ); ?>"><?php esc_html_e( 'Download settings', 'dynamic-maintenance-mode' ); ?></a>
			</div>

			<div class="dmmrd-tool">
				<h2><?php esc_html_e( 'Import settings', 'dynamic-maintenance-mode' ); ?></h2>
				<p><?php esc_html_e( 'Upload a file exported from this plugin. It replaces the current settings, including whether maintenance mode is on.', 'dynamic-maintenance-mode' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
					<input type="hidden" name="action" value="dmmrd_import_settings">
					<?php wp_nonce_field( 'dmmrd_import_settings' ); ?>
					<label class="screen-reader-text" for="dmmrd-import"><?php esc_html_e( 'Settings file', 'dynamic-maintenance-mode' ); ?></label>
					<input type="file" id="dmmrd-import" name="dmmrd_import" accept=".json,application/json" required>
					<button type="submit" class="button"><?php esc_html_e( 'Import', 'dynamic-maintenance-mode' ); ?></button>
				</form>
			</div>

			<div class="dmmrd-tool dmmrd-tool-danger">
				<h2><?php esc_html_e( 'Reset settings', 'dynamic-maintenance-mode' ); ?></h2>
				<p><?php esc_html_e( 'Restore every setting to its default and turn maintenance mode off. Subscribers and the log are kept.', 'dynamic-maintenance-mode' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-dmmrd-confirm="<?php esc_attr_e( 'Reset all settings to their defaults?', 'dynamic-maintenance-mode' ); ?>">
					<input type="hidden" name="action" value="dmmrd_reset_settings">
					<?php wp_nonce_field( 'dmmrd_reset_settings' ); ?>
					<button type="submit" class="button button-link-delete"><?php esc_html_e( 'Reset to defaults', 'dynamic-maintenance-mode' ); ?></button>
				</form>
			</div>
		</div>
		<?php
	}
}
