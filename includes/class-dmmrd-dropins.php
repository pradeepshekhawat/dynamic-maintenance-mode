<?php
/**
 * WordPress drop-ins for errors that happen before this plugin is loaded.
 *
 * @package DynamicMaintenanceMode
 */

defined( 'ABSPATH' ) || exit;

/**
 * Installs and removes wp-content/php-error.php and wp-content/db-error.php.
 *
 * WordPress loads these files itself: php-error.php on a fatal error (WP_Fatal_Error_Handler) and db-error.php
 * when it cannot connect to the database. Both can happen before any plugin runs, for example when a plugin that
 * loads earlier than this one crashes, so the plugin's own hooks cannot help there.
 *
 * Each file contains a static copy of the error page, so it needs neither the database nor this plugin. When the
 * plugin is running, php-error.php hands over to WordPress's normal error screen, which the plugin hooks into, so
 * all of its rules (bypass roles, IP whitelist, logging, emergency maintenance) still apply.
 *
 * Files created by another plugin are never changed or deleted: ours are recognised by a marker in their header.
 */
class DMMRD_Dropins {

	const MARKER = 'Dynamic Maintenance Mode drop-in';
	const OPTION = 'dmmrd_dropins';

	/**
	 * Drop-in file names by context.
	 *
	 * @var array
	 */
	const FILES = array(
		'php' => 'php-error.php',
		'db'  => 'db-error.php',
	);

	/**
	 * Register hooks.
	 */
	public static function init() {
		// Any change to the settings (save, import, reset) may change the page or the on/off choice.
		add_action( 'add_option_' . DMMRD_Settings::OPTION, array( __CLASS__, 'sync' ), 10, 0 );
		add_action( 'update_option_' . DMMRD_Settings::OPTION, array( __CLASS__, 'sync' ), 10, 0 );
		add_action( 'update_option_blogname', array( __CLASS__, 'sync' ), 10, 0 );
		add_action( 'admin_init', array( __CLASS__, 'maybe_refresh' ) );
	}

	/**
	 * Refresh the copies now and then, so details such as the year in the footer stay current.
	 */
	public static function maybe_refresh() {
		$state = get_option( self::OPTION, array() );
		$stale = empty( $state['time'] ) || (int) $state['time'] < time() - WEEK_IN_SECONDS || ( $state['version'] ?? '' ) !== DMMRD_VERSION;
		if ( $stale && current_user_can( 'manage_options' ) ) {
			self::sync();
		}
	}

	/**
	 * Whether the drop-ins should be installed with the current settings.
	 *
	 * @return bool
	 */
	public static function wanted() {
		$settings = DMMRD_Settings::all();
		return ! is_multisite() && 'off' !== $settings['error_page'] && ! empty( $settings['error_dropins'] );
	}

	/**
	 * Install, update or remove the drop-ins to match the settings.
	 */
	public static function sync() {
		DMMRD_Settings::flush(); // Called from option hooks, before the settings cache is cleared.

		if ( ! self::wanted() ) {
			self::remove_all();
			return;
		}

		$fs = self::filesystem();
		if ( ! $fs ) {
			self::remember( 'unwritable' );
			return;
		}

		$page  = self::snapshot();
		$error = '';
		foreach ( self::FILES as $context => $file ) {
			if ( 'foreign' === self::status( $file ) ) {
				continue;
			}
			$path = self::path( $file );
			$tmp  = $path . '.dmmrd-tmp';
			// Write a temporary file and move it into place, so WordPress never loads a half-written drop-in.
			if ( ! $fs->put_contents( $tmp, self::code( $context, $page ), FS_CHMOD_FILE ) || ! $fs->move( $tmp, $path, true ) ) {
				$fs->delete( $tmp );
				$error = 'unwritable';
			}
		}
		self::remember( $error );
	}

