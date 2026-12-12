<?php
/**
 * Serving the maintenance page.
 *
 * @package DynamicMaintenanceMode
 */

defined( 'ABSPATH' ) || exit;

/**
 * Decides whether a request gets the maintenance page and renders it.
 */
class DMMRD_Frontend {

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_show' ), 1 );
	}

	/**
	 * Whether this is a normal front-end page request (not admin, AJAX, REST, cron or CLI).
	 *
	 * @return bool
	 */
	public static function is_frontend_request() {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
			return false;
		}
		if ( ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return false;
		}
		if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
			return false;
		}
		return true;
	}

	/**
	 * Show the maintenance page when it applies to this request.
	 */
	public static function maybe_show() {
		if ( ! self::is_frontend_request() || is_customize_preview() ) {
			return;
		}

		$settings = DMMRD_Settings::all();

		// Administrators can look at the saved maintenance page at any time with ?dmmrd_show=1.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view, limited by capability.
		if ( isset( $_GET['dmmrd_show'] ) && current_user_can( 'manage_options' ) ) {
			self::render(
				$settings,
				array(
					'preview'   => true,
					// ?dmmrd_show=error previews the error page.
					'emergency' => 'error' === sanitize_key( wp_unslash( $_GET['dmmrd_show'] ) ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view.
				)
			);
		}

		if ( ! DMMRD_Status::is_active( $settings ) ) {
			return;
		}

		// Let crawlers read robots.txt and browsers fetch the favicon.
		if ( is_robots() || ( function_exists( 'is_favicon' ) && is_favicon() ) ) {
			return;
		}

		if ( DMMRD_Access::can_bypass( $settings ) ) {
			return;
		}

		// Emergency maintenance always covers the whole site and every visitor.
		if ( ! DMMRD_Status::is_emergency() ) {
			if ( 'guests' === $settings['audience'] && is_user_logged_in() ) {
				return;
			}
			if ( 'loggedin' === $settings['audience'] && ! is_user_logged_in() ) {
				return;
			}
			if ( ! self::matches_target( $settings ) ) {
				return;
			}
		}

		/**
		 * Filters whether the maintenance page is shown for this request.
		 *
		 * @param bool  $show     Whether to show it.
		 * @param array $settings Plugin settings.
		 */
		if ( ! apply_filters( 'dmmrd_show_maintenance', true, $settings ) ) {
			return;
		}

		// During emergency maintenance every visit gets the error page, not only the one that failed.
		self::render( $settings, array( 'emergency' => DMMRD_Status::is_emergency() ) );
	}

	/**
	 * Whether the current request is one of the targeted pages or URLs.
	 *
	 * @param array $settings Settings.
	 * @return bool
	 */
	public static function matches_target( array $settings ) {
		if ( 'pages' === $settings['target'] ) {
			$ids = array_map( 'intval', (array) $settings['target_pages'] );
			if ( ! $ids ) {
				return false;
			}
			if ( function_exists( 'is_shop' ) && function_exists( 'wc_get_page_id' ) && is_shop() ) {
				return in_array( (int) wc_get_page_id( 'shop' ), $ids, true );
			}
			if ( is_home() && ! is_front_page() ) {
				return in_array( (int) get_option( 'page_for_posts' ), $ids, true );
			}
			return is_singular() && in_array( (int) get_queried_object_id(), $ids, true );
		}

		if ( 'urls' === $settings['target'] ) {
			$uri = isset( $_SERVER['REQUEST_URI'] ) ? strtolower( rawurldecode( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) ) ) : '';
			foreach ( explode( "\n", (string) $settings['target_urls'] ) as $keyword ) {
				$keyword = strtolower( trim( $keyword ) );
				if ( '' !== $keyword && false !== strpos( $uri, $keyword ) ) {
					return true;
				}
			}
			return false;
		}

		return true;
	}

	/**
	 * Send headers, render the maintenance page and stop.
	 *
	 * @param array $settings Settings to render with (saved, or unsaved for a preview).
	 * @param array $args     preview: admin preview (HTTP 200); emergency: minimal page during a fatal error;
	 *                        retry: seconds for Retry-After (null: from the settings).
	 */
	public static function render( array $settings, array $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'preview'   => false,
				'emergency' => false,
				'retry'     => null,
			)
		);

		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standard constant read by caching plugins.
		}

		if ( ! headers_sent() ) {
			status_header( $args['preview'] ? 200 : 503 );
			nocache_headers();
			header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );
			if ( ! $args['preview'] ) {
				header( 'Retry-After: ' . ( null !== $args['retry'] ? (int) $args['retry'] : self::retry_after( $settings ) ) );
			}
			if ( ! empty( $settings['noindex'] ) ) {
				header( 'X-Robots-Tag: noindex, nofollow' );
			}
		}

		add_filter( 'show_admin_bar', '__return_false' );

		echo self::markup( $settings, $args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Template output, escaped in the template.
		exit;
	}

	/**
	 * The maintenance page HTML, without sending headers.
	 *
	 * @param array $settings Settings.
	 * @param array $args     See render().
	 * @return string
	 */
	public static function markup( array $settings, array $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'preview'   => false,
				'emergency' => false,
			)
		);

		$view = self::build_view( $settings, $args );

		/**
		 * Filters the template file used for the maintenance page.
		 *
		 * A theme can also provide `dmmrd/maintenance.php`.
		 *
		 * @param string $template Absolute path.
		 * @param array  $view     Prepared view data.
		 */
		$template = DMMRD_DIR . 'templates/maintenance.php';
		if ( ! $args['emergency'] ) {
			$theme_template = locate_template( 'dmmrd/maintenance.php' );
			$template       = apply_filters( 'dmmrd_template', $theme_template ? $theme_template : $template, $view );
		}

		ob_start();
		include $template;
		return (string) ob_get_clean();
	}

	/**
	 * Seconds for the Retry-After header.
	 *
	 * @param array $settings Settings.
	 * @return int
	 */
	public static function retry_after( array $settings ) {
		$target = DMMRD_Status::countdown_target( $settings );
		if ( $target ) {
			return max( 60, $target->getTimestamp() - time() );
		}
		return (int) $settings['retry_after'] * MINUTE_IN_SECONDS;
	}

	/**
	 * Everything the template needs, already resolved and sanitized.
	 *
	 * @param array $settings Settings.
	 * @param array $args     Render arguments.
	 * @return array
	 */
	public static function build_view( array $settings, array $args ) {
		$site_name = get_bloginfo( 'name' );
		$emergency = ! empty( $args['emergency'] );

		$page_content = '';
		if ( ! $emergency && 'page' === $settings['content_source'] && $settings['display_page'] ) {
			$page = get_post( (int) $settings['display_page'] );
			if ( $page instanceof WP_Post && 'publish' === $page->post_status ) {
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core filter.
				$page_content = apply_filters( 'the_content', $page->post_content );
			}
		}

		$countdown = null;
		if ( ! $emergency && ! empty( $settings['countdown_enabled'] ) ) {
			$target = DMMRD_Status::countdown_target( $settings );
			if ( $target ) {
				$countdown = array(
					'target' => $target->getTimestamp(),
					'date'   => DMMRD_Status::format( $target ),
					'label'  => '' !== $settings['countdown_label'] ? $settings['countdown_label'] : __( 'We will be back in', 'dynamic-maintenance-mode' ),
					'reload' => ! empty( $settings['countdown_reload'] ),
				);
			}
		}

		$signup = null;
		if ( ! $emergency && ! empty( $settings['signup_enabled'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
			$status = isset( $_GET['dmmrd_signup'] ) ? sanitize_key( wp_unslash( $_GET['dmmrd_signup'] ) ) : '';
			$signup = array(
				'heading' => '' !== $settings['signup_heading'] ? $settings['signup_heading'] : __( 'Get notified when we are back', 'dynamic-maintenance-mode' ),
				'button'  => '' !== $settings['signup_button'] ? $settings['signup_button'] : __( 'Notify me', 'dynamic-maintenance-mode' ),
				'consent' => $settings['signup_consent'],
				'action'  => admin_url( 'admin-post.php' ),
				'back'    => self::current_url(),
				'status'  => $status,
				'notice'  => 'ok' === $status
					? ( '' !== $settings['signup_success'] ? $settings['signup_success'] : __( 'Thanks! We will let you know when we are back.', 'dynamic-maintenance-mode' ) )
					: ( 'error' === $status ? __( 'We could not save your email. Please check it and try again.', 'dynamic-maintenance-mode' ) : '' ),
			);
		}

		$social = array();
		if ( ! $emergency ) {
			$networks = array(
				'facebook'  => array( __( 'Facebook', 'dynamic-maintenance-mode' ), 'dashicons-facebook-alt' ),
				'x'         => array( __( 'X (Twitter)', 'dynamic-maintenance-mode' ), 'dashicons-twitter' ),
				'instagram' => array( __( 'Instagram', 'dynamic-maintenance-mode' ), 'dashicons-instagram' ),
				'linkedin'  => array( __( 'LinkedIn', 'dynamic-maintenance-mode' ), 'dashicons-linkedin' ),
				'youtube'   => array( __( 'YouTube', 'dynamic-maintenance-mode' ), 'dashicons-youtube' ),
				'pinterest' => array( __( 'Pinterest', 'dynamic-maintenance-mode' ), 'dashicons-pinterest' ),
				'whatsapp'  => array( __( 'WhatsApp', 'dynamic-maintenance-mode' ), 'dashicons-whatsapp' ),
				'website'   => array( __( 'Website', 'dynamic-maintenance-mode' ), 'dashicons-admin-site-alt3' ),
			);
			foreach ( $networks as $key => $network ) {
				if ( '' !== $settings[ 'social_' . $key ] ) {
					$social[] = array(
						'url'   => $settings[ 'social_' . $key ],
						'label' => $network[0],
						'icon'  => $network[1],
					);
				}
			}
			if ( '' !== $settings['social_email'] ) {
				$social[] = array(
					'url'   => 'mailto:' . $settings['social_email'],
					'label' => __( 'Email', 'dynamic-maintenance-mode' ),
					'icon'  => 'dashicons-email',
				);
			}
		}

		$title = '' !== $settings['seo_title']
			? $settings['seo_title']
			/* translators: %s: site name */
			: sprintf( __( '%s is under maintenance', 'dynamic-maintenance-mode' ), $site_name );

		$use_wp_head = '' !== $page_content;

		$view = array(
			'settings'     => $settings,
			'preview'      => ! empty( $args['preview'] ),
			'emergency'    => $emergency,
			'site_name'    => $site_name,
			'title'        => $title,
			'description'  => $settings['seo_description'],
			'noindex'      => ! empty( $settings['noindex'] ),
			'favicon'      => function_exists( 'get_site_icon_url' ) ? get_site_icon_url( 64 ) : '',
			'layout'       => $settings['layout'],
			'logo'         => $settings['logo'],
			'heading'      => self::heading( $settings, $emergency ),
			'message'      => self::message( $settings, $emergency ),
			'image'        => $settings['image'],
			'page_content' => $page_content,
			'use_wp_head'  => $use_wp_head,
			'countdown'    => $countdown,
			'signup'       => $signup,
			'social'       => $social,
			'body_class'   => sprintf( 'dmmrd dmmrd-layout-%s dmmrd-bg-%s dmmrd-font-%s', $settings['layout'], $settings['bg_type'], $settings['font'] ),
		);

		self::register_assets( $view );

		/**
		 * Filters the data passed to the maintenance template.
		 *
		 * @param array $view     View data.
		 * @param array $settings Plugin settings.
		 */
		return apply_filters( 'dmmrd_view', $view, $settings );
	}

	/**
	 * Page heading. Error pages use their own heading when one is set, else the maintenance heading.
	 *
	 * @param array $settings  Settings.
	 * @param bool  $emergency Whether this page replaces a fatal error.
	 * @return string
	 */
	private static function heading( array $settings, $emergency ) {
		if ( $emergency && '' !== $settings['error_heading'] ) {
			return $settings['error_heading'];
		}
		return '' !== $settings['heading'] ? $settings['heading'] : __( 'We will be back soon', 'dynamic-maintenance-mode' );
	}

	/**
	 * Page message (HTML). Error pages use their own message when one is set, then the custom maintenance
	 * message, then a default that fits an unexpected problem rather than planned maintenance.
	 *
	 * @param array $settings  Settings.
	 * @param bool  $emergency Whether this page replaces a fatal error.
	 * @return string
	 */
	private static function message( array $settings, $emergency ) {
		if ( $emergency && '' !== trim( $settings['error_message'] ) ) {
			return wpautop( esc_html( $settings['error_message'] ) );
		}
		if ( '' !== trim( wp_strip_all_tags( $settings['message'] ) ) || false !== strpos( $settings['message'], '<img' ) ) {
			return wpautop( $settings['message'] );
		}
		$text = $emergency
			? __( 'We are fixing a technical problem and will be back online shortly. Thank you for your patience.', 'dynamic-maintenance-mode' )
			: __( 'We are doing some scheduled maintenance and will be back online shortly. Thank you for your patience.', 'dynamic-maintenance-mode' );
		return '<p>' . esc_html( $text ) . '</p>';
	}

	/**
	 * Register (and for wp_head mode, enqueue) the page styles and script.
	 *
	 * @param array $view View data.
	 */
	private static function register_assets( array $view ) {
		$settings = $view['settings'];

		wp_register_style( 'dmmrd-maintenance', DMMRD_URL . 'assets/css/maintenance.css', array(), DMMRD_VERSION );
		wp_add_inline_style( 'dmmrd-maintenance', self::inline_css( $settings ) );

		$needs_js = $view['countdown'] || $view['signup'];
		if ( $needs_js ) {
			wp_register_script( 'dmmrd-maintenance', DMMRD_URL . 'assets/js/maintenance.js', array(), DMMRD_VERSION, true );
			wp_localize_script(
				'dmmrd-maintenance',
				'dmmrdMaintenance',
				array(
					'ajaxUrl' => admin_url( 'admin-ajax.php' ),
					'now'     => time(),
					'i18n'    => array(
						'error' => __( 'Something went wrong. Please try again.', 'dynamic-maintenance-mode' ),
					),
				)
			);
		}

		if ( $view['use_wp_head'] ) {
			wp_enqueue_style( 'dmmrd-maintenance' );
			if ( $view['social'] ) {
				wp_enqueue_style( 'dashicons' );
			}
			if ( $needs_js ) {
				wp_enqueue_script( 'dmmrd-maintenance' );
			}
		}
	}

	/**
	 * Design settings as CSS custom properties, plus the site owner's custom CSS.
	 *
	 * @param array $settings Settings.
	 * @return string
	 */
	public static function inline_css( array $settings ) {
		$fonts = array(
			'system'  => '-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif',
			'serif'   => 'Georgia, Cambria, "Times New Roman", Times, serif',
			'rounded' => 'ui-rounded, "SF Pro Rounded", "Nunito", "Varela Round", system-ui, sans-serif',
			'mono'    => 'ui-monospace, SFMono-Regular, Menlo, Consolas, "Liberation Mono", monospace',
		);

		$vars = array(
			'--dmmrd-bg'          => $settings['bg_color'],
			'--dmmrd-bg2'         => $settings['bg_color_2'],
			'--dmmrd-card'        => $settings['card_color'],
			'--dmmrd-text'        => $settings['text_color'],
			'--dmmrd-heading'     => $settings['heading_color'],
			'--dmmrd-accent'      => $settings['accent_color'],
			'--dmmrd-accent-text' => self::contrast_color( $settings['accent_color'] ),
			'--dmmrd-overlay'     => (string) ( (int) $settings['overlay'] / 100 ),
			'--dmmrd-logo-w'      => (int) $settings['logo_width'] . 'px',
			'--dmmrd-font'        => isset( $fonts[ $settings['font'] ] ) ? $fonts[ $settings['font'] ] : $fonts['system'],
		);

		$css = ':root{';
		foreach ( $vars as $name => $value ) {
			$css .= $name . ':' . $value . ';';
		}
		$css .= '}';

		if ( 'image' === $settings['bg_type'] && '' !== $settings['bg_image'] ) {
			$url  = str_replace( array( '"', "'", '(', ')', ' ', '\\' ), array( '%22', '%27', '%28', '%29', '%20', '' ), esc_url_raw( $settings['bg_image'] ) );
			$css .= 'body.dmmrd-bg-image{background-image:url("' . $url . '")}';
		}

		if ( '' !== $settings['custom_css'] ) {
			$css .= "\n" . wp_strip_all_tags( $settings['custom_css'] );
		}

		return $css;
	}

	/**
	 * Black or white, whichever reads better on a background colour.
	 *
	 * @param string $hex Hex colour.
	 * @return string
	 */
	public static function contrast_color( $hex ) {
		$hex = ltrim( (string) $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		if ( 6 !== strlen( $hex ) ) {
			return '#ffffff';
		}
		$channel = function ( $value ) {
			$value = hexdec( $value ) / 255;
			return $value <= 0.03928 ? $value / 12.92 : pow( ( $value + 0.055 ) / 1.055, 2.4 );
		};
		$luminance = 0.2126 * $channel( substr( $hex, 0, 2 ) ) + 0.7152 * $channel( substr( $hex, 2, 2 ) ) + 0.0722 * $channel( substr( $hex, 4, 2 ) );
		return $luminance > 0.4 ? '#1d2327' : '#ffffff';
	}

	/**
	 * URL of the current request.
	 *
	 * @return string
	 */
	private static function current_url() {
		// A root-relative path works for subdirectory installs too; wp_validate_redirect() accepts it.
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		return remove_query_arg( array( 'dmmrd_signup', 'dmmrd_show' ), $uri );
	}
}
