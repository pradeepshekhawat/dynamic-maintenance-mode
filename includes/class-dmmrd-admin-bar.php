<?php
/**
 * Admin bar status indicator and quick toggle.
 *
 * @package DynamicMaintenanceMode
 */

defined( 'ABSPATH' ) || exit;

/**
 * Shows the maintenance state in the admin bar, on the front end and in wp-admin.
 */
class DMMRD_Admin_Bar {

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'admin_bar_menu', array( __CLASS__, 'add_node' ), 100 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'styles' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'styles' ) );
		add_action( 'admin_post_dmmrd_toggle', array( __CLASS__, 'handle_toggle' ) );
	}

	/**
	 * Whether the indicator should be shown.
	 *
	 * @return bool
	 */
	private static function visible() {
		return is_admin_bar_showing() && current_user_can( 'manage_options' ) && DMMRD_Settings::get( 'admin_bar' );
	}

	/**
	 * URL that turns maintenance on or off and comes back to the current page.
	 *
	 * @param string $state on or off.
	 * @return string
	 */
	public static function toggle_url( $state ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'dmmrd_toggle',
					'state'  => $state,
				),
				admin_url( 'admin-post.php' )
			),
			'dmmrd_toggle'
		);
	}

	/**
	 * Add the admin bar node.
	 *
	 * @param WP_Admin_Bar $bar Admin bar.
	 */
	public static function add_node( $bar ) {
		if ( ! self::visible() ) {
			return;
		}

		$state  = DMMRD_Status::state();
		$labels = array(
			'on'        => __( 'Maintenance: ON', 'dynamic-maintenance-mode' ),
			'scheduled' => __( 'Maintenance: Scheduled', 'dynamic-maintenance-mode' ),
			'off'       => __( 'Maintenance: OFF', 'dynamic-maintenance-mode' ),
			'emergency' => __( 'Emergency maintenance', 'dynamic-maintenance-mode' ),
		);

		$bar->add_node(
			array(
				'id'    => 'dmmrd',
				'title' => '<span class="ab-icon" aria-hidden="true"></span><span class="dmmrd-ab-light" aria-hidden="true"></span><span class="ab-label">' . esc_html( $labels[ $state ] ) . '</span>',
				'href'  => admin_url( 'admin.php?page=dmmrd-settings' ),
				'meta'  => array( 'class' => 'dmmrd-ab-' . $state ),
			)
		);

		if ( 'off' === $state || 'scheduled' === $state ) {
			$bar->add_node(
				array(
					'parent' => 'dmmrd',
					'id'     => 'dmmrd-on',
					'title'  => esc_html__( 'Turn on now', 'dynamic-maintenance-mode' ),
					'href'   => self::toggle_url( 'on' ),
				)
			);
		}
		if ( 'off' !== $state ) {
			$bar->add_node(
				array(
					'parent' => 'dmmrd',
					'id'     => 'dmmrd-off',
					'title'  => 'emergency' === $state ? esc_html__( 'Turn off emergency maintenance', 'dynamic-maintenance-mode' ) : esc_html__( 'Turn off', 'dynamic-maintenance-mode' ),
					'href'   => self::toggle_url( 'off' ),
				)
			);
		}
		$bar->add_node(
			array(
				'parent' => 'dmmrd',
				'id'     => 'dmmrd-preview',
				'title'  => esc_html__( 'Preview maintenance page', 'dynamic-maintenance-mode' ),
				'href'   => add_query_arg( 'dmmrd_show', '1', home_url( '/' ) ),
				'meta'   => array( 'target' => '_blank' ),
			)
		);
		$bar->add_node(
			array(
				'parent' => 'dmmrd',
				'id'     => 'dmmrd-settings',
				'title'  => esc_html__( 'Settings', 'dynamic-maintenance-mode' ),
				'href'   => admin_url( 'admin.php?page=dmmrd-settings' ),
			)
		);
	}

	/**
	 * Colour the node by state.
	 */
	public static function styles() {
		if ( ! self::visible() ) {
			return;
		}
		// A status light: green = live, red = maintenance on (pulsing), amber = scheduled.
		$css = '#wpadminbar #wp-admin-bar-dmmrd > .ab-item .ab-icon:before{content:"\f308";top:2px}'
			. '#wpadminbar #wp-admin-bar-dmmrd .dmmrd-ab-light{display:inline-block;width:8px;height:8px;margin:0 7px 0 1px;border-radius:50%;vertical-align:middle;position:relative;top:-1px;background:#00ba37;box-shadow:0 0 0 2px rgba(0,186,55,.25),0 0 6px rgba(0,186,55,.8)}'
			. '#wpadminbar #wp-admin-bar-dmmrd.dmmrd-ab-on .dmmrd-ab-light,#wpadminbar #wp-admin-bar-dmmrd.dmmrd-ab-emergency .dmmrd-ab-light{background:#ff4d4f;box-shadow:0 0 0 2px rgba(255,77,79,.3),0 0 8px rgba(255,77,79,.9);animation:dmmrd-ab-pulse 1.6s ease-in-out infinite}'
			. '#wpadminbar #wp-admin-bar-dmmrd.dmmrd-ab-emergency .dmmrd-ab-light{animation-duration:.8s}'
			. '#wpadminbar #wp-admin-bar-dmmrd.dmmrd-ab-scheduled .dmmrd-ab-light{background:#f0b849;box-shadow:0 0 0 2px rgba(240,184,73,.3),0 0 6px rgba(240,184,73,.8)}'
			. '@keyframes dmmrd-ab-pulse{0%,100%{opacity:1}50%{opacity:.45}}'
			. '@media (prefers-reduced-motion:reduce){#wpadminbar #wp-admin-bar-dmmrd .dmmrd-ab-light{animation:none}}'
			// On phones the admin bar shows icons only, so the light sits on the icon's corner.
			. '@media screen and (max-width:782px){#wpadminbar #wp-admin-bar-dmmrd{display:block}#wpadminbar #wp-admin-bar-dmmrd > .ab-item{position:relative;width:52px;text-align:center}#wpadminbar #wp-admin-bar-dmmrd .ab-icon:before{font-size:26px;width:52px;text-align:center}#wpadminbar #wp-admin-bar-dmmrd .dmmrd-ab-light{position:absolute;top:11px;right:9px;margin:0;width:9px;height:9px}}';
		wp_add_inline_style( 'admin-bar', $css );
	}

	/**
	 * Turn maintenance on now, or off (also ends emergency maintenance).
	 */
	public static function handle_toggle() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'dynamic-maintenance-mode' ), 403 );
		}
		check_admin_referer( 'dmmrd_toggle' );

		$state = isset( $_GET['state'] ) ? sanitize_key( wp_unslash( $_GET['state'] ) ) : '';
		$user  = wp_get_current_user()->display_name;

		if ( 'on' === $state ) {
			DMMRD_Settings::update(
				array(
					'enabled'    => 1,
					'activation' => 'always',
				)
			);
		} elseif ( 'off' === $state ) {
			if ( DMMRD_Status::is_emergency() ) {
				DMMRD_Status::clear_emergency();
				/* translators: %s: user display name */
				DMMRD_Logger::add( sprintf( __( 'Emergency maintenance turned off by %s', 'dynamic-maintenance-mode' ), $user ), 'success' );
			}
			DMMRD_Settings::update( array( 'enabled' => 0 ) );
		}

		/* translators: %s: user display name */
		DMMRD_Status::sync( sprintf( __( 'by %s', 'dynamic-maintenance-mode' ), $user ) );

		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : admin_url( 'admin.php?page=dmmrd-settings' ) );
		exit;
	}
}
