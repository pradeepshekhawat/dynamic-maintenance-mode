<?php
/**
 * Plugin Name:       Dynamic Maintenance Mode
 * Plugin URI:        https://wordpress.org/plugins/dynamic-maintenance-mode/
 * Description:       Maintenance and coming soon mode with scheduling, access rules, a page designer, countdown, email signup and automatic protection against fatal errors.
 * Version:           3.1.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            robustdecoders
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       dynamic-maintenance-mode
 *
 * @package DynamicMaintenanceMode
 */

defined( 'ABSPATH' ) || exit;

define( 'DMMRD_VERSION', '3.1.0' );
define( 'DMMRD_FILE', __FILE__ );
define( 'DMMRD_DIR', plugin_dir_path( __FILE__ ) );
define( 'DMMRD_URL', plugin_dir_url( __FILE__ ) );

require_once DMMRD_DIR . 'includes/class-dmmrd-settings.php';
require_once DMMRD_DIR . 'includes/class-dmmrd-logger.php';
require_once DMMRD_DIR . 'includes/class-dmmrd-status.php';
require_once DMMRD_DIR . 'includes/class-dmmrd-access.php';
require_once DMMRD_DIR . 'includes/class-dmmrd-notifier.php';
require_once DMMRD_DIR . 'includes/class-dmmrd-subscribers.php';
require_once DMMRD_DIR . 'includes/class-dmmrd-frontend.php';
require_once DMMRD_DIR . 'includes/class-dmmrd-error-guard.php';
require_once DMMRD_DIR . 'includes/class-dmmrd-dropins.php';
require_once DMMRD_DIR . 'includes/class-dmmrd-installer.php';

if ( is_admin() ) {
	require_once DMMRD_DIR . 'includes/class-dmmrd-admin.php';
}
require_once DMMRD_DIR . 'includes/class-dmmrd-admin-bar.php';

register_activation_hook( __FILE__, array( 'DMMRD_Installer', 'activate' ) );
// The error-page drop-ins must not outlive the plugin.
register_deactivation_hook( __FILE__, array( 'DMMRD_Dropins', 'remove_all' ) );

// The error guard is registered as early as possible so it can catch fatal errors raised by plugins loaded after this one.
DMMRD_Error_Guard::init();

add_action( 'init', array( 'DMMRD_Installer', 'maybe_upgrade' ), 0 );
add_action( 'init', array( 'DMMRD_Status', 'sync' ), 5, 0 );

DMMRD_Dropins::init();
DMMRD_Access::init();
DMMRD_Subscribers::init();
DMMRD_Frontend::init();
DMMRD_Admin_Bar::init();

if ( is_admin() ) {
	DMMRD_Admin::init();
}