	/**
	 * Remove our drop-ins (never files from other plugins).
	 */
	public static function remove_all() {
		$fs = self::filesystem();
		foreach ( self::FILES as $file ) {
			if ( 'ours' === self::status( $file ) ) {
				if ( $fs ) {
					$fs->delete( self::path( $file ) );
				} else {
					wp_delete_file( self::path( $file ) );
				}
			}
		}
		delete_option( self::OPTION );
	}

	/**
	 * State of one drop-in file: none, ours or foreign.
	 *
	 * @param string $file File name.
	 * @return string
	 */
	public static function status( $file ) {
		$path = self::path( $file );
		if ( ! file_exists( $path ) ) {
			return 'none';
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file, header only.
		$head = (string) file_get_contents( $path, false, null, 0, 600 );
		return false !== strpos( $head, self::MARKER ) ? 'ours' : 'foreign';
	}

	/**
	 * Last sync result, for the settings screen.
	 *
	 * @return string '' or 'unwritable'.
	 */
	public static function last_error() {
		$state = get_option( self::OPTION, array() );
		return isset( $state['error'] ) ? (string) $state['error'] : '';
	}

	/**
	 * Absolute path of a drop-in.
	 *
	 * @param string $file File name.
	 * @return string
	 */
	public static function path( $file ) {
		return trailingslashit( WP_CONTENT_DIR ) . $file;
	}

	/**
	 * Store the sync result.
	 *
	 * @param string $error Error code or ''.
	 */
	private static function remember( $error ) {
		update_option(
			self::OPTION,
			array(
				'time'    => time(),
				'version' => DMMRD_VERSION,
				'error'   => $error,
			),
			false
		);
	}

	/**
	 * Filesystem access, only when PHP can write files directly (no FTP credentials needed).
	 *
	 * @return WP_Filesystem_Base|null
	 */
	private static function filesystem() {
		global $wp_filesystem;
		require_once ABSPATH . 'wp-admin/includes/file.php';
		if ( 'direct' !== get_filesystem_method( array(), WP_CONTENT_DIR ) || ! WP_Filesystem() ) {
			return null;
		}
		return $wp_filesystem;
	}

	/**
	 * The error page as visitors see it, rendered now.
	 *
	 * @return string
	 */
	private static function snapshot() {
		$switched = switch_to_locale( get_locale() ); // The site language, not the admin user's.

		// Start clean in case the page was already rendered in this request.
		wp_deregister_style( 'dmmrd-maintenance' );
		wp_styles()->done = array_diff( wp_styles()->done, array( 'dmmrd-maintenance' ) );

		$html = DMMRD_Frontend::markup( DMMRD_Settings::all(), array( 'emergency' => true ) );

		wp_styles()->done = array_diff( wp_styles()->done, array( 'dmmrd-maintenance' ) );
		if ( $switched ) {
			restore_previous_locale();
		}
		return $html;
	}

	/**
	 * PHP source of a drop-in. The page is embedded with var_export(), which produces a safely quoted PHP string.
	 *
	 * @param string $context php or db.
	 * @param string $page    Page HTML.
	 * @return string
	 */
	private static function code( $context, $page ) {
		$template = <<<'PHP'
<?php
/**
 * {{MARKER}} ({{FILE}}).
 *
 * {{PURPOSE}}
 *
 * Created by the Dynamic Maintenance Mode plugin, updated when its settings change, and removed when the plugin is
 * deactivated or "Show the maintenance page on errors" is turned off. Do not edit: changes are overwritten.
 * Generated {{DATE}}.
 *
 * @package DynamicMaintenanceMode
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'dmmrd_dropin_for_visitor' ) ) {
	/**
	 * Whether this request comes from a site visitor (not the admin, login, API or a logged-in user).
	 *
	 * @return bool
	 */
	function dmmrd_dropin_for_visitor() {
		foreach ( array( 'WP_ADMIN', 'DOING_AJAX', 'DOING_CRON', 'WP_CLI', 'XMLRPC_REQUEST', 'REST_REQUEST', 'WP_INSTALLING', 'WP_REPAIRING' ) as $constant ) {
			if ( defined( $constant ) && constant( $constant ) ) {
				return false;
			}
		}
		$script = isset( $_SERVER['SCRIPT_NAME'] ) ? basename( (string) $_SERVER['SCRIPT_NAME'] ) : '';
		if ( in_array( $script, array( 'wp-login.php', 'wp-signup.php', 'wp-activate.php', 'wp-cron.php', 'xmlrpc.php', 'admin-ajax.php', 'admin-post.php' ), true ) ) {
			return false;
		}
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '';
		if ( false !== strpos( $uri, '/wp-json/' ) || false !== strpos( $uri, 'rest_route=' ) ) {
			return false;
		}
		// Logged-in users (who may be fixing the site) see the real error.
		foreach ( array_keys( $_COOKIE ) as $name ) {
			if ( 0 === strpos( (string) $name, 'wordpress_logged_in_' ) || ( defined( 'LOGGED_IN_COOKIE' ) && LOGGED_IN_COOKIE === $name ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Send the page with a 503 status and stop.
	 *
	 * @param string $page Page HTML.
	 */
	function dmmrd_dropin_send( $page ) {
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
		if ( ! headers_sent() ) {
			$protocol = isset( $_SERVER['SERVER_PROTOCOL'] ) && in_array( $_SERVER['SERVER_PROTOCOL'], array( 'HTTP/1.1', 'HTTP/2', 'HTTP/2.0', 'HTTP/3' ), true ) ? $_SERVER['SERVER_PROTOCOL'] : 'HTTP/1.0';
			header( $protocol . ' 503 Service Unavailable', true, 503 );
			header( 'Content-Type: text/html; charset={{CHARSET}}' );
			header( 'Cache-Control: no-cache, must-revalidate, max-age=0, no-store, private' );
			header( 'Retry-After: 300' );
		}
		echo $page;
	}
}

$dmmrd_page = {{PAGE}};

{{BODY}}
PHP;

		if ( 'php' === $context ) {
			$purpose = 'Shows the maintenance page to visitors when a fatal error happens before the plugin has loaded.';
			$body    = <<<'PHP'
// WordPress includes this file from WP_Fatal_Error_Handler::display_error_template(), where $this, $error and
// $handled are available. When the plugin is running, or the request is not from a visitor, show WordPress's
// normal error screen: the plugin hooks into it and applies all of its rules.
if ( class_exists( 'DMMRD_Error_Guard', false ) || ! dmmrd_dropin_for_visitor() ) {
	if ( isset( $this ) && $this instanceof WP_Fatal_Error_Handler ) {
		$this->display_default_error_template( $error, $handled );
	}
	return;
}

dmmrd_dropin_send( $dmmrd_page );
PHP;
		} else {
			$purpose = 'Shows the maintenance page to visitors when WordPress cannot connect to the database.';
			$body    = <<<'PHP'
// WordPress includes this file when it cannot connect to the database, then stops.
if ( ! dmmrd_dropin_for_visitor() ) {
	wp_die(
		'<h1>' . __( 'Error establishing a database connection' ) . '</h1><p>' . __( 'Check the database name, username, password and host in wp-config.php, and whether the database server is running.' ) . '</p>',
		__( 'Database Error' ),
		array( 'response' => 500 )
	);
}

dmmrd_dropin_send( $dmmrd_page );
PHP;
		}

		return strtr(
			$template,
			array(
				'{{MARKER}}'  => self::MARKER,
				'{{FILE}}'    => self::FILES[ $context ],
				'{{PURPOSE}}' => $purpose,
				'{{DATE}}'    => gmdate( 'Y-m-d H:i' ) . ' UTC',
				'{{CHARSET}}' => preg_replace( '/[^A-Za-z0-9_-]/', '', (string) get_bloginfo( 'charset' ) ),
				'{{PAGE}}'    => var_export( $page, true ), // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- Writes a quoted PHP string literal.
				'{{BODY}}'    => $body,
			)
		);
	}
}
